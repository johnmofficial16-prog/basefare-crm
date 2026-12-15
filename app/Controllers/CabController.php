<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\CabService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Office Cab: the days the cab came, who uses it, and the bills. Admins only.
 *
 *   GET  /cabs                        month register
 *   GET  /cabs/day/{date}             one day, everyone
 *   POST /cabs/mark                   one person, one day        (JSON)
 *   POST /cabs/mark-all               everyone, one day
 *   GET  /cabs/users                  people and cabs
 *   GET  /cabs/users/new|{id}         add / change a person      POST saves
 *   POST /cabs/users/{id}/delete
 *   GET  /cabs/cab/new|{id}           add / change a cab         POST saves
 *   POST /cabs/cab/{id}/remove|restore
 *   GET  /cabs/invoices               all bills
 *   GET  /cabs/invoices/new           make a bill, live preview  POST saves
 *   POST /cabs/invoices/preview       (JSON)
 *   GET  /cabs/invoices/{id}          the bill                   POST /{paid|unpaid|cancel}
 *   POST /cabs/company                office details printed on the bills
 *
 * Every rule lives in CabService. \DomainException messages are written for the person at the screen.
 */
class CabController
{
    private CabService $svc;

    public function __construct()
    {
        $this->svc = new CabService();
    }

    private function uid(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /** The route already limits this to admins; checked again here so a routing slip can't open it. */
    private function denied(Response $response): ?Response
    {
        if (($_SESSION['role'] ?? '') !== User::ROLE_ADMIN) {
            $response->getBody()->write('403 Forbidden');
            return $response->withStatus(403);
        }
        return CabService::ready() ? null : $this->view($response, 'not_ready.php', ['tab' => 'days']);
    }

    private function view(Response $response, string $__view, array $__data): Response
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

    private function go(Response $response, string $to, ?string $ok = null, ?string $bad = null): Response
    {
        if ($ok !== null || $bad !== null) {
            $_SESSION['cab_flash'] = ['ok' => $ok, 'bad' => $bad];
        }
        return $response->withHeader('Location', $to)->withStatus(302);
    }

    private static function body(Request $request): array
    {
        $b = $request->getParsedBody();
        return is_array($b) ? $b : [];
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    // ── Days ─────────────────────────────────────────────────────────────────

    public function register(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        [$start, $end] = CabService::month($request->getQueryParams()['month'] ?? '');
        return $this->view($response, 'register.php', ['tab' => 'days', 'start' => $start, 'end' => $end, 'reg' => $this->svc->register($start, $end),
            'hasCabs' => (bool) $this->svc->cabs(true), 'hasUsers' => (bool) $this->svc->allUsers()]);
    }

    public function day(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $day = CabService::date($args['date']);
        if ($day === null || $day > date('Y-m-d')) {
            return $this->go($response, '/cabs');
        }
        // The strip: ten days with the chosen one in view, never past today
        $last  = min(date('Y-m-d'), (new \DateTimeImmutable($day))->modify('+4 days')->format('Y-m-d'));
        $first = (new \DateTimeImmutable($last))->modify('-9 days')->format('Y-m-d');
        $strip = $this->svc->register($first, $last);
        return $this->view($response, 'day.php', ['tab' => 'days', 'day' => $day, 'reg' => $this->svc->register($day, $day), 'strip' => $strip]);
    }

    public function mark(Request $request, Response $response): Response
    {
        if (($_SESSION['role'] ?? '') !== User::ROLE_ADMIN) return $this->json($response, ['ok' => false, 'error' => 'Only admins can change this.'], 403);
        $b = self::body($request);
        try {
            $this->svc->mark((int) self::str($b['user_id'] ?? 0), $b['day'] ?? '', self::str($b['status'] ?? ''),
                array_key_exists('note', $b) ? self::str($b['note']) : null, $this->uid());
        } catch (\DomainException $e) {
            return $this->json($response, ['ok' => false, 'error' => $e->getMessage()], 422);
        }
        // Send back fresh totals for the month on screen, so the page never does its own sums
        [$start, $end] = CabService::month(substr(self::str($b['day']), 0, 7));
        return $this->json($response, ['ok' => true] + $this->totals($start, $end));
    }

    private function totals(string $start, string $end): array
    {
        $reg  = $this->svc->register($start, $end);
        $rows = [];
        foreach ($reg['rows'] as $id => $r) {
            $rows[$id] = ['days' => CabService::dayCount($r['days']), 'owner' => CabService::inr($r['owner']), 'staff' => CabService::inr($r['staff'])];
        }
        return ['rows' => $rows, 'came' => $reg['came'], 'sum' => ['days' => CabService::dayCount($reg['sum']['days']),
            'owner' => CabService::inr($reg['sum']['owner']), 'staff' => CabService::inr($reg['sum']['staff'])]];
    }

    public function markAll(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b    = self::body($request);
        $day  = CabService::date($b['day'] ?? '');
        $back = $day !== null ? '/cabs/day/' . $day : '/cabs';
        try {
            $status = self::str($b['status'] ?? '');
            $n  = $this->svc->markAll($b['day'] ?? '', $status, !empty($b['overwrite']), $this->uid());
            $ok = $n['done'] === 0 ? 'Nothing needed changing.'
                : ($status === 'none' ? "Saved: the cab didn't come" : 'Saved: the cab came both ways') . ' for ' . $n['done'] . ($n['done'] === 1 ? ' person.' : ' people.');
            return $this->go($response, $back, $ok . ($n['locked'] ? " {$n['locked']} already billed, so left as they were." : ''));
        } catch (\DomainException $e) {
            return $this->go($response, $back, null, $e->getMessage());
        }
    }

    // ── People ───────────────────────────────────────────────────────────────

    public function users(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $users = $this->svc->allUsers();
        return $this->view($response, 'users.php', ['tab' => 'users', 'users' => $users, 'terms' => $this->svc->terms(array_keys($users)), 'cabs' => $this->svc->cabs()]);
    }

    public function userForm(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id   = isset($args['id']) ? (int) $args['id'] : null;
        $user = $id !== null ? $this->svc->user($id) : null;
        if ($id !== null && !$user) return $this->go($response, '/cabs/users', null, 'That cab user was not found.');
        if (!$this->svc->cabs(true) && $id === null) return $this->go($response, '/cabs/cab/new', null, 'Add the cab first. Then you can add the people who use it.');
        return $this->showUserForm($response, $user, null, null);
    }

    private function showUserForm(Response $response, ?object $user, ?array $old, ?string $error): Response
    {
        return $this->view($response, 'user_form.php', ['tab' => 'users', 'user' => $user, 'old' => $old, 'error' => $error,
            'terms' => $user ? $this->svc->terms([(int) $user->id])[(int) $user->id] : [], 'cabs' => $this->svc->cabs(), 'staff' => $this->svc->staff()]);
    }

    public function saveUser(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id   = isset($args['id']) ? (int) $args['id'] : null;
        $user = $id !== null ? $this->svc->user($id) : null;
        if ($id !== null && !$user) return $this->go($response, '/cabs/users', null, 'That cab user was not found.');
        $b = array_map([self::class, 'str'], self::body($request));
        try {
            $this->svc->saveUser($id, $b, $this->uid());
        } catch (\DomainException $e) {
            return $this->showUserForm($response, $user, $b, $e->getMessage())->withStatus(422);
        }
        $name = ($b['name'] ?? '') !== '' ? $b['name'] : 'Cab user';
        if ($id === null && !empty($b['another'])) return $this->go($response, '/cabs/users/new', $name . ' added. Add the next person.');
        return $this->go($response, '/cabs/users', $id === null ? $name . ' added.' : 'Changes saved.');
    }

    public function deleteUser(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        try {
            $this->svc->deleteUser((int) $args['id'], $this->uid());
            return $this->go($response, '/cabs/users', 'Removed from the cab list.');
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/users/' . (int) $args['id'], null, $e->getMessage());
        }
    }

    // ── Cabs ─────────────────────────────────────────────────────────────────

    public function cabForm(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id  = isset($args['id']) ? (int) $args['id'] : null;
        $cab = $id !== null ? $this->svc->cab($id) : null;
        if ($id !== null && !$cab) return $this->go($response, '/cabs/users', null, 'That cab was not found.');
        return $this->view($response, 'cab_form.php', ['tab' => 'users', 'cab' => $cab, 'old' => null, 'error' => null]);
    }

    public function saveCab(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = isset($args['id']) ? (int) $args['id'] : null;
        $b  = array_map([self::class, 'str'], self::body($request));
        try {
            $this->svc->saveCab($id, $b, $this->uid());
        } catch (\DomainException $e) {
            return $this->view($response, 'cab_form.php', ['tab' => 'users', 'cab' => $id !== null ? $this->svc->cab($id) : null, 'old' => $b, 'error' => $e->getMessage()])->withStatus(422);
        }
        $first = $id === null && !$this->svc->allUsers();
        return $this->go($response, $first ? '/cabs/users/new' : '/cabs/users', $id === null ? ($first ? 'Cab added. Now add the people who use it.' : 'Cab added.') : 'Changes saved.');
    }

    public function cabAction(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = (int) $args['id'];
        try {
            if ($args['action'] === 'restore') {
                $this->svc->restoreCab($id, $this->uid());
                return $this->go($response, '/cabs/users', 'The cab is back in use.');
            }
            $how = $this->svc->removeCab($id, $this->uid());
            return $this->go($response, '/cabs/users', $how === 'deleted' ? 'Cab removed.' : 'Cab no longer in use. Its past bills are kept.');
        } catch (\DomainException $e) {
            return $this->go($response, '/cabs/cab/' . $id, null, $e->getMessage());
        }
    }

    // ── Bills ────────────────────────────────────────────────────────────────

    public function invoices(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $q = $request->getQueryParams();
        $f = ['kind' => self::str($q['kind'] ?? ''), 'status' => self::str($q['status'] ?? ''), 'month' => self::str($q['month'] ?? '')];
        return $this->view($response, 'invoices.php', ['tab' => 'invoices', 'list' => $this->svc->invoices($f), 'f' => $f, 'unpaid' => $this->svc->unpaid(), 'company' => $this->svc->company()]);
    }

    public function invoiceForm(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $q = $request->getQueryParams();
        [$start, $end] = CabService::month($q['month'] ?? '');
        return $this->view($response, 'invoice_new.php', ['tab' => 'invoices', 'start' => $start, 'end' => min($end, date('Y-m-d')),
            'cabs' => $this->svc->cabs(), 'users' => $this->svc->allUsers(), 'kind' => ($q['kind'] ?? '') === 'staff' ? 'staff' : 'owner', 'pick' => self::str($q['for'] ?? '')]);
    }

    /** What the form on the page describes, worked out but not saved. */
    public function preview(Request $request, Response $response): Response
    {
        if (($_SESSION['role'] ?? '') !== User::ROLE_ADMIN) return $this->json($response, ['ok' => false, 'error' => 'Only admins can see this.'], 403);
        $b = self::body($request);
        try {
            if (($b['kind'] ?? '') === 'staff' && ($b['for'] ?? '') === 'all') {
                $all = $this->svc->staffDrafts($b['start'] ?? '', $b['end'] ?? '', $b['notes'] ?? '');
                return $this->json($response, ['ok' => true, 'all' => true, 'count' => count($all['ready']), 'html' => $this->part('_all_staff.php', $all)]);
            }
            $d = $this->svc->draft(self::str($b['kind'] ?? ''), (int) self::str($b['for'] ?? 0), $b['start'] ?? '', $b['end'] ?? '', $b['extras'] ?? [], $b['notes'] ?? '');
        } catch (\DomainException $e) {
            return $this->json($response, ['ok' => false, 'error' => $e->getMessage()], 422);
        }
        return $this->json($response, ['ok' => true, 'all' => false, 'gaps' => self::gaps($d), 'total' => $d['total'],
            'html' => $this->part('_document.php', ['d' => $d, 'no' => null, 'made' => date('Y-m-d'), 'status' => 'draft', 'paid' => null])]);
    }

    /** "Everyone: 15", "Cynthia Knight: 3, 5": days that still need marking, shared ones said once. */
    private static function gaps(array $d): array
    {
        $people = [];
        foreach ($d['unmarked'] as $days) {
            foreach ($days as $x) $people[$x] = ($people[$x] ?? 0) + 1;
        }
        $shared = array_keys(array_filter($people, fn($n, $x) => $n > 1 && $n === $d['riding'][$x], ARRAY_FILTER_USE_BOTH));
        sort($shared);
        $say = fn(string $who, array $days): string => $who . ': ' . implode(', ', array_map(fn($x) => CabService::nice($x, 'j'), array_slice($days, 0, 10)))
            . (count($days) > 10 ? ' and ' . (count($days) - 10) . ' more days' : '');
        $out = $shared ? [$say('Everyone', $shared)] : [];
        foreach ($d['unmarked'] as $name => $days) {
            if ($rest = array_values(array_diff($days, $shared))) $out[] = $say((string) $name, $rest);
        }
        return count($out) > 8 ? array_merge(array_slice($out, 0, 8), ['and ' . (count($out) - 8) . ' more people']) : $out;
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
        if (($_SESSION['role'] ?? '') !== User::ROLE_ADMIN) return $this->json($response, ['ok' => false, 'error' => 'Only admins can make bills.'], 403);
        $b = self::body($request);
        try {
            if (($b['kind'] ?? '') === 'staff' && ($b['for'] ?? '') === 'all') {
                $n = $this->svc->createStaffInvoices($b['start'] ?? '', $b['end'] ?? '', $b['notes'] ?? '', $this->uid());
                $_SESSION['cab_flash'] = ['ok' => $n === 1 ? '1 staff invoice saved.' : "{$n} staff invoices saved.", 'bad' => null];
                return $this->json($response, ['ok' => true, 'to' => '/cabs/invoices?kind=staff&month=' . substr(self::str($b['start']), 0, 7)]);
            }
            $id = $this->svc->createInvoice(self::str($b['kind'] ?? ''), (int) self::str($b['for'] ?? 0), $b['start'] ?? '', $b['end'] ?? '', $b['extras'] ?? [], $b['notes'] ?? '', $this->uid());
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
