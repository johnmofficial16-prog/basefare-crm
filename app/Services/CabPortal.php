<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * What the vendor and the staff see and do in the cab app at /ride.
 *
 * Everything starts from the signed-in login (CabLogin::who): a vendor reaches only their own
 * cabs and the people on them, a staff member only their own rides. Ids sent by the phone are
 * always looked up inside that.
 */
class CabPortal
{
    public const STAYS = 5400;   // a trip stays on the screen this long after its time

    private CabVendors $vendors;

    public function __construct(private CabService $svc)
    {
        $this->vendors = new CabVendors($svc);
    }

    public function vendors(): CabVendors
    {
        return $this->vendors;
    }

    /** The coming trips of a cab, soonest first: [day, leg: pick|drop, at]. Days off and holidays are not in it. */
    public function trips(object $cab, int $days = 8, ?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $out   = [];
        foreach ($this->svc->record()->days($cab, CabService::addDays($today, -1), CabService::addDays($today, $days), $now) as $d => $x) {
            foreach ($x['state'] === 'run' ? ['pick' => $x['pickAt'], 'drop' => $x['dropAt']] : [] as $leg => $at) {
                if ($at >= $now - self::STAYS) {
                    $out[] = ['day' => $d, 'leg' => $leg, 'at' => $at];
                }
            }
        }
        usort($out, fn($a, $b) => $a['at'] <=> $b['at']);
        return $out;
    }

    /** People on a cab who ride on a day. Someone switched off in the CRM is not among them. */
    private function riders(int $cabId, ?string $day = null): array
    {
        $day ??= date('Y-m-d');
        return DB::table('cab_users as u')->leftJoin('users as s', 's.id', '=', 'u.user_id')->where('u.cab_id', $cabId)->where('u.vendor_state', 'ok')
            ->where(fn($q) => $q->whereNull('u.user_id')->orWhere(fn($w) => $w->where('s.status', 'active')->whereNull('s.deleted_at')))
            ->where('u.starts_on', '<=', $day)->where(fn($q) => $q->whereNull('u.ends_on')->orWhere('u.ends_on', '>=', $day))
            ->orderBy('u.name')->orderBy('u.id')->get(['u.*'])->keyBy('id')->all();
    }

    private function off(array $ids, string $day, string $leg): array
    {
        return $ids ? DB::table('cab_cancels')->whereIn('cab_user_id', $ids)->where('day', $day)->where('leg', $leg)->pluck('cab_user_id')->map(fn($v) => (int) $v)->all() : [];
    }

    // =========================================================================
    // What each app shows
    // =========================================================================

    public function state(object $login): array
    {
        $out = ['role' => $login->kind, 'lang' => $login->lang, 'push' => $login->push, 'now' => time() * 1000, 'name' => $login->owner->name, 'notices' => CabLogin::notices($login)];
        return $out + ($login->kind === 'vendor' ? $this->vendorState($login->owner) : $this->staffState($login->owner));
    }

    private static function ms(array $trips): array
    {
        return array_map(fn($t) => ['at' => $t['at'] * 1000] + $t, $trips);
    }

    private function vendorState(object $v): array
    {
        $cabs = $people = $asks = $drivers = [];
        $mine = $this->vendors->cabs((int) $v->id);
        $docs = [];
        foreach ($this->vendors->files((int) $v->id) as $f) {
            $docs[$f->kind . ':' . (int) $f->driver_id] ??= ['name' => $f->name, 'url' => CabVendors::url($f), 'pic' => str_starts_with($f->mime, 'image/'), 'at' => strtotime($f->created_at) * 1000];
        }
        foreach ($mine as $id => $c) {
            $trips = array_slice($this->trips($c, 8), 0, 2);
            foreach ($trips as &$t) {
                $on = $this->riders($id, $t['day']);
                $t['people'] = array_keys($on);
                $t['off']    = $this->off(array_keys($on), $t['day'], $t['leg']);
            }
            unset($t);
            $cabs[] = ['id' => $id, 'no' => $c->vehicle_no !== '' ? $c->vehicle_no : $c->owner_name, 'trips' => self::ms($trips), 'rate' => (float) ($this->vendors->rate($id, date('Y-m-d'))->rate ?? 0)];
            foreach ($this->svc->record()->drivers($id) as $d) {
                if ($d->left_with !== null && (int) $d->left_with !== (int) $v->id) {
                    continue;   // the vendor before them brought this one
                }
                $drivers[] = ['id' => (int) $d->id, 'cab' => $id, 'name' => $d->name, 'phone' => $d->phone, 'lang' => $d->lang, 'licence_no' => $d->licence_no, 'on' => (bool) $d->active,
                    'seen' => $d->last_seen_at ? strtotime($d->last_seen_at) * 1000 : null, 'link' => $d->active ? CabRecord::link($d) : null, 'photo' => $docs['photo:' . $d->id] ?? null, 'licence' => $docs['licence:' . $d->id] ?? null];
            }
        }
        $today = date('Y-m-d');
        $rows  = $mine ? DB::table('cab_users as u')->leftJoin('users as s', 's.id', '=', 'u.user_id')->whereIn('u.cab_id', array_keys($mine))->whereIn('u.vendor_state', ['ok', 'ask', 'charge'])
            ->where(fn($q) => $q->whereNull('u.user_id')->orWhere(fn($w) => $w->where('s.status', 'active')->whereNull('s.deleted_at')))
            ->where(fn($q) => $q->whereNull('u.ends_on')->orWhere('u.ends_on', '>=', CabService::addDays($today, -1)))->orderBy('u.name')->orderBy('u.id')->get(['u.*'])
            ->filter(fn($u) => CabLogin::stillRides($u))->all() : [];
        foreach ($rows as $u) {
            $one = ['id' => (int) $u->id, 'cab' => (int) $u->cab_id, 'name' => $u->name, 'area' => $u->area, 'phone' => $u->phone, 'phone2' => $u->phone2 ?? '', 'from' => $u->starts_on > $today ? $u->starts_on : null, 'state' => $u->vendor_state];
            if ($u->vendor_state === 'ok') {
                $people[] = $one;
            } else {
                $asks[] = $one + ['rate' => (float) ($this->vendors->latest((int) $u->cab_id)->rate ?? 0), 'rate_from' => ($l = $this->vendors->latest((int) $u->cab_id)) && $l->from_date > $today ? $l->from_date : null, 'asked' => $u->vendor_state === 'charge' ? (float) DB::table('cab_charge_asks')->where('cab_user_id', $u->id)->where('state', 'pending')->orderByDesc('id')->value('rate_new') : null];
            }
        }
        return ['cabs' => $cabs, 'people' => $people, 'asks' => $asks, 'drivers' => $drivers, 'roster' => $docs['roster:0'] ?? null,
            'me' => ['phone' => $v->phone, 'contact' => $v->contact_name, 'address' => $v->address, 'tax' => $v->tax_no, 'bank' => CabVendors::tail(CabVendors::bank($v->bank_enc)),
                'bank_new' => CabVendors::tail(CabVendors::bank($v->bank_new_enc)), 'agreement' => $docs['agreement:0'] ?? null]];
    }

    private function staffState(object $u): array
    {
        $trips = array_values(array_filter($this->trips($u->cab, 8), fn($t) => $t['day'] >= $u->starts_on && ($u->ends_on === null || $t['day'] <= $u->ends_on)));
        $off   = DB::table('cab_cancels')->where('cab_user_id', $u->id)->where('day', '>=', date('Y-m-d', time() - 2 * 86400))->get(['day', 'leg'])->map(fn($c) => $c->day . $c->leg)->all();
        foreach ($trips as &$t) {
            $t['off'] = in_array($t['day'] . $t['leg'], $off, true);
        }
        unset($t);
        $v = ($u->cab->vendor_id ?? null) ? $this->vendors->get((int) $u->cab->vendor_id) : null;
        return ['trips' => self::ms($trips), 'cab' => $u->cab->vehicle_no, 'area' => $u->area, 'from' => $u->starts_on > date('Y-m-d') ? $u->starts_on : null,
            'drivers' => array_values(array_map(fn($d) => ['name' => $d->name, 'phone' => $d->phone], array_filter($this->svc->record()->drivers((int) $u->cab_id), fn($d) => $d->active))),
            'vendor' => $v && $v->active ? ['name' => $v->name, 'phone' => $v->phone, 'told' => $this->vendors->forCab($u->cab) !== null && CabLogin::of('vendor', (int) $v->id) !== null] : null];
    }

    public function money(object $login): array
    {
        if ($login->kind !== 'vendor') {
            throw new \DomainException('@bad');
        }
        $files = [];
        foreach ($this->vendors->files((int) $login->owner->id, ['kind' => 'invoice']) as $f) {
            $files[(int) $f->id] = $f;
        }
        $out = [];
        foreach ($this->vendors->months((int) $login->owner->id) as $m => $x) {
            $f = $x['sent'] ? ($files[(int) $x['sent']->file_id] ?? null) : null;
            $paid = array_filter($x['bills'], fn($b) => $b->status === 'paid');
            $out[] = ['month' => $m, 'days' => $x['days'], 'money' => $x['money'], 'wait' => $x['wait'], 'over' => $x['over'], 'due' => $x['due'], 'paid' => $x['paid'],
                'sent' => $x['sent'] ? ['amount' => (float) $x['sent']->amount, 'url' => $f ? CabVendors::url($f) : null, 'name' => $f->name ?? '', 'pic' => $f && str_starts_with($f->mime, 'image/')] : null,
                'bills' => array_values(array_map(fn($b) => ['total' => (float) $b->total, 'on' => $b->paid_on, 'how' => $b->paid_how, 'ref' => $b->paid_ref], $paid))];
        }
        return $out;
    }

    // =========================================================================
    // What they can do
    // =========================================================================

    /** At most this many in an hour, counted in the activity log, so nobody's phone can be flooded. */
    public static function notTooMany(string $action, string $type, int $id, int $max): void
    {
        if (DB::table('activity_log')->where('entity_type', $type)->where('entity_id', $id)->where('action', $action)->where('created_at', '>', date('Y-m-d H:i:s', time() - 3600))->count() >= $max) {
            throw new \DomainException('@wait');
        }
    }

    /** Staff: not coming, or coming after all. $leg: pick, drop, or both = what is still to come of that cab day. */
    public function cancel(object $login, mixed $day, mixed $leg, bool $off, ?int $now = null): void
    {
        $now ??= time();
        $u   = $login->owner;
        $hit = $gone = [];
        foreach ($login->kind === 'staff' ? $this->trips($u->cab, 8, $now) : [] as $t) {
            if ($t['day'] === $day && ($leg === 'both' || $t['leg'] === $leg) && $day >= $u->starts_on && ($u->ends_on === null || $day <= $u->ends_on)) {
                $t['at'] > $now ? $hit[$t['leg']] = $t['at'] : $gone[] = $t['leg'];
            }
        }
        if (!$hit) {
            throw new \DomainException($gone ? '@late' : '@gone');
        }
        self::notTooMany('cab_rider_cancel', 'cab_users', (int) $u->id, 30);
        foreach (array_keys($hit) as $l) {
            $key = ['cab_user_id' => $u->id, 'day' => $day, 'leg' => $l];
            if (($off ? DB::table('cab_cancels')->insertOrIgnore($key + ['created_at' => date('Y-m-d H:i:s')]) : DB::table('cab_cancels')->where($key)->delete()) !== 1) {
                unset($hit[$l]);   // already so: the button was pressed twice
            }
        }
        if (!$hit) {
            return;
        }
        $what = count($hit) === 2 ? 'both' : array_key_first($hit);
        $this->svc->log((int) ($u->user_id ?? 0), 'cab_rider_cancel', 'cab_users', (int) $u->id, ['name' => $u->name, 'day' => $day, 'leg' => $what, 'coming' => !$off]);
        if ($v = $this->vendors->forCab($u->cab)) {
            CabLogin::tell('vendor', [(int) $v->id], $off ? 'off' : 'on', ['name' => $u->name, 'leg' => $what, 'at' => min($hit)]);
        }
    }

    /**
     * Vendor: the cab is late, another one is coming, or there is none today.
     * @return array{sent: int, call: list<array{name: string, phone: string, phone2: string}>} how many phones took the alert, and who must be called
     */
    public function problem(object $login, array $in, ?int $now = null): array
    {
        $v   = $login->owner;
        $cab = $login->kind === 'vendor' ? ($this->vendors->cabs((int) $v->id)[(int) ($in['cab'] ?? 0)] ?? null) : null;
        if (!$cab) {
            throw new \DomainException('@gone');
        }
        $trip = null;
        foreach (array_slice($this->trips($cab, 8, $now), 0, 4) as $t) {
            if ($t['day'] === ($in['day'] ?? null) && $t['leg'] === ($in['leg'] ?? null)) {
                $trip = $t;
            }
        }
        if (!$trip) {
            throw new \DomainException('@gone');
        }
        $what = $in['what'] ?? '';
        $data = ['leg' => $trip['leg'], 'at' => $trip['at'], 'text' => CabService::text($in['text'] ?? '', 200)];
        if ($what === 'late') {
            $data['mins'] = (int) ($in['mins'] ?? 0);
            if ($data['mins'] < 5 || $data['mins'] > 180) {
                throw new \DomainException('@mins');
            }
        } elseif ($what === 'other') {
            $data['plate']  = mb_strtoupper(CabService::text($in['plate'] ?? '', 40));
            $data['driver'] = CabService::text($in['driver'] ?? '', 80);
            if ($data['plate'] === '') {
                throw new \DomainException('@plate');
            }
        } elseif ($what === 'msg' ? $data['text'] === '' : $what !== 'none') {
            throw new \DomainException('@text');
        }
        self::notTooMany('cab_vendor_problem', 'cabs', (int) $cab->id, 20);
        $on  = $this->riders((int) $cab->id, $trip['day']);
        $off = $this->off(array_keys($on), $trip['day'], $trip['leg']);
        $to  = array_diff_key($on, array_flip($off));
        $this->vendors->log($v, 'cab_vendor_problem', ['what' => $what, 'day' => $trip['day']] + $data, 'cabs', (int) $cab->id);
        if ($what === 'none') {
            DB::table('cab_alerts')->insertOrIgnore(['cab_id' => $cab->id, 'day' => $trip['day'], 'kind' => CabRecord::NO_CAB, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $got = CabLogin::tell('staff', array_keys($to), $what, $data);
        if ($what !== 'late') {
            $this->vendors->tellOffice($v, ['none' => 'No cab from ' . $v->name, 'other' => 'Another cab is coming', 'msg' => $v->name . ' wrote to the staff'][$what], ($trip['leg'] === 'pick' ? 'Pick-up' : 'Drop') . ', ' . date('D j M, g:i a', $trip['at'])
                . ($what === 'other' ? ': ' . trim($data['plate'] . ', ' . $data['driver'], ', ') : '') . ($data['text'] !== '' ? '. ' . $data['text'] : ''));
        }
        return ['sent' => count($got), 'call' => array_values(array_map(fn($u) => ['name' => $u->name, 'phone' => $u->phone, 'phone2' => $u->phone2 ?? ''], array_diff_key($to, array_flip($got))))];
    }

    private function ownDriver(object $v, int $id): object
    {
        $d = DB::table('cab_drivers')->where('id', $id)->first();
        if (!$d || !isset($this->vendors->cabs((int) $v->id)[(int) $d->cab_id]) || ($d->left_with !== null && (int) $d->left_with !== (int) $v->id)) {
            throw new \DomainException('@gone');
        }
        return $d;
    }

    /** Vendor: add or change a driver. @return int the driver's id */
    public function saveDriver(object $login, array $in): int
    {
        $v  = $login->owner;
        $id = (int) ($in['id'] ?? 0) ?: null;
        $d  = $id ? $this->ownDriver($v, $id) : null;
        $cab = $d ? (int) $d->cab_id : (int) ($in['cab'] ?? 0);
        if ($login->kind !== 'vendor' || !isset($this->vendors->cabs((int) $v->id)[$cab])) {
            throw new \DomainException('@gone');
        }
        if (CabService::text($in['name'] ?? '', 80) === '') {
            throw new \DomainException('@name');
        }
        if (CabLogin::phoneKey($in['phone'] ?? '') === null) {
            throw new \DomainException('@phone');
        }
        if (!$d && DB::table('cab_drivers')->where('cab_id', $cab)->count() >= 30) {
            throw new \DomainException('@wait');
        }
        $id = $this->svc->record()->saveDriver($cab, $id, ['name' => $in['name'], 'phone' => $in['phone'], 'lang' => $in['lang'] ?? 'pa'], 0);
        DB::table('cab_drivers')->where('id', $id)->update(['licence_no' => mb_strtoupper(CabService::text($in['licence_no'] ?? '', 40))]);
        $this->vendors->log($v, 'cab_vendor_driver', ['driver' => CabService::text($in['name'], 80), 'new' => !$d], 'cab_drivers', $id);
        return $id;
    }

    /** Vendor: link (a new one, the old stops), stop, start. */
    public function driverAction(object $login, int $id, mixed $do): void
    {
        if ($login->kind !== 'vendor' || !in_array($do, ['link', 'stop', 'start'], true)) {
            throw new \DomainException('@bad');
        }
        $d = $this->ownDriver($login->owner, $id);
        $this->svc->record()->driverAction((int) $d->cab_id, $id, $do, 0);
        $this->vendors->log($login->owner, 'cab_vendor_driver', ['driver' => $d->name, 'did' => $do], 'cab_drivers', $id);
    }

    /** Vendor: a file from the phone. */
    public function upload(object $login, array $in, mixed $file): void
    {
        $v    = $login->owner;
        $kind = $in['kind'] ?? '';
        if ($login->kind !== 'vendor' || !in_array($kind, ['agreement', 'photo', 'licence', 'invoice'], true)) {
            throw new \DomainException('@bad');
        }
        if ($kind === 'invoice') {
            $this->vendors->putInvoice($v, $in['month'] ?? '', $in['amount'] ?? '', $file);
            return;
        }
        $driver = $kind === 'agreement' ? null : (int) $this->ownDriver($v, (int) ($in['driver'] ?? 0))->id;
        $this->vendors->putFile($file, $v, $kind, $driver, true, 0);
        $this->vendors->log($v, 'cab_vendor_file', ['kind' => $kind, 'driver' => $driver]);
        if ($kind === 'agreement') {
            $this->vendors->tellOffice($v, 'Cab agreement uploaded', $v->name . ' uploaded the agreement.');
        }
    }
}
