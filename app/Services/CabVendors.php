<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Database\Capsule\Manager as DB;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The cab vendor: their details, people they are asked to take, drivers' papers and invoices.
 *
 * What the vendor enters never becomes money by itself:
 *  - a new charge per day waits in cab_charge_asks until the office approves it;
 *  - a new bank account waits in bank_new_enc until the office approves it;
 *  - their invoice is shown next to our own day count, and what is paid is the CRM's bill.
 * The days themselves still come from the driver's app, as before. A day the vendor told staff there was
 * no cab waits for the office even if the driver says it ran (CabRecord::NO_CAB).
 */
class CabVendors
{
    public const DUE_DAY = 5;   // of the following month
    private const MAX_FILE = 8 * 1024 * 1024;
    private const PER_DAY  = 60;   // uploads by one vendor

    /** Real content type => ending. The browser's word for it is never used. */
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const SHEETS = ['xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage'], 'csv' => ['text/csv', 'text/plain', 'application/csv']];

    public function __construct(private CabService $svc)
    {
    }

    /** False until the migration has run: everything that was there before keeps working without it. */
    public static function ready(): bool
    {
        if (!CabService::ON) return false;
        static $ready = null;
        try {
            return $ready ??= DB::schema()->hasTable('cab_vendor_invoices') && DB::schema()->hasColumn('cabs', 'vendor_id');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function all(): array
    {
        return DB::table('cab_vendors')->orderByDesc('active')->orderBy('id')->get()->keyBy('id')->all();
    }

    public function get(int $id): ?object
    {
        return DB::table('cab_vendors')->where('id', $id)->first();
    }

    public function cabs(int $vendorId): array
    {
        return DB::table('cabs')->where('vendor_id', $vendorId)->where('active', 1)->orderBy('id')->get()->keyBy('id')->all();
    }

    /** The vendor of a cab, if they can be asked and told things: in use, and they have opened their app at least once. */
    public function forCab(?object $cab): ?object
    {
        $v = $cab && ($cab->vendor_id ?? null) ? $this->get((int) $cab->vendor_id) : null;
        return $v && $v->active && $v->opened_at !== null ? $v : null;
    }

    /** The same unread bell isn't rung twice: a vendor pressing a button many times must not bury the rest. */
    public static function bell(string $title, string $body, string $link): void
    {
        foreach (DB::table('users')->whereIn('role', CabService::ROLES)->where('status', 'active')->whereNull('deleted_at')->pluck('id') as $id) {
            if (!Notification::where('user_id', $id)->where('type', 'office_cab')->where('title', $title)->where('body', $body)->where('link', $link)->whereNull('read_at')->where('created_at', '>', date('Y-m-d H:i:s', time() - 3600))->exists()) {
                Notification::create(['user_id' => $id, 'type' => 'office_cab', 'title' => $title, 'body' => $body, 'link' => $link]);
            }
        }
    }

    public function tellOffice(object $vendor, string $title, string $body): void
    {
        self::bell($title, $body, '/cabs/vendor?v=' . (int) $vendor->id);
    }

    // =========================================================================
    // Details
    // =========================================================================

    /** By the office. $in['cabs'] = ids of the cabs that are theirs. */
    public function save(?int $id, array $in, array $cabs, int $by): int
    {
        $row = ['name' => CabService::text($in['name'] ?? '', 120), 'contact_name' => CabService::text($in['contact_name'] ?? '', 120), 'phone' => CabService::text($in['phone'] ?? '', 40),
            'address' => CabService::text($in['address'] ?? '', 255), 'tax_no' => mb_strtoupper(CabService::text($in['tax_no'] ?? '', 40))];
        if ($row['name'] === '') {
            throw new \DomainException("Enter the vendor's name.");
        }
        if (CabLogin::phoneKey($row['phone']) === null) {
            throw new \DomainException('Enter their 10-digit mobile number. They sign in with it.');
        }
        return $this->svc->exclusive(function () use ($id, $row, $cabs, $by) {
            $now = date('Y-m-d H:i:s');
            $was = $id !== null ? $this->get($id) : null;
            if ($id !== null && !$was) {
                throw new \DomainException('That vendor was not found.');
            }
            if ($was) {
                DB::table('cab_vendors')->where('id', $id)->update($row + ['updated_at' => $now]);
                if (CabLogin::phoneKey($was->phone) !== CabLogin::phoneKey($row['phone'])) {
                    CabLogin::end('vendor', $id);   // another number is another phone: they need a new link
                }
            } else {
                $id = (int) DB::table('cab_vendors')->insertGetId($row + ['active' => 1, 'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now]);
            }
            // Only cabs in use are on the form, so a retired one keeps its vendor
            $mine = [];
            $this->left = 0;
            foreach (DB::table('cabs')->where('active', 1)->get() as $c) {
                $want = in_array((int) $c->id, array_map('intval', $cabs), true);
                if ($want) {
                    $mine[] = (int) $c->id;
                }
                if ($want === ((int) $c->vendor_id === $id)) {
                    continue;
                }
                if ($c->vendor_id !== null) {
                    $this->release((int) $c->id, (int) $c->vendor_id, $by);
                    $this->left++;
                }
                DB::table('cabs')->where('id', $c->id)->update(['vendor_id' => $want ? $id : null]);
                $this->span((int) $c->id, $want ? $id : null);
            }
            $this->svc->log($by, $was ? 'cab_vendor_updated' : 'cab_vendor_added', 'cab_vendors', $id, $row + ['cabs' => $mine]);
            return $id;
        });
    }

    /** How many cabs left a vendor in the last save(): their drivers' links have stopped, and the office should know. */
    public int $left = 0;

    /** From today the cab is $vendorId's, or nobody's. */
    private function span(int $cabId, ?int $vendorId): void
    {
        $today = date('Y-m-d');
        $last  = DB::table('cab_vendor_spans')->where('cab_id', $cabId)->orderByDesc('id')->first();
        if ($last && $last->to_date === null) {
            // Given away again on the day they got it, or to someone who never used the app: as if it never happened
            $last->from_date >= $today || ($this->get((int) $last->vendor_id)->opened_at ?? null) === null ? DB::table('cab_vendor_spans')->where('id', $last->id)->delete()
                : DB::table('cab_vendor_spans')->where('id', $last->id)->update(['to_date' => CabService::addDays($today, -1)]);
            $last = DB::table('cab_vendor_spans')->where('cab_id', $cabId)->orderByDesc('id')->first();
        }
        if ($vendorId === null) {
            return;
        }
        if ($last && (int) $last->vendor_id === $vendorId) {
            DB::table('cab_vendor_spans')->where('id', $last->id)->update(['to_date' => null]);   // back with the one who had it last: one time, not two
            return;
        }
        // The first vendor of a cab has run it all along
        DB::table('cab_vendor_spans')->insert(['cab_id' => $cabId, 'vendor_id' => $vendorId, 'from_date' => $last ? $today : '2000-01-01', 'to_date' => null]);
    }

    /** The first day of a cab that its present vendor, and the drivers they send, may see. Null = no limit. */
    public static function since(object $cab): ?string
    {
        return ($cab->vendor_id ?? null) === null ? null : DB::table('cab_vendor_spans')->where('cab_id', $cab->id)->where('vendor_id', $cab->vendor_id)->whereNull('to_date')->value('from_date');
    }

    /** A bill is for one vendor. Null when $start to $end is, else the day the cab changed hands. */
    public static function changedHands(int $cabId, string $start, string $end): ?string
    {
        return !self::ready() ? null : DB::table('cab_vendor_spans')->where('cab_id', $cabId)->where('from_date', '>', $start)->where('from_date', '<=', $end)->min('from_date');
    }

    /**
     * A cab leaves its vendor. Their drivers' links stop for good, because they show the cab's days and money and can
     * fill them in: switching a driver on again gives a new link. And nobody is left waiting for an answer that will
     * never come. Only call inside exclusive().
     */
    private function release(int $cabId, int $vendorId, int $by): void
    {
        $now = date('Y-m-d H:i:s');
        $this->svc->record()->endLinks($cabId, $vendorId);
        DB::table('cab_charge_asks')->where('cab_id', $cabId)->where('state', 'pending')->update(['state' => 'dropped', 'decided_by' => $by ?: null, 'decided_at' => $now]);
        DB::table('cab_users')->where('cab_id', $cabId)->where('vendor_state', '!=', 'ok')->update(['vendor_state' => 'ok', 'vendor_note' => '', 'updated_at' => $now]);
    }

    /** By the vendor. Not the name or the sign-in number: those are the office's. */
    public function saveOwn(object $vendor, array $in): void
    {
        $row = ['contact_name' => CabService::text($in['contact_name'] ?? '', 120), 'address' => CabService::text($in['address'] ?? '', 255), 'tax_no' => mb_strtoupper(CabService::text($in['tax_no'] ?? '', 40))];
        DB::table('cab_vendors')->where('id', $vendor->id)->update($row + ['updated_at' => date('Y-m-d H:i:s')]);
        $this->log($vendor, 'cab_vendor_details', $row);
    }

    /** Something the vendor did, for the activity log. */
    public function log(object $vendor, string $action, array $details, string $type = 'cab_vendors', ?int $id = null): void
    {
        $this->svc->log(0, $action, $type, $id ?? (int) $vendor->id, ['vendor' => $vendor->name] + $details);
    }

    public function setActive(int $id, bool $on, int $by): void
    {
        $this->svc->exclusive(function () use ($id, $on, $by) {
            if (!$this->get($id)) {
                throw new \DomainException('That vendor was not found.');
            }
            DB::table('cab_vendors')->where('id', $id)->update(['active' => $on ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);
            if (!$on) {
                CabLogin::end('vendor', $id);
                foreach (DB::table('cabs')->where('vendor_id', $id)->pluck('id') as $cab) {   // retired ones too: they can come back
                    $this->release((int) $cab, $id, $by);
                }
            }
            $this->svc->log($by, $on ? 'cab_vendor_on' : 'cab_vendor_off', 'cab_vendors', $id, []);
        });
    }

    // =========================================================================
    // Bank account
    // =========================================================================

    /** @return array{holder: string, account: string, ifsc: string, upi: string}|null */
    public static function bank(?string $enc): ?array
    {
        try {
            return $enc === null ? null : (json_decode((new EncryptionService())->decrypt($enc), true) ?: null);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function askBank(object $vendor, array $in): void
    {
        CabPortal::notTooMany('cab_vendor_bank_asked', 'cab_vendors', (int) $vendor->id, 10);
        $b = ['holder' => CabService::text($in['holder'] ?? '', 120), 'account' => preg_replace('/[\s-]/', '', (string) ($in['account'] ?? '')),
            'ifsc' => strtoupper(preg_replace('/\s/', '', (string) ($in['ifsc'] ?? ''))), 'upi' => preg_replace('/\s/', '', (string) ($in['upi'] ?? ''))];
        if ($b['holder'] === '') {
            throw new \DomainException('@bank_name');
        }
        if ($b['account'] === '' && $b['upi'] === '') {
            throw new \DomainException('@bank_one');
        }
        if ($b['account'] !== '' && !preg_match('/^\d{8,18}$/D', $b['account'])) {
            throw new \DomainException('@bank_account');
        }
        if ($b['account'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/D', $b['ifsc'])) {
            throw new \DomainException('@bank_ifsc');
        }
        if ($b['upi'] !== '' && !preg_match('/^([\w.\-]{2,100}@[A-Za-z]{2,40}|[5-9]\d{9})$/D', $b['upi'])) {
            throw new \DomainException('@bank_upi');
        }
        DB::table('cab_vendors')->where('id', $vendor->id)->update(['bank_new_enc' => (new EncryptionService())->encrypt((string) json_encode($b, JSON_UNESCAPED_UNICODE)), 'bank_new_at' => date('Y-m-d H:i:s')]);
        $this->log($vendor, 'cab_vendor_bank_asked', ['account' => self::tail($b)]);
        $this->tellOffice($vendor, 'New bank account to approve', "{$vendor->name} sent a new bank account. Call them before you approve it.");
    }

    /** Only the end of the number: enough to recognise it, not to use it. */
    public static function tail(?array $b): string
    {
        return !$b ? '' : ($b['account'] !== '' ? '•••• ' . substr($b['account'], -4) : (str_contains($b['upi'], '@') ? mb_substr($b['upi'], 0, 2) . '•••' . strstr($b['upi'], '@') : '•••••• ' . substr($b['upi'], -4)));
    }

    /** What the page showed, so that a second account sent in between is never approved unseen. */
    public static function bankMark(object $v): string
    {
        return $v->bank_new_enc === null ? '' : hash('sha256', $v->bank_new_enc);
    }

    public function decideBank(int $id, bool $yes, string $seen, int $by): void
    {
        $this->svc->exclusive(function () use ($id, $yes, $seen, $by) {
            $v = $this->get($id);
            if (!$v || $v->bank_new_enc === null || !hash_equals(self::bankMark($v), $seen)) {
                throw new \DomainException('This has changed since you opened the page. Please look again.');
            }
            DB::table('cab_vendors')->where('id', $id)->update(($yes ? ['bank_enc' => $v->bank_new_enc] : []) + ['bank_new_enc' => null, 'bank_new_at' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->svc->log($by, $yes ? 'cab_vendor_bank_approved' : 'cab_vendor_bank_refused', 'cab_vendors', $id, ['account' => self::tail(self::bank($v->bank_new_enc))]);
        });
        CabLogin::tell('vendor', [$id], $yes ? 'bank_y' : 'bank_n', []);
    }

    // =========================================================================
    // New people
    // =========================================================================

    /** The charge that applies to a cab on a day. */
    public function rate(int $cabId, string $day): ?object
    {
        $hit = null;
        foreach ($this->svc->record()->plans($cabId) as $p) {
            if ($p->from_date <= $day || $hit === null) {
                $hit = $p;
            }
        }
        return $hit;
    }

    /** The last rate there is, also when it starts later: what the cab will cost once everything planned applies. */
    public function latest(int $cabId): ?object
    {
        return array_slice($this->svc->record()->plans($cabId), -1)[0] ?? null;
    }

    public function askAbout(object $user): void
    {
        $cab = $this->svc->cab((int) $user->cab_id);
        if ($v = $this->forCab($cab)) {
            CabLogin::tell('vendor', [(int) $v->id], 'ask', ['name' => $user->name, 'from' => max($user->starts_on, date('Y-m-d'))]);
        }
    }

    /** The vendor's answer about one person: yes, yes with a new charge, or no. */
    public function answer(object $vendor, int $userId, mixed $say, mixed $rate, mixed $why): void
    {
        $this->svc->exclusive(function () use ($vendor, $userId, $say, $rate, $why) {
            $u = DB::table('cab_users')->where('id', $userId)->first();
            if (!$u || !isset($this->cabs((int) $vendor->id)[(int) $u->cab_id])) {
                throw new \DomainException('@gone');
            }
            if ($u->vendor_state !== 'ask') {
                throw new \DomainException('@answered');
            }
            $cab = $this->svc->cab((int) $u->cab_id);
            $now = (float) ($this->latest((int) $cab->id)->rate ?? 0);
            $set = ['updated_at' => date('Y-m-d H:i:s')];
            if ($say === 'no') {
                $set += ['vendor_state' => 'no', 'vendor_note' => CabService::text($why, 200)];
                $this->tellOffice($vendor, "No seat for {$u->name}", $vendor->name . ' said no' . ($set['vendor_note'] !== '' ? ': ' . $set['vendor_note'] : '.'));
            } elseif ($say === 'yes') {
                try {
                    $new = $rate === null || $rate === '' ? $now : CabService::money($rate, 'the charge');
                } catch (\DomainException $e) {
                    throw new \DomainException('@rate');
                }
                if ($new <= 0) {
                    throw new \DomainException('@rate');
                }
                if (abs($new - $now) < 0.005) {
                    $set += ['vendor_state' => 'ok', 'vendor_note' => ''];
                    self::bell("{$u->name} can use the cab", "{$vendor->name} said yes. Now send {$u->name} the app.", '/cabs/users');
                } else {
                    DB::table('cab_charge_asks')->insert(['cab_id' => $cab->id, 'cab_user_id' => $u->id, 'rate_now' => $now, 'rate_new' => $new, 'state' => 'pending', 'created_at' => date('Y-m-d H:i:s')]);
                    $set += ['vendor_state' => 'charge', 'vendor_note' => ''];
                    $this->tellOffice($vendor, 'New cab charge to approve', "{$vendor->name} asks for " . CabService::inr($new) . ' a day instead of ' . CabService::inr($now) . ", to take {$u->name}.");
                }
            } else {
                throw new \DomainException('@bad');
            }
            DB::table('cab_users')->where('id', $u->id)->update($set);
            $this->log($vendor, 'cab_vendor_answer', ['person' => $u->name, 'answer' => $set['vendor_state']] + (isset($new) ? ['rate' => $new] : []), 'cab_users', (int) $u->id);
        });
    }

    public function charges(int $vendorId): array
    {
        return DB::table('cab_charge_asks as a')->join('cabs as c', 'c.id', '=', 'a.cab_id')->join('cab_users as u', 'u.id', '=', 'a.cab_user_id')
            ->where('c.vendor_id', $vendorId)->where('a.state', 'pending')->where('u.vendor_state', 'charge')->orderBy('a.id')
            ->get(['a.*', 'u.name', 'u.starts_on', 'u.area', 'c.vehicle_no', 'c.owner_name'])->all();
    }

    /**
     * The office decides a new charge. Yes: it is the rate from $from on, and the person is on the cab.
     * Other charges asked for the same cab were based on the old rate, so those people are asked about again.
     * @return array{name: string, from: string|null, others: int, next: object|null} next = a different rate already planned for later
     */
    public function decideCharge(int $askId, bool $yes, mixed $from, int $by): array
    {
        $from = CabService::date($from);
        if ($yes && $from === null) {
            throw new \DomainException('Enter the day the new charge starts.');
        }
        [$vendorId, $what, $data, $again, $next] = $this->svc->exclusive(function () use ($askId, $yes, $from, $by) {
            $a = DB::table('cab_charge_asks')->where('id', $askId)->where('state', 'pending')->first();
            $u = $a ? $this->svc->user((int) $a->cab_user_id) : null;
            if (!$a || !$u || $u->vendor_state !== 'charge' || (int) $u->cab_id !== (int) $a->cab_id) {
                throw new \DomainException('This has changed since you opened the page. Please look again.');
            }
            $cab = $this->svc->cab((int) $a->cab_id);
            if ($yes) {
                $p = $this->rate((int) $cab->id, $from);
                $from = $this->svc->record()->putRate((int) $cab->id, $p, $from, (float) $a->rate_new, $by);
            }
            DB::table('cab_charge_asks')->where('id', $askId)->update(['state' => $yes ? 'yes' : 'no', 'decided_by' => $by ?: null, 'decided_at' => date('Y-m-d H:i:s')]);
            DB::table('cab_users')->where('id', $u->id)->update(['vendor_state' => $yes ? 'ok' : 'ask', 'updated_at' => date('Y-m-d H:i:s')]);
            $again = [];
            foreach ($yes ? DB::table('cab_charge_asks')->where('cab_id', $cab->id)->where('state', 'pending')->get() : [] as $o) {
                DB::table('cab_charge_asks')->where('id', $o->id)->update(['state' => 'dropped', 'decided_by' => $by ?: null, 'decided_at' => date('Y-m-d H:i:s')]);
                DB::table('cab_users')->where('id', $o->cab_user_id)->where('vendor_state', 'charge')->update(['vendor_state' => 'ask', 'updated_at' => date('Y-m-d H:i:s')]);
                $again[] = (int) $o->cab_user_id;
            }
            $now  = (float) ($this->latest((int) $cab->id)->rate ?? $a->rate_now);
            $next = $yes ? DB::table('cab_plans')->where('cab_id', $cab->id)->where('from_date', '>', $from)->where('rate', '!=', $a->rate_new)->orderBy('from_date')->first() : null;
            $this->svc->log($by, $yes ? 'cab_charge_approved' : 'cab_charge_refused', 'cabs', (int) $cab->id, ['person' => $u->name, 'from' => $from, 'was' => $a->rate_now, 'asked' => $a->rate_new]);
            return [(int) $cab->vendor_id, $yes ? 'rate_y' : 'rate_n', ['name' => $u->name, 'rate' => $yes ? $a->rate_new : $now] + ($yes ? ['from' => $from] : []), $again, $next];
        });
        CabLogin::tell('vendor', [$vendorId], $what, $data);
        foreach ($again as $id) {
            $this->askAbout($this->svc->user($id));
        }
        return ['name' => $data['name'], 'from' => $data['from'] ?? null, 'others' => count($again), 'next' => $next];
    }

    /** Where a person stands with the vendor when the office adds them or moves them to another cab. */
    public function startState(?object $cab): string
    {
        return $this->forCab($cab) ? 'ask' : 'ok';
    }

    /** The office settles it without the vendor (agreed on the phone), or asks again. */
    public function settlePerson(int $userId, string $do, int $by): object
    {
        $u = $this->svc->exclusive(function () use ($userId, $do, $by) {
            $u = $this->svc->user($userId);
            if (!$u || $u->vendor_state === 'ok' || !in_array($do, ['ok', 'ask'], true)) {
                throw new \DomainException('This has changed since you opened the page. Please look again.');
            }
            DB::table('cab_charge_asks')->where('cab_user_id', $userId)->where('state', 'pending')->update(['state' => 'dropped', 'decided_by' => $by ?: null, 'decided_at' => date('Y-m-d H:i:s')]);
            DB::table('cab_users')->where('id', $userId)->update(['vendor_state' => $do, 'vendor_note' => '', 'updated_at' => date('Y-m-d H:i:s')]);
            $this->svc->log($by, $do === 'ok' ? 'cab_user_put_on' : 'cab_user_asked_again', 'cab_users', $userId, ['name' => $u->name]);
            return $this->svc->user($userId);
        });
        if ($do === 'ask') {
            $this->askAbout($u);
        }
        return $u;
    }

    /** People the vendor had no seat for. */
    public function refused(int $vendorId): array
    {
        return DB::table('cab_users as u')->join('cabs as c', 'c.id', '=', 'u.cab_id')->where('c.vendor_id', $vendorId)->where('u.vendor_state', 'no')
            ->where(fn($q) => $q->whereNull('u.ends_on')->orWhere('u.ends_on', '>=', date('Y-m-d')))->orderBy('u.id')->get(['u.*'])->all();
    }

    /** The vendor to open when none was chosen: one with something waiting for the office. */
    public function first(array $all): ?object
    {
        foreach ($all as $id => $v) {
            if ($v->active && ($v->bank_new_enc !== null || $this->charges($id) || $this->refused($id))) {
                return $v;
            }
        }
        return array_values($all)[0] ?? null;
    }

    /** Things only the office can settle, all vendors. Added to the number in the sidebar. */
    public static function pending(): int
    {
        if (!self::ready()) {
            return 0;
        }
        return DB::table('cab_vendors')->where('active', 1)->whereNotNull('bank_new_enc')->count()
            + DB::table('cab_charge_asks as a')->join('cab_users as u', 'u.id', '=', 'a.cab_user_id')->where('a.state', 'pending')->where('u.vendor_state', 'charge')->count()
            + DB::table('cab_users')->where('vendor_state', 'no')->whereIn('cab_id', DB::table('cabs')->whereNotNull('vendor_id')->pluck('id'))->where(fn($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', date('Y-m-d')))->count();
    }

    // =========================================================================
    // Files. Encrypted, in storage/cab, which no web address reaches.
    // =========================================================================

    private static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cab';
    }

    public function putFile(mixed $up, object $vendor, string $kind, ?int $driverId, bool $byVendor, int $by): int
    {
        if (!$up instanceof UploadedFileInterface || $up->getError() === UPLOAD_ERR_NO_FILE) {
            throw new \DomainException('@file_none');
        }
        if (in_array($up->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $up->getSize() > self::MAX_FILE) {
            throw new \DomainException('@file_big');
        }
        if ($up->getError() !== UPLOAD_ERR_OK || (int) $up->getSize() < 1) {
            throw new \DomainException('@file_broken');
        }
        if ($byVendor && DB::table('cab_files')->where('vendor_id', $vendor->id)->where('by_vendor', 1)->where('created_at', '>', date('Y-m-d H:i:s', time() - 86400))->count() >= self::PER_DAY) {
            throw new \DomainException('@wait');
        }
        $bytes = (string) $up->getStream();
        $mime  = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $name  = CabService::text(basename(str_replace('\\', '/', (string) $up->getClientFilename())), 150);
        $ext   = self::TYPES[$mime] ?? null;
        if ($ext === null && $kind === 'roster') {
            $said = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $ext  = in_array($mime, self::SHEETS[$said] ?? [], true) ? $said : null;
            $mime = ['xlsx' => self::SHEETS['xlsx'][0], 'xls' => 'application/vnd.ms-excel', 'csv' => 'text/csv'][$ext] ?? $mime;
        }
        if ($ext === null) {
            throw new \DomainException('@file_type');
        }
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0750, true) && !is_dir(self::dir())) {
            throw new \RuntimeException('storage/cab cannot be made');
        }
        $path = bin2hex(random_bytes(20)) . '.enc';
        if (file_put_contents(self::dir() . '/' . $path, (new EncryptionService())->encrypt($bytes)) === false) {
            throw new \RuntimeException('storage/cab cannot be written');
        }
        $stem = pathinfo($name, PATHINFO_FILENAME);
        return (int) DB::table('cab_files')->insertGetId(['vendor_id' => $vendor->id, 'kind' => $kind, 'driver_id' => $driverId, 'name' => ($stem !== '' ? $stem : $kind) . '.' . $ext, 'path' => $path, 'mime' => $mime,
            'size' => strlen($bytes), 'by_vendor' => $byVendor ? 1 : 0, 'created_by' => $by ?: null, 'created_at' => date('Y-m-d H:i:s')]);
    }

    /** Newest first. @param array{kind?: string, driver?: int} $f */
    public function files(int $vendorId, array $f = []): array
    {
        return DB::table('cab_files')->where('vendor_id', $vendorId)->whereNull('removed_at')->when($f['kind'] ?? null, fn($q, $k) => $q->where('kind', $k))
            ->when($f['driver'] ?? null, fn($q, $d) => $q->where('driver_id', $d))->orderByDesc('id')->limit(200)->get()->all();
    }

    public function file(int $id): ?object
    {
        return DB::table('cab_files')->where('id', $id)->whereNull('removed_at')->first();
    }

    public function read(object $file): string
    {
        return (new EncryptionService())->decrypt((string) file_get_contents(self::dir() . '/' . basename($file->path)));
    }

    public function removeFile(int $id, int $by): void
    {
        $f = $this->file($id);
        if ($f) {
            DB::table('cab_files')->where('id', $id)->update(['removed_at' => date('Y-m-d H:i:s')]);
            @unlink(self::dir() . '/' . basename($f->path));
            $this->svc->log($by, 'cab_file_removed', 'cab_files', $id, ['kind' => $f->kind, 'name' => $f->name]);
        }
    }

    /**
     * An address that opens one file for two hours. An installed iPhone app opens files in a window
     * that isn't signed in, so the address has to carry its own proof.
     */
    public static function url(object $file): string
    {
        $until = time() + 7200;
        return '/ride/file/' . (int) $file->id . '?k=' . $until . '.' . self::sign((int) $file->id, $until);
    }

    private static function sign(int $id, int $until): string
    {
        return substr(hash_hmac('sha256', "{$id}|{$until}", hash_hkdf('sha256', (new EncryptionService())->activeKey(), 32, 'cab-file-links')), 0, 40);
    }

    public static function signed(int $id, mixed $k): bool
    {
        return is_string($k) && preg_match('/^(\d{10})\.([a-f0-9]{40})$/D', $k, $m) && (int) $m[1] >= time() && hash_equals(self::sign($id, (int) $m[1]), $m[2]);
    }

    // =========================================================================
    // Money
    // =========================================================================

    /** @return array<string, array> month => our count, the vendor's invoice, the bills, what is still to bill, when it is due; newest first */
    public function months(int $vendorId, int $count = 6): array
    {
        $spans = [];   // the times this vendor had a cab, from the cab's first rate on
        foreach (DB::table('cab_vendor_spans')->where('vendor_id', $vendorId)->orderBy('cab_id')->orderBy('id')->get() as $p) {
            $cab   = $this->svc->cab((int) $p->cab_id);
            $first = $cab ? DB::table('cab_plans')->where('cab_id', $cab->id)->min('from_date') : null;
            if ($first !== null) {
                $spans[] = [$cab, max($first, $p->from_date), $p->to_date ?? '9999-12-31'];
            }
        }
        $sent  = DB::table('cab_vendor_invoices')->where('vendor_id', $vendorId)->get()->keyBy('month')->all();
        $today = date('Y-m-d');
        $out   = [];
        for ($i = 0; $i < $count; $i++) {
            $start = date('Y-m-01', strtotime(date('Y-m-01') . " -{$i} months"));
            $m     = substr($start, 0, 7);
            $end   = date('Y-m-t', strtotime($start));
            $x = ['days' => 0.0, 'money' => 0.0, 'wait' => 0, 'over' => $end < $today, 'due' => date('Y-m-d', strtotime($start . ' +1 month +' . (self::DUE_DAY - 1) . ' days')), 'bills' => [], 'todo' => [], 'sent' => $sent[$m] ?? null];
            $had = false;
            foreach ($spans as [$c, $from, $to]) {
                [$a, $z] = [max($start, $from), min($end, $to, $today)];
                if ($a > $z) {
                    continue;
                }
                $had  = true;
                $days = $this->svc->record()->days($c, $a, $z);
                if (!$c->active) {
                    // After a cab has stopped, its empty days are not waiting for anyone
                    $stop = strtotime($c->updated_at);
                    $days = array_filter($days, fn($d) => $d['run'] !== null || $d['lock'] !== null || !in_array($d['status'], ['missing', 'open'], true) || $d['pickAt'] < $stop);
                }
                $s = CabRecord::summary($days);
                $x['days'] += $s['share']; $x['money'] += $s['money']; $x['wait'] += count($s['need']);
                // Days that count, or still may, and are on no bill yet
                $open = array_keys(array_filter($days, fn($d) => $d['lock'] === null && ($d['share'] > 0 || in_array($d['status'], ['check', 'missing', 'open'], true))));
                if ($open) {
                    $x['todo'][] = ['cab' => $c, 'from' => min($open), 'to' => max($open)];
                }
                foreach (DB::table('cab_invoices')->where('cab_id', $c->id)->where('kind', 'owner')->where('status', '!=', 'cancelled')->whereBetween('period_start', [$a, $z])
                    ->orderBy('id')->get(['id', 'cab_id', 'invoice_no', 'total', 'status', 'paid_on', 'paid_how', 'paid_ref']) as $b) {
                    $x['bills'][] = $b;
                }
            }
            if (!$had && !isset($sent[$m])) {
                continue;
            }
            $x['paid'] = $x['over'] && $x['bills'] && !$x['todo'] && !array_filter($x['bills'], fn($b) => $b->status !== 'paid');
            $out[$m] = $x;
        }
        return $out;
    }

    public function putInvoice(object $vendor, mixed $month, mixed $amount, mixed $up): void
    {
        $month = is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) ? $month : null;
        if ($month === null || $month > date('Y-m') || $month < date('Y-m', strtotime(date('Y-m-01') . ' -12 months'))) {
            throw new \DomainException('@month');
        }
        try {
            $amount = CabService::money($amount, 'the total');
        } catch (\DomainException $e) {
            throw new \DomainException('@amount');
        }
        if ($amount <= 0) {
            throw new \DomainException('@amount');
        }
        if ($this->months((int) $vendor->id, 13)[$month]['paid'] ?? false) {
            throw new \DomainException('@paid');
        }
        $file = $this->putFile($up, $vendor, 'invoice', null, true, 0);
        $now  = date('Y-m-d H:i:s');
        $was  = DB::table('cab_vendor_invoices')->where('vendor_id', $vendor->id)->where('month', $month)->first();
        DB::table('cab_vendor_invoices')->updateOrInsert(['vendor_id' => $vendor->id, 'month' => $month], ['amount' => $amount, 'file_id' => $file, 'updated_at' => $now] + ($was ? [] : ['created_at' => $now]));
        $this->log($vendor, 'cab_vendor_invoice', ['month' => $month, 'amount' => $amount, 'replaced' => (bool) $was]);
        $this->tellOffice($vendor, 'Cab invoice from ' . $vendor->name, CabService::nice($month . '-01', 'F Y') . ': ' . CabService::inr($amount) . '. Compare it with our own count.');
    }

    /** A bill was marked paid: let the vendor know. Never gets in the way of the payment itself. */
    public function tellPaid(object $invoice): void
    {
        try {
            $cab = self::ready() && $invoice->kind === 'owner' ? $this->svc->cab((int) $invoice->cab_id) : null;
            $whose = $cab ? DB::table('cab_vendor_spans')->where('cab_id', $cab->id)->where('from_date', '<=', $invoice->period_start)->where(fn($q) => $q->whereNull('to_date')->orWhere('to_date', '>=', $invoice->period_start))->value('vendor_id') : null;
            if ($whose) {
                CabLogin::tell('vendor', [(int) $whose], 'paid', ['rate' => $invoice->total, 'text' => implode(', ', array_filter([CabService::nice($invoice->period_start, 'F Y'), $invoice->paid_how, $invoice->paid_ref]))]);
            }
        } catch (\Throwable $e) {
            error_log('[cab vendor] ' . $e->getMessage());
        }
    }
}
