<?php

namespace App\Controllers;

use App\Services\CabLogin;
use App\Services\CabRecord;
use App\Services\CabService;
use App\Services\CabVendors;
use Illuminate\Database\Capsule\Manager as DB;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Office Cab: the days the cab ran, the cabs and their drivers, who uses them, and the bills. Admins only.
 *
 *   GET  /cabs                               month calendar (?cab=&month=)
 *   POST /cabs/day                           one day: settle it, or change the plan for it
 *   POST /cabs/days                          several days at once
 *   GET  /cabs/list                          cabs
 *   GET  /cabs/cab/new                       add a cab                POST saves
 *   GET  /cabs/cab/{id}                      details, rate and times, drivers   POST saves the details
 *   POST /cabs/cab/{id}/plan                 new rate or times        /plan/{plan}/remove
 *   POST /cabs/cab/{id}/driver[/{driver}]    add or change a driver   /driver/{driver}/{link|stop|start}
 *   POST /cabs/cab/{id}/{remove|restore}
 *   GET  /cabs/users, /cabs/users/new|{id}   people who ride          POST saves, /{id}/delete
 *   GET  /cabs/invoices, /new, /{id}         bills                    POST /preview, /new, /{id}/{paid|unpaid|cancel}
 *   POST /cabs/company                       office details printed on the bills
 *
 * The driver's phone app is DriverController. Every rule lives in CabService and CabRecord.
 * \DomainException messages are written for the person at the screen.
 */
class CabController
{
    protected CabService $svc;
    protected CabRecord $rec;

    private const REASON = [
        'late'    => 'Filled in after the day had closed.',
        'sent'    => 'It reached us after the day had closed. The phone says it was tapped on time, but a phone\'s clock can be changed.',
        'back'    => 'The driver took an answer back after the day had closed. Ask what happened.',
        'early'   => 'Filled in well before the cab was due.',
        'offday'  => 'The cab ran on a day off.',
        'holiday' => 'The cab ran on a holiday.',
        'nocab'   => 'The vendor told staff there was no cab that day.',
        'nostaff' => 'Nobody on the cab list clocked in that day.',
    ];

    /** Why some of several days were left alone: one, more than one. */
    private const LEFT = ['billed' => ['already billed', 'already billed'], 'before' => ["before the cab's first rate", "before the cab's first rate"], 'filled' => ['already filled in', 'already filled in'],
        'off' => ['day off', 'days off'], 'later' => ['not over yet', 'not over yet']];

    public const STATUS = ['full' => 'Full day', 'half' => 'Half day', 'none' => 'No cab', 'check' => 'To check', 'missing' => 'Not filled in', 'open' => 'Under way',
        'next' => '', 'off' => 'Day off', 'holiday' => 'Holiday', 'before' => ''];

    public function __construct()
    {
        $this->svc = new CabService();
        $this->rec = $this->svc->record();
    }

    protected function uid(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    protected static function allowed(): bool
    {
        return CabService::ON && in_array($_SESSION['role'] ?? '', CabService::ROLES, true);
    }

    /** The route already limits this to admins and managers; checked again here so a routing slip can't open it. */
    protected function denied(Response $response): ?Response
    {
        if (!CabService::ON) return $response->withHeader('Location', '/dashboard')->withStatus(302);   // an old link or bookmark
        if (!self::allowed()) {
            $response->getBody()->write('403 Forbidden');
            return $response->withStatus(403);
        }
        return CabService::ready() ? null : $this->view($response, 'not_ready.php', ['tab' => 'days']);
    }

    protected function view(Response $response, string $__view, array $__data): Response
    {
        $__data += ['svc' => $this->svc, 'csrf' => $_SESSION['csrf_token'] ?? '', 'flash' => $_SESSION['cab_flash'] ?? null];
        unset($_SESSION['cab_flash']);
        extract($__data);
        ob_start();
        try {
            require __DIR__ . '/../Views/cabs/' . $__view;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        $response->getBody()->write((string) ob_get_clean());
        return $response;
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store')->withStatus($status);
    }

    protected function go(Response $response, string $to, ?string $ok = null, ?string $bad = null): Response
    {
        if ($ok !== null || $bad !== null) {
            $_SESSION['cab_flash'] = ['ok' => $ok, 'bad' => $bad];
        }
        unset($_SESSION['cab_waiting']);   // the number in the sidebar is worked out again
        return $response->withHeader('Location', $to)->withStatus(302);
    }

    private static function body(Request $request): array
    {
        $b = $request->getParsedBody();
        return is_array($b) ? $b : [];
    }

    protected static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /** Form input with everything as text, except the list of weekdays. */
    protected static function form(Request $request): array
    {
        $b = self::body($request);
        $off = array_map([self::class, 'str'], is_array($b['off_days'] ?? null) ? $b['off_days'] : []);
        return ['off_days' => $off] + array_map([self::class, 'str'], $b);
    }

    // ── Days ─────────────────────────────────────────────────────────────────

    public function record(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        unset($_SESSION['cab_waiting']);   // this page shows the waiting days, so the sidebar number must agree with it
        $q    = $request->getQueryParams();
        $cabs = $this->svc->cabs();
        $id   = (int) self::str($q['cab'] ?? 0);
        $cab  = $cabs[$id] ?? (array_values(array_filter($cabs, fn($c) => $c->active))[0] ?? (array_values($cabs)[0] ?? null));
        $latest = date('Y-m', strtotime(date('Y-m-01') . ' +2 months'));   // room to plan ahead
        [$start, $end] = CabService::month($q['month'] ?? '', $latest);
        $days = $cab ? $this->rec->days($cab, $start, $end) : [];
        return $this->view($response, 'record.php', ['tab' => 'days', 'cabs' => $cabs, 'cab' => $cab, 'start' => $start, 'end' => $end, 'latest' => $latest,
            'days' => $days, 'sum' => CabRecord::summary($days), 'cards' => $this->cards($days), 'planned' => $cab && $this->rec->plans((int) $cab->id),
            'late' => $cab && $cab->active ? $this->earlier($cab, $start) : null]);
    }

    /**
     * Days still waiting in earlier months, so they aren't forgotten when a new month starts.
     * @return array{n: int, month: string}|null how many, and the month (Y-m) of the first one
     */
    private function earlier(object $cab, string $start): ?array
    {
        if (substr($start, 0, 7) !== date('Y-m')) {
            return null;
        }
        $need = CabRecord::summary($this->rec->days($cab, CabRecord::lookBack(date('Y-m-d')), CabService::addDays($start, -1)))['need'];
        return $need ? ['n' => count($need), 'month' => substr($need[0], 0, 7)] : null;
    }

    /** Each day in words, for the calendar and its window. */
    private function cards(array $days): array
    {
        $who = DB::table('users')->whereIn('id', array_filter(array_map(fn($x) => $x['run']->decided_by ?? null, $days)))->pluck('name', 'id')->all();
        $clock = fn(?int $t): string => $t === null ? '' : date('g:i a', $t);
        $out = [];
        foreach ($days as $d => $x) {
            $r = $x['run'];
            $leg = function (string $col, string $yes) use ($r): string {
                $v = $r->{$col} ?? null;
                if ($v === null) return 'Not filled in';
                $at = strtotime($r->{$col . '_at'});
                return ($v === 'yes' ? $yes : "Cab didn't go" . ($r->{$col . '_why'} !== '' ? ', ' . CabRecord::WHY[$r->{$col . '_why'}] : '')) . ($r->{$col . '_flag'} === 'sent' ? ', the phone says ' : ', ') . date('g:i a', $at) . (date('Y-m-d', $at) !== $r->day ? ' on ' . date('D j M', $at) : '') . ($r->{$col . '_flag'} === 'back' ? ', taken back later' : '');
            };
            $pick = ($r->pick ?? null) === 'yes';
            $drop = ($r->dropoff ?? null) === 'yes';
            $what = $pick && $drop ? 'Pick-up and drop.' : ($pick ? 'Pick-up only.' : ($drop ? 'Drop only.' : "The cab didn't go."));
            $why  = array_values(array_filter(array_map(fn($k) => $k === 'holiday' && $x['name'] !== '' ? "The cab ran on a holiday ({$x['name']})." : (self::REASON[$k] ?? ''), $x['reasons'])));
            $answered = $r && ($r->pick !== null || $r->dropoff !== null);
            $label = self::STATUS[$x['status']];
            $out[$d] = [
                'title' => CabService::nice($d, 'l j F'), 'status' => $x['status'], 'mark' => CabRecord::mark($x),
                'label' => $x['status'] === 'holiday' && $x['name'] !== '' ? $x['name'] : $label,
                'small' => $x['status'] === 'next' ? ($x['pickAt'] !== null ? $clock($x['pickAt']) . ', ' . $clock($x['dropAt']) : '')
                    : ($x['status'] === 'open' ? ($pick ? 'Picked up' : (($r->pick ?? null) === 'no' ? 'No pick-up' : 'Waiting')) : ''),
                'what' => $what, 'why' => $why, 'oneway' => in_array('oneway', $x['reasons'], true), 'ran' => $pick || $drop,
                'pick' => $x['pickAt'] === null ? '' : $leg('pick', 'Picked up'), 'drop' => $x['pickAt'] === null ? '' : $leg('dropoff', 'Dropped home'),
                'answered' => $answered, 'pay' => $r->pay ?? null, 'note' => $r->note ?? '',
                'by' => $r && $r->pay !== null ? 'Set to "' . self::STATUS[$r->pay] . '" by ' . ($who[$r->decided_by] ?? 'the office') . ' on ' . date('j M', strtotime($r->decided_at)) : '',
                'lock' => $x['lock'], 'lockId' => $x['lock_id'], 'state' => $x['state'], 'name' => $x['name'],
                'due' => $x['pickAt'] === null ? '' : 'Pick-up ' . $clock($x['pickAt']) . ', drop ' . $clock($x['dropAt']) . (date('Y-m-d', $x['dropAt']) !== $d ? ' the next day' : ''),
                'times' => $x['pickAt'] === null ? null : [date('H:i', $x['pickAt']), date('H:i', $x['dropAt']), date('Y-m-d', $x['dropAt']) !== $d ? 1 : 0],
                'settle' => $x['lock'] === null && $x['state'] !== 'before' && $x['pickOpen'] !== null && time() >= $x['pickOpen'], 'plan' => $x['lock'] === null && $x['state'] !== 'before',
            ];
        }
        return $out;
    }

    private static function back(array $b, ?string $day): string
    {
        return '/cabs?cab=' . (int) ($b['cab'] ?? 0) . '&month=' . substr($day ?? self::str($b['month'] ?? ''), 0, 7);
    }

    public function setDay(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b   = self::form($request);
        $day = CabService::date($b['day'] ?? '');
        try {
            $do = $b['do'] ?? '';
            $this->rec->setDay((int) ($b['cab'] ?? 0), $day ?? '', $do, $b, $this->uid());
            $on = CabService::nice($day, 'j F');
            $ok = ['full' => "{$on}: full day.", 'half' => "{$on}: half day.", 'none' => "{$on}: no cab.", 'undo' => "{$on} is back to what the driver filled in.", 'off' => "{$on} is a day off.",
                'holiday' => "{$on} is a holiday.", 'normal' => "The cab runs on {$on}.", 'times' => "New times saved for {$on}."][$do];
            return $this->go($response, self::back($b, $day), $ok);
        } catch (\DomainException $e) {
            return $this->go($response, self::back($b, $day), null, $e->getMessage());
        }
    }

    public function setDays(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b = self::form($request);
        try {
            $n  = $this->rec->setDays((int) ($b['cab'] ?? 0), $b['from'] ?? '', $b['to'] ?? '', $b['do'] ?? '', $b, $this->uid());
            $as = ['full' => 'full day', 'none' => 'no cab', 'off' => 'day off', 'holiday' => 'holiday', 'normal' => 'the cab runs at its usual times', 'times' => 'new times'][$b['do']];
            $ok = $n['done'] === 0 ? 'Nothing was changed.' : 'Saved for ' . $n['done'] . ($n['done'] === 1 ? ' day: ' : ' days: ') . $as . '.';
            $left = implode(', ', array_map(fn($k, $c) => $c . ' ' . self::LEFT[$k][$c === 1 ? 0 : 1], array_keys($n['why']), $n['why']));
            return $this->go($response, self::back($b, CabService::date($b['from'] ?? '')), $ok . ($left !== '' ? " Left as they were: {$left}. To change one of those, click the day." : ''));
        } catch (\DomainException $e) {
            return $this->go($response, self::back($b, null), null, $e->getMessage());
        }
    }

    // ── Cabs, rates and drivers ──────────────────────────────────────────────

    public function cabs(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $rows = [];
        foreach ($this->svc->cabs() as $id => $c) {
            $plans = $this->rec->plans($id);
            $now   = null;
            foreach ($plans as $p) if ($p->from_date <= date('Y-m-d')) $now = $p;
            $rows[$id] = ['cab' => $c, 'plan' => $now ?? ($plans[0] ?? null), 'drivers' => array_filter($this->rec->drivers($id), fn($d) => $d->active)];
        }
        return $this->view($response, 'cabs.php', ['tab' => 'cabs', 'rows' => $rows]);
    }

    public function cabNew(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        return $this->view($response, 'cab_new.php', ['tab' => 'cabs', 'old' => null, 'error' => null]);
    }

    public function addCab(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b = self::form($request);
        try {
            $id = $this->svc->addCab($b, $this->uid());
        } catch (\DomainException $e) {
            return $this->view($response, 'cab_new.php', ['tab' => 'cabs', 'old' => $b, 'error' => $e->getMessage()])->withStatus(422);
        }
        if (trim($b['driver'] ?? '') !== '') return $this->go($response, '/cabs/cab/' . $id . '#drivers', 'Cab added. Now send the driver their link.');
        $vendors = CabVendors::ready() ? DB::table('cab_vendors')->where('active', 1)->pluck('name', 'id')->all() : [];
        if (CabVendors::ready() && !$vendors) return $this->go($response, '/cabs/vendor?v=new', 'Cab added. Now add the company that runs it.');
        if (count($vendors) === 1) return $this->go($response, '/cabs/vendor?v=' . array_key_first($vendors) . '#their-cabs', 'Cab added. If it belongs to ' . reset($vendors) . ', tick it under "Their cabs" and save.');
        return $this->go($response, '/cabs/cab/' . $id . '#drivers', 'Cab added. Now add the driver.');
    }

    public function cab(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        return $this->showCab($response, (int) $args['id'], null, null, null);
    }

    private function showCab(Response $response, int $id, ?array $old, ?string $error, ?string $part): Response
    {
        $cab = $this->svc->cab($id);
        if (!$cab) return $this->go($response, '/cabs/list', null, 'That cab was not found.');
        $res = $this->view($response, 'cab.php', ['tab' => 'cabs', 'cab' => $cab, 'plans' => $this->rec->plans($id), 'drivers' => $this->rec->drivers($id), 'old' => $old, 'error' => $error, 'part' => $part]);
        return $error === null ? $res : $res->withStatus(422);
    }

    public function saveCab(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b = self::form($request);
        try {
            $this->svc->saveCab((int) $args['id'], $b, $this->uid());
            return $this->go($response, '/cabs/cab/' . (int) $args['id'], 'Changes saved.');
        } catch (\DomainException $e) {
            return $this->showCab($response, (int) $args['id'], $b, $e->getMessage(), 'details');
        }
    }

    public function savePlan(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b = self::form($request);
        try {
            $from = $this->rec->savePlan((int) $args['id'], $b, $this->uid());
            return $this->go($response, '/cabs/cab/' . (int) $args['id'], 'Rate and times saved from ' . CabService::nice($from) . ". The driver's app has them too.");
        } catch (\DomainException $e) {
            return $this->showCab($response, (int) $args['id'], $b, $e->getMessage(), 'plan');
        }
    }

    public function removePlan(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        try {
            $this->rec->removePlan((int) $args['id'], (int) $args['plan'], $this->uid());
            return $this->go($response, '/cabs/cab/' . (int) $args['id'], 'Removed. The rate and times before it apply again.');
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/cab/' . (int) $args['id'], null, $e->getMessage());
        }
    }

    public function saveDriver(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $new = !isset($args['driver']);
        try {
            $this->rec->saveDriver((int) $args['id'], $new ? null : (int) $args['driver'], self::form($request), $this->uid());
            return $this->go($response, '/cabs/cab/' . (int) $args['id'] . '#drivers', $new ? 'Driver added. Now send them their link.' : 'Changes saved.');
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/cab/' . (int) $args['id'] . '#drivers', null, $e->getMessage());
        }
    }

    public function driverAction(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        try {
            $this->rec->driverAction((int) $args['id'], (int) $args['driver'], $args['action'], $this->uid());
            $ok = ['link' => 'New link made. The old one no longer works, so send the new one.', 'stop' => "The driver's link is switched off.", 'start' => "The driver's link works again."][$args['action']];
            return $this->go($response, '/cabs/cab/' . (int) $args['id'] . '#drivers', $ok);
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/cab/' . (int) $args['id'] . '#drivers', null, $e->getMessage());
        }
    }

    public function cabAction(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = (int) $args['id'];
        try {
            if ($args['action'] === 'restore') {
                $off = $this->svc->restoreCab($id, $this->uid());
                return $this->go($response, '/cabs/cab/' . $id, 'The cab is back in use.' . ($off ? ' The ' . ($off === 1 ? 'empty day' : $off . ' empty days') . ' while it was away ' . ($off === 1 ? 'is' : 'are') . ' marked as days off.' : ''));
            }
            $how = $this->svc->removeCab($id, $this->uid());
            return $this->go($response, '/cabs/list', $how === 'deleted' ? 'Cab removed.' : "Cab no longer in use. Its record and bills are kept, and the driver's link has stopped.");
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/cab/' . $id, null, $e->getMessage());
        }
    }

    // ── People ───────────────────────────────────────────────────────────────

    public function users(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        return $this->view($response, 'users.php', ['tab' => 'users', 'users' => $this->svc->allUsers(), 'cabs' => $this->svc->cabs(), 'logins' => CabVendors::ready() ? DB::table('cab_logins')->where('kind', 'staff')->get()->keyBy('ref_id')->all() : null,
            'vendors' => CabVendors::ready() ? DB::table('cab_vendors')->pluck('name', 'id')->all() : []]);
    }

    public function userForm(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id   = isset($args['id']) ? (int) $args['id'] : null;
        $user = $id !== null ? $this->svc->user($id) : null;
        if ($id !== null && !$user) return $this->go($response, '/cabs/users', null, 'That person was not found.');
        if (!$this->svc->cabs(true) && $id === null) return $this->go($response, '/cabs/cab/new', null, 'Add the cab first. Then you can add the people who use it.');
        return $this->showUserForm($response, $user, null, null);
    }

    private function showUserForm(Response $response, ?object $user, ?array $old, ?string $error): Response
    {
        return $this->view($response, 'user_form.php', ['tab' => 'users', 'user' => $user, 'old' => $old, 'error' => $error, 'cabs' => $this->svc->cabs(), 'staff' => $this->svc->staff()]);
    }

    public function saveUser(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id   = isset($args['id']) ? (int) $args['id'] : null;
        $user = $id !== null ? $this->svc->user($id) : null;
        if ($id !== null && !$user) return $this->go($response, '/cabs/users', null, 'That person was not found.');
        $b = self::form($request);
        try {
            $u = $this->svc->user($this->svc->saveUser($id, $b, $this->uid()));
        } catch (\DomainException $e) {
            return $this->showUserForm($response, $user, $b, $e->getMessage())->withStatus(422);
        }
        $name = ($b['name'] ?? '') !== '' ? $b['name'] : 'Cab user';
        unset($_SESSION['cab_waiting']);
        if ($id === null && !empty($b['another'])) return $this->go($response, '/cabs/users/new', $name . ' added. Add the next person.');
        $next = !CabVendors::ready() || !$u ? '' : ($u->vendor_state === 'ask' ? ' The vendor is asked if there is a seat.' : (CabLogin::phoneKey($u->phone) === null ? ' Add their mobile number, then you can send them the app.' : ' Now send them the app.'));
        return $this->go($response, '/cabs/users', $id === null ? $name . ' added.' . $next : 'Changes saved.');
    }

    public function deleteUser(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $this->svc->deleteUser((int) $args['id'], $this->uid());
        return $this->go($response, '/cabs/users', 'Removed from the list.');
    }

    // ── Bills ────────────────────────────────────────────────────────────────

    public function invoices(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $q = $request->getQueryParams();
        $f = ['cab' => (int) self::str($q['cab'] ?? 0), 'status' => self::str($q['status'] ?? ''), 'month' => self::str($q['month'] ?? '')];
        return $this->view($response, 'invoices.php', ['tab' => 'invoices', 'list' => $this->svc->invoices($f), 'f' => $f, 'cabs' => $this->svc->cabs(), 'unpaid' => $this->svc->unpaid(), 'company' => $this->svc->company()]);
    }

    public function invoiceForm(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $q    = $request->getQueryParams();
        $cabs = $this->svc->cabs();
        $cab  = $cabs[(int) self::str($q['cab'] ?? 0)] ?? (array_values($cabs)[0] ?? null);
        [$start, $end] = CabService::month($q['month'] ?? '');
        // Open with a bill that can be made: from the first rate, to the last day that is over
        $last = min($end, date('Y-m-d'));
        $from = CabService::date($q['from'] ?? '');
        $to   = CabService::date($q['to'] ?? '');
        if ($cab && $from && $to && $from <= $to && $to <= date('Y-m-d')) {
            [$start, $last] = [$from, $to];   // the Vendor page knows exactly which days are still to bill
        } elseif ($cab) {
            $first = $this->rec->plans((int) $cab->id)[0]->from_date ?? $start;
            if ($first > $start && $first <= $last) $start = $first;
            foreach (array_reverse($this->rec->days($cab, $start, $last), true) as $d => $x) {
                if (!in_array($x['status'], ['open', 'next'], true)) break;
                if ($d > $start) $last = CabService::addDays($d, -1);
            }
        }
        return $this->view($response, 'invoice_new.php', ['tab' => 'invoices', 'start' => $start, 'end' => $last, 'cabs' => $cabs, 'pick' => $cab ? (int) $cab->id : 0]);
    }

    /** What the form on the page describes, worked out but not saved. */
    public function preview(Request $request, Response $response): Response
    {
        if (!self::allowed()) return $this->json($response, ['ok' => false, 'error' => 'Only admins and managers can see this.'], 403);
        $b = self::body($request);
        try {
            $d = $this->svc->draft((int) self::str($b['cab'] ?? 0), $b['start'] ?? '', $b['end'] ?? '', $b['extras'] ?? [], $b['notes'] ?? '');
        } catch (\DomainException $e) {
            return $this->json($response, ['ok' => false, 'error' => $e->getMessage()], 422);
        }
        return $this->json($response, ['ok' => true, 'total' => $d['total'], 'html' => $this->part('_document.php', ['d' => $d, 'no' => null, 'made' => date('Y-m-d'), 'status' => 'draft', 'paid' => null])]);
    }

    private function part(string $__file, array $__data): string
    {
        extract($__data);
        ob_start();
        require __DIR__ . '/../Views/cabs/' . $__file;
        return (string) ob_get_clean();
    }

    public function saveInvoice(Request $request, Response $response): Response
    {
        if (!self::allowed()) return $this->json($response, ['ok' => false, 'error' => 'Only admins and managers can make bills.'], 403);
        $b = self::body($request);
        try {
            $id = $this->svc->createInvoice((int) self::str($b['cab'] ?? 0), $b['start'] ?? '', $b['end'] ?? '', $b['extras'] ?? [], $b['notes'] ?? '', $this->uid(), $b['seen'] ?? null);
            $_SESSION['cab_flash'] = ['ok' => 'Saved. You can print it or download the PDF.', 'bad' => null];
            return $this->json($response, ['ok' => true, 'to' => '/cabs/invoices/' . $id]);
        } catch (\DomainException $e) {
            return $this->json($response, ['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function invoice(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $inv = $this->svc->invoice((int) $args['id']);
        if (!$inv) return $this->go($response, '/cabs/invoices', null, 'That bill was not found.');
        return $this->view($response, 'invoice.php', ['tab' => 'invoices', 'inv' => $inv]);
    }

    public function invoiceAction(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = (int) $args['id'];
        $b  = self::body($request);
        try {
            if ($args['action'] === 'paid') {
                $this->svc->markPaid($id, $b['paid_on'] ?? '', self::str($b['paid_how'] ?? ''), self::str($b['paid_ref'] ?? ''), $this->uid());
                $ok = 'Marked as paid.';
            } elseif ($args['action'] === 'unpaid') {
                $this->svc->markUnpaid($id, $this->uid());
                $ok = 'Back to unpaid.';
            } else {
                $this->svc->cancel($id, self::str($b['reason'] ?? ''), $this->uid());
                $ok = 'Bill cancelled. Those days can be changed and billed again.';
            }
            return $this->go($response, '/cabs/invoices/' . $id, $ok);
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/invoices/' . $id, null, $e->getMessage());
        }
    }

    public function saveCompany(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        try {
            $this->svc->saveCompany(self::body($request), $this->uid());
            return $this->go($response, '/cabs/invoices', 'Company details saved. New bills will use them.');
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/invoices', null, $e->getMessage());
        }
    }
}
