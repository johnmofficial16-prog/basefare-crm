<?php

namespace App\Controllers;

use App\Services\CabLogin;
use App\Services\CabService;
use App\Services\CabVendors;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Office Cab, Vendor tab (admins and managers): the vendor's details and sign-in, what waits for
 * the office, the roster, papers and invoices. Also the staff's sign-ins on the Staff page.
 */
class CabVendorController extends CabController
{
    protected CabVendors $vendors;   // the page uses it too

    /** What went wrong with a file, in words for the office. */
    private const FILE = ['@file_none' => 'Choose a file first.', '@file_big' => 'That file is too big. The limit is 8 MB.', '@file_broken' => "The file didn't arrive in one piece. Try again.",
        '@file_type' => 'Use a PDF or a photo. A roster can also be an Excel or CSV file.', '@wait' => 'Too many files today. Try again tomorrow.'];

    /** For the buttons of a page that was opened before the last update. */
    private const OLD = 'This page has been updated, so nothing was done yet. Please press the button again.';

    public function __construct()
    {
        parent::__construct();
        $this->vendors = new CabVendors($this->svc);
    }

    protected function denied(Response $response): ?Response
    {
        return parent::denied($response) ?? (CabVendors::ready() ? null : $this->view($response, 'not_ready.php', ['tab' => 'vendor']));
    }

    /** "Hello …, open this": the words that go with a sign-in link on WhatsApp. */
    public static function whatsApp(string $name, string $phone, string $link): string
    {
        return 'https://wa.me/91' . (CabLogin::phoneKey($phone) ?? '') . '?text=' . rawurlencode("Hello {$name}. This is the office cab app. Open the link and choose a PIN: {$link}\nThe link works once, for 3 days.");
    }

    private function back(Response $response, int $id, ?string $ok, ?string $bad = null): Response
    {
        return $this->go($response, '/cabs/vendor?v=' . $id, $ok, $bad);
    }

    public function page(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        unset($_SESSION['cab_waiting']);
        $all = $this->vendors->all();
        $q   = self::str($request->getQueryParams()['v'] ?? '');
        $v   = $q === 'new' ? null : ($all[(int) $q] ?? $this->vendors->first($all));
        return $this->show($response, $all, $v, null, null);
    }

    private function show(Response $response, array $all, ?object $v, ?array $old, ?string $error): Response
    {
        $data = ['tab' => 'vendor', 'all' => $all, 'v' => $v, 'old' => $old, 'error' => $error, 'cabs' => $this->svc->cabs(true)];
        if ($v) {
            $drivers = [];
            foreach ($this->vendors->cabs((int) $v->id) as $id => $c) {
                foreach ($this->rec->drivers($id) as $d) $drivers[] = $d;
            }
            $data += ['login' => CabLogin::of('vendor', (int) $v->id), 'charges' => $this->vendors->charges((int) $v->id), 'refused' => $this->vendors->refused((int) $v->id),
                'files' => $this->vendors->files((int) $v->id), 'drivers' => $drivers, 'months' => $this->vendors->months((int) $v->id)];
        }
        return $this->view($response, 'vendor.php', $data);
    }

    public function save(Request $request, Response $response): Response
    {
        if ($r = $this->denied($response)) return $r;
        $raw = $request->getParsedBody();
        $b   = self::form($request);
        $id  = (int) ($b['id'] ?? 0) ?: null;
        try {
            $new = $this->vendors->save($id, $b, is_array($raw['cabs'] ?? null) ? $raw['cabs'] : [], $this->uid());
            return $this->back($response, $new, ($id ? 'Changes saved.' : 'Vendor added. Now send them the app.') . ($this->vendors->left ? " A cab has changed vendor, so its drivers' links have stopped. Switch a driver on again under Cabs & drivers, and send the new link." : ''));
        } catch (\DomainException $e) {
            return $this->show($response, $this->vendors->all(), $id ? $this->vendors->get($id) : null, $b + ['cabs_on' => is_array($raw['cabs'] ?? null) ? $raw['cabs'] : []], $e->getMessage())->withStatus(422);
        }
    }

    public function act(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = (int) $args['id'];
        $b  = self::form($request);
        try {
            switch ($args['do']) {
                case 'send':
                    $v = $this->vendors->get($id) ?? throw new \DomainException('That vendor was not found.');
                    return $this->send($response, 'vendor', $v, $v->contact_name ?: $v->name, ($b['new'] ?? '') === '1');
                case 'link':
                    throw new \DomainException(self::OLD);
                case 'off': case 'on':
                    $this->vendors->setActive($id, $args['do'] === 'on', $this->uid());
                    $ok = $args['do'] === 'on' ? 'The vendor is back. Send them the app again, and switch their drivers on again.' : "The vendor is switched off and signed out, and their drivers' links have stopped. To keep the record going, switch a driver on again under Cabs & drivers and send the new link.";
                    break;
                default:
                    $this->vendors->decideBank($id, $args['do'] === 'bank-yes', $b['seen'] ?? '', $this->uid());
                    $ok = $args['do'] === 'bank-yes' ? 'Bank account approved.' : 'Bank account not approved. The vendor is asked to call you.';
            }
            return $this->back($response, $id, $ok);
        } catch (\DomainException $e) {
            return $this->back($response, $id, null, $e->getMessage());
        }
    }

    public function charge(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $b = self::form($request);
        $v = (int) ($b['v'] ?? 0);
        try {
            $d = $this->vendors->decideCharge((int) $args['id'], $args['do'] === 'yes', $b['from'] ?? '', $this->uid());
            return $this->back($response, $v, $args['do'] === 'yes' ? 'New charge saved from ' . CabService::nice($d['from']) . ". {$d['name']} is on the cab. Now send them the app, under Staff." . ($d['others'] ? ' The vendor is asked again about the other ' . ($d['others'] === 1 ? 'person' : $d['others'] . ' people') . ' waiting, at the new charge.' : '') . ($d['next'] ? ' From ' . CabService::nice($d['next']->from_date) . ' it is ' . CabService::inr($d['next']->rate) . ', as already planned.' : '') : "The charge stays as it was. The vendor is asked again about {$d['name']}.");
        } catch (\DomainException $e) {
            return $this->back($response, $v, null, $e->getMessage());
        }
    }

    public function addFile(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id   = (int) $args['id'];
        $kind = self::form($request)['kind'] ?? '';
        $v    = $this->vendors->get($id);
        try {
            if (!$v || !in_array($kind, ['roster', 'agreement'], true)) {
                throw new \DomainException('That vendor was not found.');
            }
            $file = $this->vendors->putFile($request->getUploadedFiles()['file'] ?? null, $v, $kind, null, false, $this->uid());
            $this->svc->log($this->uid(), 'cab_file_added', 'cab_files', $file, ['kind' => $kind, 'vendor' => $v->name]);
            if ($kind === 'roster') {
                CabLogin::tell('vendor', [$id], 'roster', []);
            }
            return $this->back($response, $id, $kind === 'roster' ? 'Roster saved. The vendor can open it now.' : 'Agreement saved.');
        } catch (\DomainException $e) {
            return $this->back($response, $id, null, self::FILE[$e->getMessage()] ?? $e->getMessage());
        }
    }

    public function file(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $f = $this->vendors->file((int) $args['id']);
        return $f ? RideController::send($response, $this->vendors, $f) : $this->go($response, '/cabs/vendor', null, 'That file was not found.');
    }

    public function removeFile(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $f = $this->vendors->file((int) $args['id']);
        if (!$f || !in_array($f->kind, ['roster', 'agreement'], true)) return $this->go($response, '/cabs/vendor', null, 'That file was not found.');
        $this->vendors->removeFile((int) $f->id, $this->uid());
        return $this->back($response, (int) $f->vendor_id, 'File removed.');
    }

    public function oldPage(Request $request, Response $response): Response
    {
        return $this->denied($response) ?? $this->go($response, '/cabs/users', null, self::OLD);
    }

    // ── Staff sign-ins, from the Staff page ──────────────────────────────────

    /**
     * Opens WhatsApp with the sign-in link, which is made here when there is none that still works.
     * @param bool $new they lost the phone or forgot the PIN: the old sign-in stops and a new link is made
     */
    private function send(Response $response, string $kind, object $who, string $name, bool $new): Response
    {
        $link = $this->svc->exclusive(function () use ($kind, $who, $new) {
            $l = CabLogin::of($kind, (int) $who->id);
            if (!$new && $l && $l->pin_hash !== null) {
                throw new \DomainException("{$who->name} has already opened the app. If they lost the phone or forgot the PIN, press \"New link\".");
            }
            if ($new || CabLogin::link($l) === null) {
                CabLogin::makeLink($kind, (int) $who->id, $who->phone, $this->uid());
                $this->svc->log($this->uid(), 'cab_login_link', $kind === 'vendor' ? 'cab_vendors' : 'cab_users', (int) $who->id, ['name' => $who->name]);
                $l = CabLogin::of($kind, (int) $who->id);
            }
            return CabLogin::link($l) ?? throw new \DomainException('The link could not be made. Please try again.');
        });
        return $response->withHeader('Location', self::whatsApp($name, $who->phone, $link))->withStatus(302);
    }

    /** send: the app, on WhatsApp. end: sign them out for good. ok / ask: settle an answer the vendor gave or owes. */
    public function person(Request $request, Response $response, array $args): Response
    {
        if ($r = $this->denied($response)) return $r;
        $id = (int) $args['id'];
        $to = self::form($request)['to'] ?? '';
        $to = preg_match('#^/cabs/vendor\?v=\d+$#D', $to) ? $to : '/cabs/users';
        try {
            $u = $this->svc->user($id) ?? throw new \DomainException('That person was not found.');
            if ($args['do'] === 'link') {
                throw new \DomainException(self::OLD);
            }
            if ($args['do'] === 'send') {
                return $this->send($response, 'staff', $u, $u->name, (self::form($request)['new'] ?? '') === '1');
            } elseif ($args['do'] === 'end') {
                $this->svc->exclusive(function () use ($id, $u) {
                    CabLogin::end('staff', $id);
                    $this->svc->log($this->uid(), 'cab_login_ended', 'cab_users', $id, ['name' => $u->name]);
                });
                $ok = "{$u->name} is signed out and can't sign in any more.";
            } else {
                $this->vendors->settlePerson($id, $args['do'], $this->uid());
                $ok = $args['do'] === 'ok' ? "{$u->name} is on the cab. Now send them the app" . ($to === '/cabs/users' ? '.' : ', under Staff.') : "The vendor is asked about {$u->name} again.";
            }
            return $this->go($response, $to, $ok);
        } catch (\DomainException $e) {
            return $this->go($response, $to, null, $e->getMessage());
        }
    }
}
