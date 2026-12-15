<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Office Cab: who uses the office cab, which days it came, and the bills.
 *
 * How the money works (John, 15 Dec 2026):
 *  - A daily rate per person. Pick-up only or drop only counts as half a day.
 *  - Two kinds of bill from the same record of days:
 *      owner  what the office pays the cab owner: every person in that cab
 *      staff  what one person owes for their own days
 *  - Each person has two daily rates (cab owner / staff). They start out equal and
 *    only differ when the office covers part of the cost.
 *  - Rates and the cab apply FROM a date (cab_user_terms), so a new rate never
 *    changes days before it.
 *  - A day covered by a bill is locked until that bill is cancelled, and the same
 *    day can never be billed twice.
 *
 * Anything the person at the screen can fix is thrown as \DomainException with a
 * message that is safe to show them.
 */
class CabService
{
    /** status => [label, share of a day] */
    public const STATUSES = [
        'both'   => ['Both ways', 1.0],
        'pickup' => ['Pick-up only', 0.5],
        'drop'   => ['Drop only', 0.5],
        'none'   => ["Didn't come", 0.0],
    ];

    public const PAID_HOW = ['Cash', 'UPI', 'Bank transfer', 'Salary deduction', 'Cheque'];

    private const MAX_RATE   = 100000;
    private const MAX_EXTRAS = 10;

    // =========================================================================
    // Small helpers
    // =========================================================================

    /** False until the migration has run, so the page can say so instead of failing. */
    public static function ready(): bool
    {
        static $ready = null;
        try {
            return $ready ??= DB::schema()->hasTable('cab_invoices');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** A real calendar date as Y-m-d, or null. */
    public static function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d && $d->format('Y-m-d') === $value ? $value : null;
    }

    /** [first day, last day] of a Y-m month. Anything unusable, or later than this month, becomes this month. */
    public static function month(mixed $value): array
    {
        $value = is_string($value) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $value) ? $value : date('Y-m');
        $first = new \DateTimeImmutable(min($value, date('Y-m')) . '-01');
        return [$first->format('Y-m-d'), $first->format('Y-m-t')];
    }

    /** Every date from $start to $end, inclusive. */
    public static function dates(string $start, string $end): array
    {
        $out = [];
        for ($d = new \DateTimeImmutable($start); $d->format('Y-m-d') <= $end; $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }
        return $out;
    }

    /** Rupees the Indian way: 1,25,000 or 1,25,000.50 */
    public static function inr(float|string|null $amount): string
    {
        $amount = round((float) $amount, 2);
        $whole  = (string) (int) floor(abs($amount) + 0.0000001);
        $paise  = (int) round((abs($amount) - (int) $whole) * 100);
        $tail   = substr($whole, -3);
        $head   = substr($whole, 0, -3);
        if ($head !== '') {
            $tail = preg_replace('/\B(?=(\d{2})+$)/', ',', $head) . ',' . $tail;
        }
        return ($amount < 0 ? '-' : '') . '₹' . $tail . ($paise ? '.' . str_pad((string) $paise, 2, '0', STR_PAD_LEFT) : '');
    }

    /** 9 → "9", 9.5 → "9.5" */
    public static function dayCount(float|string $days): string
    {
        return rtrim(rtrim(number_format((float) $days, 1, '.', ''), '0'), '.');
    }

    public static function words(float|string $amount): string
    {
        $amount = round((float) $amount, 2);
        $rupees = (int) floor($amount + 0.0000001);
        $paise  = (int) round(($amount - $rupees) * 100);
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen',
            'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two  = fn(int $n): string => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        $say  = function (int $n) use (&$say, $two, $ones): string {
            $parts = [];
            foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $size => $name) {
                if ($n >= $size) {
                    $q = intdiv($n, $size);
                    $parts[] = ($q > 99 ? $say($q) : $two($q)) . ' ' . $name;
                    $n %= $size;
                }
            }
            if ($n > 0) {
                $parts[] = $two($n);
            }
            return implode(' ', $parts);
        };
        $text = 'Rupees ' . ($rupees > 0 ? $say($rupees) : 'Zero');
        return $text . ($paise > 0 ? ' and ' . $two($paise) . ' Paise' : '') . ' Only';
    }

    /** "15 December 2026" */
    public static function nice(string $date, string $format = 'j F Y'): string
    {
        return (new \DateTimeImmutable($date))->format($format);
    }

    /** "1 to 15 December 2026", or "December 2026" for a whole month. */
    public static function periodLabel(string $start, string $end): string
    {
        $s = new \DateTimeImmutable($start);
        $e = new \DateTimeImmutable($end);
        if ($s->format('j') === '1' && $e->format('Y-m-d') === $s->format('Y-m-t')) {
            return $s->format('F Y');
        }
        return $start === $end ? $s->format('j F Y') : $s->format('j') . ' to ' . $e->format('j F Y');
    }

    private static function text(mixed $value, int $max): string
    {
        $value = is_string($value) || is_numeric($value) ? (string) $value : '';
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max);
    }

    private static function money(mixed $value, string $what): float
    {
        $value = is_string($value) || is_numeric($value) ? str_replace([',', '₹', ' '], '', (string) $value) : '';
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value) || (float) $value > self::MAX_RATE) {
            throw new \DomainException("Enter {$what} as an amount in rupees, for example 450.");
        }
        return round((float) $value, 2);
    }

    /**
     * Run a change on its own: one at a time across the whole section, all or nothing.
     * Keeps a day from being changed while the bill that includes it is being saved,
     * and two clicks from making two bills.
     */
    private function exclusive(callable $work): mixed
    {
        $got = DB::selectOne("SELECT GET_LOCK(CONCAT(LEFT(DATABASE(), 40), '.office_cab'), 10) AS ok");
        if ((int) ($got->ok ?? 0) !== 1) {
            throw new \DomainException('Someone else is saving cab records right now. Please try again.');
        }
        try {
            return DB::connection()->transaction($work);
        } finally {
            DB::selectOne("SELECT RELEASE_LOCK(CONCAT(LEFT(DATABASE(), 40), '.office_cab')) AS ok");
        }
    }

    private function log(int $by, string $action, string $type, int $id, array $details): void
    {
        DB::table('activity_log')->insert([
            'user_id' => $by ?: null, 'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // Cabs
    // =========================================================================

    public function cabs(bool $activeOnly = false): array
    {
        return DB::table('cabs')->when($activeOnly, fn($q) => $q->where('active', 1))
            ->orderByDesc('active')->orderBy('owner_name')->orderBy('id')->get()->keyBy('id')->all();
    }

    public function cab(int $id): ?object
    {
        return DB::table('cabs')->where('id', $id)->first();
    }

    /** "Harpreet Singh (PB65 AB 1234)" */
    public static function cabLabel(?object $cab): string
    {
        return $cab === null ? 'No cab' : $cab->owner_name . ($cab->vehicle_no !== '' ? " ({$cab->vehicle_no})" : '');
    }

    public function saveCab(?int $id, array $in, int $by): int
    {
        $row = [
            'owner_name'  => self::text($in['owner_name'] ?? '', 120),
            'vehicle_no'  => mb_strtoupper(self::text($in['vehicle_no'] ?? '', 40)),
            'driver_name' => self::text($in['driver_name'] ?? '', 120),
            'phone'       => self::text($in['phone'] ?? '', 40),
            'address'     => self::text($in['address'] ?? '', 255),
            'pay_details' => self::text($in['pay_details'] ?? '', 255),
        ];
        if ($row['owner_name'] === '') {
            throw new \DomainException("Enter the cab owner's name: the cab company or the driver.");
        }
        return $this->exclusive(function () use ($id, $row, $by) {
            $now = date('Y-m-d H:i:s');
            if ($id === null) {
                $id = (int) DB::table('cabs')->insertGetId($row + ['active' => 1, 'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now]);
                $this->log($by, 'cab_added', 'cabs', $id, $row);
            } else {
                if (!$this->cab($id)) {
                    throw new \DomainException('That cab was not found.');
                }
                DB::table('cabs')->where('id', $id)->update($row + ['updated_at' => $now]);
                $this->log($by, 'cab_updated', 'cabs', $id, $row);
            }
            return $id;
        });
    }

    /** Remove a cab added by mistake, or retire one that has been used. Returns 'deleted' or 'retired'. */
    public function removeCab(int $id, int $by): string
    {
        return $this->exclusive(function () use ($id, $by) {
            $cab = $this->cab($id);
            if (!$cab) {
                throw new \DomainException('That cab was not found.');
            }
            $today  = date('Y-m-d');
            $riders = DB::table('cab_users')->where(fn($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->pluck('name', 'id')->all();
            $terms  = $this->terms(array_keys($riders));
            foreach ($riders as $uid => $name) {
                $latest = end($terms[$uid]);
                if ($latest && (int) $latest->cab_id === $id) {
                    throw new \DomainException("{$name} still uses this cab. Move everyone to another cab first, or set their last day.");
                }
            }
            if (!DB::table('cab_user_terms')->where('cab_id', $id)->exists() && !DB::table('cab_invoices')->where('cab_id', $id)->exists()) {
                DB::table('cabs')->where('id', $id)->delete();
                $this->log($by, 'cab_deleted', 'cabs', $id, ['owner' => $cab->owner_name]);
                return 'deleted';
            }
            DB::table('cabs')->where('id', $id)->update(['active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->log($by, 'cab_retired', 'cabs', $id, ['owner' => $cab->owner_name]);
            return 'retired';
        });
    }

    public function restoreCab(int $id, int $by): void
    {
        if (DB::table('cabs')->where('id', $id)->update(['active' => 1, 'updated_at' => date('Y-m-d H:i:s')])) {
            $this->log($by, 'cab_restored', 'cabs', $id, []);
        }
    }

    // =========================================================================
    // Cab users and their rates
    // =========================================================================

    public function user(int $id): ?object
    {
        return DB::table('cab_users')->where('id', $id)->first();
    }

    /** People using the cab on any day of the period, by name. */
    public function usersBetween(string $start, string $end): array
    {
        return DB::table('cab_users')->where('starts_on', '<=', $end)
            ->where(fn($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $start))
            ->orderBy('name')->orderBy('id')->get()->keyBy('id')->all();
    }

    public function allUsers(): array
    {
        return DB::table('cab_users')->orderBy('name')->orderBy('id')->get()->keyBy('id')->all();
    }

    /** cab user id => their terms, oldest first. Every id asked for is present. */
    public function terms(array $ids): array
    {
        $out = array_fill_keys(array_map('intval', $ids), []);
        if ($out) {
            foreach (DB::table('cab_user_terms')->whereIn('cab_user_id', array_keys($out))->orderBy('from_date')->get() as $t) {
                $out[(int) $t->cab_user_id][] = $t;
            }
        }
        return $out;
    }

    /** The terms in force on a date: the latest that had started, else the first ones. */
    public static function termOn(array $terms, string $date): ?object
    {
        $hit = null;
        foreach ($terms as $t) {
            if ($t->from_date <= $date) {
                $hit = $t;
            }
        }
        return $hit ?? ($terms[0] ?? null);
    }

    /** CRM staff who could be picked as a cab user. */
    public function staff(): array
    {
        return DB::table('users')->where('status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'role'])->keyBy('id')->all();
    }

    /**
     * Add ($id null) or change a cab user.
     * On a change, a different cab or rate applies from $in['terms_from'].
     */
    public function saveUser(?int $id, array $in, int $by): int
    {
        $userId = (int) ($in['user_id'] ?? 0) ?: null;
        $name   = self::text($in['name'] ?? '', 120);
        if ($userId !== null) {
            $staff = DB::table('users')->where('id', $userId)->whereNull('deleted_at')->first(['id', 'name']);
            if (!$staff) {
                throw new \DomainException('That staff member was not found. Pick them again.');
            }
            $name = $name !== '' ? $name : self::text($staff->name, 120);
        }
        if ($name === '') {
            throw new \DomainException('Pick a staff member, or type the name of the person.');
        }
        $starts = self::date($in['starts_on'] ?? '');
        if ($starts === null) {
            throw new \DomainException('Enter the first day they use the cab.');
        }
        $ends = null;
        if (trim((string) ($in['ends_on'] ?? '')) !== '') {
            $ends = self::date($in['ends_on']);
            if ($ends === null) {
                throw new \DomainException('The last day is not a real date.');
            }
            if ($ends < $starts) {
                throw new \DomainException('The last day is before the first day.');
            }
        }
        $rate      = self::money($in['rate'] ?? '', 'the daily rate');
        $staffRate = trim((string) ($in['staff_rate'] ?? '')) === '' ? $rate : self::money($in['staff_rate'], 'what the staff member pays');
        if ($rate <= 0 && $staffRate <= 0) {
            throw new \DomainException('Enter the daily rate.');
        }
        $cabId = (int) ($in['cab_id'] ?? 0);

        return $this->exclusive(function () use ($id, $in, $by, $userId, $name, $starts, $ends, $rate, $staffRate, $cabId) {
            $now = date('Y-m-d H:i:s');
            $cab = $this->cab($cabId);
            $old = $id !== null ? $this->user($id) : null;
            if ($id !== null && !$old) {
                throw new \DomainException('That cab user was not found.');
            }
            $terms   = $id !== null ? $this->terms([$id])[$id] : [];
            $current = $terms ? end($terms) : null;
            if (!$cab || (!$cab->active && (int) ($current->cab_id ?? 0) !== $cabId)) {
                throw new \DomainException('Pick which cab they use.');
            }
            if ($userId !== null) {
                $clash = DB::table('cab_users')->where('user_id', $userId)->when($id !== null, fn($q) => $q->where('id', '!=', $id))
                    ->when($ends !== null, fn($q) => $q->where('starts_on', '<=', $ends))
                    ->where(fn($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $starts))->first();
                if ($clash) {
                    throw new \DomainException("{$clash->name} is already on the cab list for those dates.");
                }
            }
            $row = ['user_id' => $userId, 'name' => $name, 'area' => self::text($in['area'] ?? '', 120), 'phone' => self::text($in['phone'] ?? '', 40),
                'starts_on' => $starts, 'ends_on' => $ends, 'updated_at' => $now];

            if ($id === null) {
                $id = (int) DB::table('cab_users')->insertGetId($row + ['created_by' => $by ?: null, 'created_at' => $now]);
                DB::table('cab_user_terms')->insert(['cab_user_id' => $id, 'from_date' => $starts, 'cab_id' => $cabId, 'rate' => $rate,
                    'staff_rate' => $staffRate, 'created_by' => $by ?: null, 'created_at' => $now]);
                $this->log($by, 'cab_user_added', 'cab_users', $id, ['name' => $name, 'cab_id' => $cabId, 'rate' => $rate, 'staff_rate' => $staffRate, 'from' => $starts]);
                return $id;
            }

            // Days already marked have to stay inside the first and last day
            $used = DB::table('cab_days')->where('cab_user_id', $id)->where('status', '!=', 'none')->selectRaw('MIN(day) AS a, MAX(day) AS z')->first();
            if ($used && $used->a !== null && $used->a < $starts) {
                throw new \DomainException('The cab is already marked for ' . self::nice($used->a) . ', so the first day can\'t be later than that.');
            }
            if ($used && $used->z !== null && $ends !== null && $used->z > $ends) {
                throw new \DomainException('The cab is already marked for ' . self::nice($used->z) . ', so the last day can\'t be before that.');
            }
            DB::table('cab_days')->where('cab_user_id', $id)
                ->where(fn($q) => $q->where('day', '<', $starts)->when($ends !== null, fn($w) => $w->orWhere('day', '>', $ends)))->delete();
            DB::table('cab_users')->where('id', $id)->update($row);

            $changed = !$current || (int) $current->cab_id !== $cabId
                || round((float) $current->rate, 2) !== $rate || round((float) $current->staff_rate, 2) !== $staffRate;
            $details = ['name' => $name, 'starts_on' => $starts, 'ends_on' => $ends];
            if ($changed) {
                $from = self::date($in['terms_from'] ?? '');
                if ($from === null) {
                    throw new \DomainException('Enter the date the new rate or cab starts from.');
                }
                $from = max($from, $starts);
                if ($ends !== null && $from > $ends) {
                    throw new \DomainException('The new rate starts after their last day.');
                }
                $billedTo = $this->billedUntil($id, $terms, $cabId, $from);
                if ($billedTo !== null) {
                    throw new \DomainException('Days up to ' . self::nice($billedTo) . ' are already billed. The new rate or cab can start from '
                        . self::nice((new \DateTimeImmutable($billedTo))->modify('+1 day')->format('Y-m-d')) . '.');
                }
                DB::table('cab_user_terms')->where('cab_user_id', $id)->where('from_date', '>=', $from)->delete();
                DB::table('cab_user_terms')->insert(['cab_user_id' => $id, 'from_date' => $from, 'cab_id' => $cabId, 'rate' => $rate,
                    'staff_rate' => $staffRate, 'created_by' => $by ?: null, 'created_at' => $now]);
                $details += ['cab_id' => $cabId, 'rate' => $rate, 'staff_rate' => $staffRate, 'from' => $from,
                    'was' => $current ? ['cab_id' => (int) $current->cab_id, 'rate' => (float) $current->rate, 'staff_rate' => (float) $current->staff_rate] : null];
            }
            $this->log($by, 'cab_user_updated', 'cab_users', $id, $details);
            return $id;
        });
    }

    /** Last billed day on or after $from that new terms would alter, or null when none. */
    private function billedUntil(int $id, array $terms, int $newCabId, string $from): ?string
    {
        $last  = null;
        $marks = DB::table('cab_days')->where('cab_user_id', $id)->where('day', '>=', $from)->where('status', '!=', 'none')->pluck('day')->all();
        foreach (DB::table('cab_invoices')->where('status', '!=', 'cancelled')->where('period_end', '>=', $from)->get() as $inv) {
            $hit = false;
            if ($inv->kind === 'staff') {
                $hit = (int) $inv->cab_user_id === $id;
            } else {
                foreach ($marks as $day) {
                    if ($day >= $inv->period_start && $day <= $inv->period_end
                        && ((int) $inv->cab_id === $newCabId || (int) $inv->cab_id === (int) (self::termOn($terms, $day)->cab_id ?? 0))) {
                        $hit = true;
                        break;
                    }
                }
            }
            if ($hit && ($last === null || $inv->period_end > $last)) {
                $last = $inv->period_end;
            }
        }
        return $last;
    }

    /** Only for someone added by mistake: refuses once any day or bill exists. */
    public function deleteUser(int $id, int $by): void
    {
        $this->exclusive(function () use ($id, $by) {
            $user = $this->user($id);
            if (!$user) {
                throw new \DomainException('That cab user was not found.');
            }
            if (DB::table('cab_days')->where('cab_user_id', $id)->where('status', '!=', 'none')->exists()
                || DB::table('cab_invoices')->where('cab_user_id', $id)->exists()) {
                throw new \DomainException("{$user->name} has cab days on record. Set their last day instead, so past bills stay correct.");
            }
            DB::table('cab_days')->where('cab_user_id', $id)->delete();
            DB::table('cab_user_terms')->where('cab_user_id', $id)->delete();
            DB::table('cab_users')->where('id', $id)->delete();
            $this->log($by, 'cab_user_deleted', 'cab_users', $id, ['name' => $user->name]);
        });
    }

    // =========================================================================
    // Days
    // =========================================================================

    /** Bills that lock days in the period. */
    private function locks(string $start, string $end): array
    {
        return DB::table('cab_invoices')->where('status', '!=', 'cancelled')
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start)
            ->get(['id', 'invoice_no', 'kind', 'cab_id', 'cab_user_id', 'period_start', 'period_end'])->all();
    }

    /** The bill covering this person on this day, or null. */
    private static function lockOn(array $locks, int $userId, ?object $term, string $day): ?object
    {
        foreach ($locks as $l) {
            if ($day < $l->period_start || $day > $l->period_end) {
                continue;
            }
            if ($l->kind === 'staff' ? (int) $l->cab_user_id === $userId : ($term && (int) $l->cab_id === (int) $term->cab_id)) {
                return $l;
            }
        }
        return null;
    }

    private static function rides(object $user, string $day): bool
    {
        return $user->starts_on <= $day && ($user->ends_on === null || $user->ends_on >= $day);
    }

    /**
     * The register for a period: one row per person, one cell per day.
     * cell = [status|null, note, open (can be marked), lock (bill number|null), lock_id]
     */
    public function register(string $start, string $end): array
    {
        $today = date('Y-m-d');
        $users = $this->usersBetween($start, $end);
        $terms = $this->terms(array_keys($users));
        $locks = $this->locks($start, $end);
        $cabs  = $this->cabs();
        $marks = [];
        if ($users) {
            foreach (DB::table('cab_days')->whereIn('cab_user_id', array_keys($users))->whereBetween('day', [$start, $end])->get() as $m) {
                $marks[(int) $m->cab_user_id][$m->day] = $m;
            }
        }
        $days = self::dates($start, $end);
        $rows = [];
        $came = array_fill_keys($days, 0);
        $sum  = ['days' => 0.0, 'owner' => 0.0, 'staff' => 0.0];
        foreach ($users as $id => $u) {
            $cells = [];
            foreach ($days as $d) {
                $term = self::termOn($terms[$id], $d);
                $lock = self::lockOn($locks, $id, $term, $d);
                $m    = $marks[$id][$d] ?? null;
                $cells[$d] = ['status' => $m->status ?? null, 'note' => $m->note ?? '',
                    'open' => self::rides($u, $d) && $d <= $today && !$lock, 'rides' => self::rides($u, $d),
                    'lock' => $lock->invoice_no ?? null, 'lock_id' => $lock ? (int) $lock->id : null];
                if ($m && $m->status !== 'none') {
                    $came[$d]++;
                }
            }
            $t = $this->tally($marks[$id] ?? [], $terms[$id]);
            $latest = self::termOn($terms[$id], min($end, $u->ends_on ?? $end));
            $rows[$id] = ['user' => $u, 'term' => $latest, 'cab' => $latest ? ($cabs[(int) $latest->cab_id] ?? null) : null,
                'cells' => $cells, 'days' => $t['days'], 'owner' => $t['owner'], 'staff' => $t['staff']];
            foreach ($sum as $k => $v) {
                $sum[$k] = $v + $t[$k];
            }
        }
        $differs = false;
        foreach ($rows as $r) {
            $differs = $differs || round($r['owner'], 2) !== round($r['staff'], 2);
        }
        return ['days' => $days, 'rows' => $rows, 'came' => $came, 'sum' => $sum, 'differs' => $differs, 'cabs' => $cabs];
    }

    /**
     * Days and money for one person's marks.
     * @param array $marks  day => row with ->status
     * @return array{days: float, owner: float, staff: float}
     */
    private function tally(array $marks, array $terms): array
    {
        $out = ['days' => 0.0];
        foreach (['owner' => 'rate', 'staff' => 'staff_rate'] as $kind => $field) {
            $out[$kind] = array_sum(array_column($this->lines($marks, $terms, $field), 'amount'));
        }
        foreach ($marks as $m) {
            $out['days'] += self::STATUSES[$m->status][1];
        }
        return $out;
    }

    /** One line per daily rate: full days, half days, total days, amount. */
    private function lines(array $marks, array $terms, string $field, ?int $onlyCab = null): array
    {
        ksort($marks);
        $lines = [];
        foreach ($marks as $day => $m) {
            $share = self::STATUSES[$m->status][1];
            $term  = self::termOn($terms, (string) $day);
            if ($share <= 0 || !$term || ($onlyCab !== null && (int) $term->cab_id !== $onlyCab)) {
                continue;
            }
            $rate = round((float) $term->{$field}, 2);
            $key  = number_format($rate, 2, '.', '');
            $lines[$key] ??= ['rate' => $rate, 'full' => 0, 'half' => 0, 'days' => 0.0, 'amount' => 0.0];
            $lines[$key][$share === 1.0 ? 'full' : 'half']++;
            $lines[$key]['days'] += $share;
        }
        foreach ($lines as &$l) {
            $l['amount'] = round($l['days'] * $l['rate'], 2);
        }
        unset($l);
        return array_values($lines);
    }

    private function checkDay(mixed $day): string
    {
        $day = self::date($day);
        if ($day === null) {
            throw new \DomainException('That is not a real date.');
        }
        if ($day > date('Y-m-d')) {
            throw new \DomainException("That day hasn't come yet.");
        }
        return $day;
    }

    /**
     * Mark one day for one person. $status '' clears the mark. $note null leaves the note as it is.
     */
    public function mark(int $userId, mixed $day, string $status, ?string $note, int $by): void
    {
        $day = $this->checkDay($day);
        if ($status !== '' && !isset(self::STATUSES[$status])) {
            throw new \DomainException('Choose what happened that day.');
        }
        $this->exclusive(function () use ($userId, $day, $status, $note, $by) {
            $user = $this->user($userId);
            if (!$user) {
                throw new \DomainException('That cab user was not found. Refresh the page.');
            }
            if (!self::rides($user, $day)) {
                throw new \DomainException("{$user->name} wasn't using the cab on " . self::nice($day) . '.');
            }
            $term = self::termOn($this->terms([$userId])[$userId], $day);
            $lock = self::lockOn($this->locks($day, $day), $userId, $term, $day);
            if ($lock) {
                throw new \DomainException(self::nice($day, 'j F') . " is already billed on {$lock->invoice_no}. Cancel that bill first if the day is wrong.");
            }
            $this->put($userId, $day, $status, $note, $by);
        });
    }

    private function put(int $userId, string $day, string $status, ?string $note, int $by): void
    {
        $at = ['cab_user_id' => $userId, 'day' => $day];
        if ($status === '') {
            DB::table('cab_days')->where($at)->delete();
            return;
        }
        $row = ['status' => $status, 'updated_by' => $by ?: null, 'updated_at' => date('Y-m-d H:i:s')];
        if ($note !== null) {
            $row['note'] = self::text($note, 200);
        }
        DB::table('cab_days')->updateOrInsert($at, $row);
    }

    /**
     * Mark everyone for one day. People already marked are only changed when $overwrite
     * is on; billed days are always left alone.
     * @return array{done: int, locked: int}
     */
    public function markAll(mixed $day, string $status, bool $overwrite, int $by): array
    {
        $day = $this->checkDay($day);
        if (!in_array($status, ['both', 'none'], true)) {
            throw new \DomainException('Choose what happened that day.');
        }
        return $this->exclusive(function () use ($day, $status, $overwrite, $by) {
            $users = $this->usersBetween($day, $day);
            if (!$users) {
                throw new \DomainException('Nobody was using the cab on that day.');
            }
            $terms = $this->terms(array_keys($users));
            $locks = $this->locks($day, $day);
            $have  = $overwrite ? [] : DB::table('cab_days')->where('day', $day)->pluck('cab_user_id')->flip()->all();
            $done  = $locked = 0;
            foreach ($users as $id => $u) {
                if (isset($have[$id])) {
                    continue;
                }
                if (self::lockOn($locks, $id, self::termOn($terms[$id], $day), $day)) {
                    $locked++;
                    continue;
                }
                $this->put($id, $day, $status, null, $by);
                $done++;
            }
            return ['done' => $done, 'locked' => $locked];
        });
    }

    // =========================================================================
    // Bills
    // =========================================================================

    /** The office's details on the bills. */
    public function company(): array
    {
        $default = [
            'name'    => 'Trio Tours & Travels Private Limited',
            'address' => 'Office No. 51, Plot No. D-185, Prosperity Square, Phase 8, Industrial Area, Mohali, Punjab 160062',
            'extra'   => 'CIN U63030PB2022PTC055278',
            'phone'   => '',
        ];
        $saved = json_decode((string) DB::table('system_config')->where('key', 'cab.company')->value('value'), true);
        return is_array($saved) ? array_intersect_key($saved, $default) + $default : $default;
    }

    public function saveCompany(array $in, int $by): void
    {
        $row = ['name' => self::text($in['name'] ?? '', 120), 'address' => self::text($in['address'] ?? '', 255),
            'extra' => self::text($in['extra'] ?? '', 120), 'phone' => self::text($in['phone'] ?? '', 60)];
        if ($row['name'] === '') {
            throw new \DomainException('Enter the company name.');
        }
        DB::table('system_config')->updateOrInsert(['key' => 'cab.company'], ['value' => json_encode($row, JSON_UNESCAPED_UNICODE), 'updated_by' => $by ?: null]);
        $this->log($by, 'cab_company_updated', 'system_config', 0, $row);
    }

    /** @return array{0: string, 1: string} */
    private function checkPeriod(mixed $start, mixed $end): array
    {
        $s = self::date($start);
        $e = self::date($end);
        if ($s === null || $e === null) {
            throw new \DomainException('Enter the first and last day to bill.');
        }
        if ($e < $s) {
            throw new \DomainException('The last day is before the first day.');
        }
        if (substr($s, 0, 7) !== substr($e, 0, 7)) {
            throw new \DomainException('Bill one month at a time: both days must be in the same month.');
        }
        if ($e > date('Y-m-d')) {
            throw new \DomainException("The last day can't be in the future.");
        }
        return [$s, $e];
    }

    private function checkExtras(mixed $in): array
    {
        $out = [];
        foreach (is_array($in) ? array_values($in) : [] as $x) {
            $label  = self::text(is_array($x) ? ($x['label'] ?? '') : '', 80);
            $amount = str_replace([',', '₹', ' ', '−'], ['', '', '', '-'], is_array($x) ? self::text($x['amount'] ?? '', 20) : '');
            if ($label === '' && $amount === '') {
                continue;
            }
            if ($label === '') {
                throw new \DomainException('Say what the extra amount is for, for example "Toll".');
            }
            if (!preg_match('/^-?\d{1,7}(\.\d{1,2})?$/', $amount) || (float) $amount == 0.0) {
                throw new \DomainException("Enter the amount for \"{$label}\". Use a minus sign for a deduction, for example -500.");
            }
            $out[] = ['label' => $label, 'amount' => round((float) $amount, 2)];
        }
        if (count($out) > self::MAX_EXTRAS) {
            throw new \DomainException('That is more than ' . self::MAX_EXTRAS . ' extra amounts. Combine some of them.');
        }
        return $out;
    }

    /** Refuse a second bill for days that are already on one of the same kind. */
    private function checkNotBilled(string $kind, int $forId, string $start, string $end): void
    {
        $hit = DB::table('cab_invoices')->where('kind', $kind)->where($kind === 'owner' ? 'cab_id' : 'cab_user_id', $forId)
            ->where('status', '!=', 'cancelled')->where('period_start', '<=', $end)->where('period_end', '>=', $start)
            ->orderByDesc('period_end')->first();
        if ($hit) {
            throw new \DomainException("{$hit->party_name} is already billed for " . self::periodLabel($hit->period_start, $hit->period_end)
                . " on {$hit->invoice_no}. Choose days after that, or cancel that bill first.");
        }
    }

    /**
     * Work out a bill without saving it. Returns everything that gets printed,
     * plus 'unmarked' (name => days not filled in, billed as "didn't come") and
     * 'riding' (day => how many people should have been marked). Those two aren't saved.
     */
    public function draft(string $kind, int $forId, mixed $start, mixed $end, mixed $extras = [], mixed $notes = ''): array
    {
        [$start, $end] = $this->checkPeriod($start, $end);
        $extras = $this->checkExtras($extras);
        if ($kind === 'owner') {
            $cab = $this->cab($forId);
            if (!$cab) {
                throw new \DomainException('Pick the cab to bill for.');
            }
            $users = $this->usersBetween($start, $end);
            $party = ['name' => $cab->owner_name, 'vehicle_no' => $cab->vehicle_no, 'driver_name' => $cab->driver_name, 'phone' => $cab->phone,
                'address' => $cab->address, 'pay_details' => $cab->pay_details];
        } elseif ($kind === 'staff') {
            $user = $this->user($forId);
            if (!$user) {
                throw new \DomainException('Pick the person to bill.');
            }
            if ($user->starts_on > $end || ($user->ends_on !== null && $user->ends_on < $start)) {
                throw new \DomainException("{$user->name} wasn't using the cab on those days.");
            }
            $users = [(int) $user->id => $user];
            $party = ['name' => $user->name, 'area' => $user->area, 'phone' => $user->phone];
        } else {
            throw new \DomainException('Choose which kind of bill to make.');
        }
        $this->checkNotBilled($kind, $forId, $start, $end);

        $terms = $this->terms(array_keys($users));
        $marks = [];
        if ($users) {
            foreach (DB::table('cab_days')->whereIn('cab_user_id', array_keys($users))->whereBetween('day', [$start, $end])->get() as $m) {
                $marks[(int) $m->cab_user_id][$m->day] = $m;
            }
        }
        $days  = self::dates($start, $end);
        $lines = $grid = $unmarked = $riding = [];
        $cabsSeen = [];
        foreach ($users as $id => $u) {
            $mine = [];
            $here = 0;   // days this person was in this cab at all
            foreach ($days as $d) {
                $term = self::termOn($terms[$id], $d);
                if (!self::rides($u, $d) || !$term || ($kind === 'owner' && (int) $term->cab_id !== $forId)) {
                    continue;
                }
                $here++;
                $riding[$d] = ($riding[$d] ?? 0) + 1;
                $cabsSeen[(int) $term->cab_id] = true;
                if (isset($marks[$id][$d])) {
                    $mine[$d] = $marks[$id][$d]->status;
                } else {
                    $unmarked[$u->name][] = $d;
                }
            }
            if ($here === 0) {
                continue;
            }
            $count = 0.0;
            foreach ($this->lines($marks[$id] ?? [], $terms[$id], $kind === 'owner' ? 'rate' : 'staff_rate', $kind === 'owner' ? $forId : null) as $l) {
                $lines[] = ['user_id' => $id, 'name' => $u->name, 'area' => $u->area] + $l;
                $count += $l['days'];
            }
            if ($count > 0 || $kind === 'staff') {
                $grid[] = ['user_id' => $id, 'name' => $u->name, 'marks' => $mine];
            }
        }
        if ($kind === 'staff') {
            $names = [];
            foreach ($this->cabs() as $c) {
                if (isset($cabsSeen[(int) $c->id])) {
                    $names[] = self::cabLabel($c);
                }
            }
            $party['cab'] = implode(', ', $names);
        }
        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        $total    = round($subtotal + array_sum(array_column($extras, 'amount')), 2);
        return ['kind' => $kind, 'for_id' => $forId, 'company' => $this->company(), 'party' => $party, 'start' => $start, 'end' => $end,
            'lines' => $lines, 'grid' => $grid, 'extras' => $extras, 'subtotal' => $subtotal, 'total' => $total,
            'days' => round(array_sum(array_column($lines, 'days')), 1), 'notes' => self::notes($notes), 'unmarked' => $unmarked, 'riding' => $riding];
    }

    /** Notes keep their line breaks. */
    private static function notes(mixed $value): string
    {
        $value = is_string($value) ? str_replace("\r", '', $value) : '';
        $value = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value) ?? '';
        return mb_substr(trim((string) preg_replace("/\n{3,}/", "\n\n", $value)), 0, 600);
    }

    private function checkWorthBilling(array $draft): void
    {
        if ($draft['days'] <= 0) {
            throw new \DomainException("The cab isn't marked as having come on any of those days, so there is nothing to bill.");
        }
        if ($draft['total'] < 0) {
            throw new \DomainException('The deductions are more than the bill. Make them smaller.');
        }
        if ($draft['total'] == 0.0) {
            throw new \DomainException($draft['subtotal'] == 0.0 ? "{$draft['party']['name']} pays nothing per day, so there is nothing to bill."
                : 'The bill comes to zero, so there is nothing to save.');
        }
    }

    public function createInvoice(string $kind, int $forId, mixed $start, mixed $end, mixed $extras, mixed $notes, int $by): int
    {
        return $this->exclusive(function () use ($kind, $forId, $start, $end, $extras, $notes, $by) {
            $draft = $this->draft($kind, $forId, $start, $end, $extras, $notes);
            $this->checkWorthBilling($draft);
            return $this->store($draft, $by);
        });
    }

    /**
     * One invoice each for everyone who owes something in the period.
     * @return array{ready: list<array>, skipped: list<array{name: string, why: string}>}
     */
    public function staffDrafts(mixed $start, mixed $end, mixed $notes = ''): array
    {
        [$start, $end] = $this->checkPeriod($start, $end);
        $ready = $skipped = [];
        foreach ($this->usersBetween($start, $end) as $id => $u) {
            try {
                $draft = $this->draft('staff', $id, $start, $end, [], $notes);
                $this->checkWorthBilling($draft);
                $ready[] = $draft;
            } catch (\DomainException $e) {
                $skipped[] = ['name' => $u->name, 'why' => $e->getMessage()];
            }
        }
        return ['ready' => $ready, 'skipped' => $skipped];
    }

    /** @return int how many were made */
    public function createStaffInvoices(mixed $start, mixed $end, mixed $notes, int $by): int
    {
        return $this->exclusive(function () use ($start, $end, $notes, $by) {
            $all = $this->staffDrafts($start, $end, $notes);
            if (!$all['ready']) {
                throw new \DomainException('Nobody has anything to pay for those days.');
            }
            foreach ($all['ready'] as $draft) {
                $this->store($draft, $by);
            }
            return count($all['ready']);
        });
    }

    /** Only ever called inside exclusive(), so the next number is ours. */
    private function store(array $draft, int $by): int
    {
        $prefix = 'CAB-' . date('Y') . '-';
        $last   = DB::table('cab_invoices')->where('invoice_no', 'LIKE', $prefix . '%')
            ->selectRaw('MAX(CAST(SUBSTRING(invoice_no, ?) AS UNSIGNED)) AS n', [strlen($prefix) + 1])->value('n');
        $no  = $prefix . str_pad((string) ((int) $last + 1), 4, '0', STR_PAD_LEFT);
        $now = date('Y-m-d H:i:s');
        unset($draft['unmarked'], $draft['riding']);
        $id = (int) DB::table('cab_invoices')->insertGetId([
            'invoice_no' => $no, 'kind' => $draft['kind'],
            'cab_id' => $draft['kind'] === 'owner' ? $draft['for_id'] : null, 'cab_user_id' => $draft['kind'] === 'staff' ? $draft['for_id'] : null,
            'party_name' => $draft['party']['name'], 'period_start' => $draft['start'], 'period_end' => $draft['end'],
            'days' => $draft['days'], 'total' => $draft['total'], 'data' => json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => 'unpaid', 'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->log($by, 'cab_invoice_created', 'cab_invoices', $id, ['no' => $no, 'for' => $draft['party']['name'], 'from' => $draft['start'], 'to' => $draft['end'], 'total' => $draft['total']]);
        return $id;
    }

    public function invoice(int $id): ?object
    {
        $inv = DB::table('cab_invoices as i')->leftJoin('users as u', 'u.id', '=', 'i.created_by')->where('i.id', $id)
            ->first(['i.*', 'u.name as creator']);
        if ($inv) {
            $inv->data = json_decode($inv->data, true) ?: [];
        }
        return $inv;
    }

    /** @param array{kind?: string, status?: string, month?: string} $f */
    public function invoices(array $f = []): array
    {
        $q = DB::table('cab_invoices');
        if (in_array($f['kind'] ?? '', ['owner', 'staff'], true)) {
            $q->where('kind', $f['kind']);
        }
        if (in_array($f['status'] ?? '', ['unpaid', 'paid', 'cancelled'], true)) {
            $q->where('status', $f['status']);
        }
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) ($f['month'] ?? ''))) {
            $q->whereBetween('period_start', [$f['month'] . '-01', $f['month'] . '-31']);
        }
        return $q->orderByDesc('id')->limit(500)->get(['id', 'invoice_no', 'kind', 'party_name', 'period_start', 'period_end', 'days', 'total', 'status', 'paid_on'])->all();
    }

    /** Still to pay: to cab owners, and from staff. */
    public function unpaid(): array
    {
        $rows = DB::table('cab_invoices')->where('status', 'unpaid')->selectRaw('kind, COUNT(*) AS n, SUM(total) AS total')->groupBy('kind')->get()->keyBy('kind');
        $get  = fn(string $k): array => ['n' => (int) ($rows[$k]->n ?? 0), 'total' => (float) ($rows[$k]->total ?? 0)];
        return ['owner' => $get('owner'), 'staff' => $get('staff')];
    }

    /** Move a bill from one status to another, only if it is still where the page thought it was. */
    private function move(int $id, string $from, array $to, int $by, string $action): void
    {
        $this->exclusive(function () use ($id, $from, $to, $by, $action) {
            $n = DB::table('cab_invoices')->where('id', $id)->where('status', $from)->update($to + ['updated_at' => date('Y-m-d H:i:s')]);
            if ($n !== 1) {
                throw new \DomainException('This bill has changed since you opened it. Refresh the page and look again.');
            }
            $this->log($by, $action, 'cab_invoices', $id, $to);
        });
    }

    public function markPaid(int $id, mixed $on, string $how, string $ref, int $by): void
    {
        $on = self::date($on);
        if ($on === null || $on > date('Y-m-d')) {
            throw new \DomainException('Enter the day it was paid. It can\'t be in the future.');
        }
        if (!in_array($how, self::PAID_HOW, true)) {
            throw new \DomainException('Choose how it was paid.');
        }
        $this->move($id, 'unpaid', ['status' => 'paid', 'paid_on' => $on, 'paid_how' => $how, 'paid_ref' => self::text($ref, 120)], $by, 'cab_invoice_paid');
    }

    public function markUnpaid(int $id, int $by): void
    {
        $this->move($id, 'paid', ['status' => 'unpaid', 'paid_on' => null, 'paid_how' => '', 'paid_ref' => ''], $by, 'cab_invoice_unpaid');
    }

    /** Cancelling unlocks the days, so they can be corrected and billed again. */
    public function cancel(int $id, string $reason, int $by): void
    {
        $reason = self::text($reason, 255);
        if ($reason === '') {
            throw new \DomainException('Say why the bill is being cancelled.');
        }
        $this->move($id, 'unpaid', ['status' => 'cancelled', 'cancel_reason' => $reason], $by, 'cab_invoice_cancelled');
    }
}
