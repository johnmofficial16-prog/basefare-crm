<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Office Cab: the cabs, the people who use them, and the bills.
 * The days themselves (plan, driver's answers, what counts) are in CabRecord.
 *
 * How the money works (John, 15 Dec 2026, second brief):
 *  - The cab is paid PER DAY for the whole cab, not per person.
 *  - Pick-up and drop both done = a full day. Only one of them = an admin or manager decides, half or full.
 *  - Staff are not charged.
 *  - The rate applies FROM a date (cab_plans), so a new rate never changes days before it.
 *  - A day covered by a bill is locked until that bill is cancelled, and no day is billed twice.
 *
 * Bills made under the first version (per person, and staff invoices) can still be opened,
 * paid and cancelled; everything printed on them was saved with the bill.
 *
 * Anything the person at the screen can fix is thrown as \DomainException with a
 * message that is safe to show them.
 */
class CabService
{
    /** Who can open Office Cab. The routes, the pages, the sidebar and the alerts all use this list. */
    public const ROLES = [User::ROLE_ADMIN, User::ROLE_MANAGER];

    /**
     * Office Cab is switched off: no longer needed (Param, through John, 24 Dec 2026). Nothing was deleted.
     * true brings all of it back: the menu, the pages, the alerts, the apps at /ride and /driver, and Aisha's help.
     */
    public const ON = false;

    public const PAID_HOW = ['G-Pay', 'NEFT', 'UPI', 'Bank transfer', 'Cash', 'Cheque'];

    private const MAX_RATE   = 100000;
    private const MAX_EXTRAS = 10;

    private ?CabRecord $record = null;

    public function record(): CabRecord
    {
        return $this->record ??= new CabRecord($this);
    }

    // =========================================================================
    // Small helpers
    // =========================================================================

    /** False until the migrations have run, so the page can say so instead of failing. */
    public static function ready(): bool
    {
        if (!self::ON) return false;
        static $ready = null;
        try {
            return $ready ??= DB::schema()->hasTable('cab_invoices') && DB::schema()->hasTable('cab_alerts') && DB::schema()->hasColumn('cab_users', 'cab_id');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** A real calendar date as Y-m-d, or null. */
    public static function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if (!preg_match('/^20\d\d-\d\d-\d\d$/D', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d && $d->format('Y-m-d') === $value ? $value : null;
    }

    /** [first day, last day] of a Y-m month. Anything unusable becomes this month. */
    public static function month(mixed $value, ?string $latest = null): array
    {
        $latest ??= date('Y-m');
        $value = is_string($value) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $value) ? $value : date('Y-m');
        $first = new \DateTimeImmutable(min($value, $latest) . '-01');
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

    public static function addDays(string $day, int $n): string
    {
        return (new \DateTimeImmutable($day))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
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

    /** "Mon 14, Tue 15 and 3 more" */
    public static function dayList(array $days, int $max = 5): string
    {
        $names = array_map(fn($d) => self::nice($d, 'D j'), array_slice($days, 0, $max));
        $more  = count($days) - count($names);
        return implode(', ', $names) . ($more > 0 ? " and {$more} more" : '');
    }

    public static function text(mixed $value, int $max): string
    {
        $value = is_string($value) || is_numeric($value) ? (string) $value : '';
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $max);
    }

    public static function money(mixed $value, string $what): float
    {
        $value = is_string($value) || is_numeric($value) ? str_replace([',', '₹', ' '], '', (string) $value) : '';
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value) || (float) $value > self::MAX_RATE) {
            throw new \DomainException("Enter {$what} as an amount in rupees, for example 1500.");
        }
        return round((float) $value, 2);
    }

    /**
     * Run a change on its own: one at a time across the whole section, all or nothing.
     * Keeps a day from being changed while the bill that includes it is being saved,
     * and two clicks from making two bills.
     */
    public function exclusive(callable $work, int $wait = 10): mixed
    {
        $got = DB::selectOne("SELECT GET_LOCK(CONCAT(LEFT(DATABASE(), 40), '.office_cab'), ?) AS ok", [$wait]);
        if ((int) ($got->ok ?? 0) !== 1) {
            throw new \DomainException('Someone else is saving cab records right now. Please try again.');
        }
        try {
            return DB::connection()->transaction($work);
        } finally {
            DB::selectOne("SELECT RELEASE_LOCK(CONCAT(LEFT(DATABASE(), 40), '.office_cab')) AS ok");
        }
    }

    public function log(int $by, string $action, string $type, int $id, array $details): void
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

    private static function cabRow(array $in): array
    {
        $row = [
            'owner_name'  => self::text($in['owner_name'] ?? '', 120),
            'vehicle_no'  => mb_strtoupper(self::text($in['vehicle_no'] ?? '', 40)),
            'phone'       => self::text($in['phone'] ?? '', 40),
            'address'     => self::text($in['address'] ?? '', 255),
            'pay_details' => self::text($in['pay_details'] ?? '', 255),
        ];
        if ($row['owner_name'] === '') {
            throw new \DomainException("Enter the cab owner's name: the cab company or the driver.");
        }
        return $row;
    }

    /** A new cab starts with its rate and times, and usually its first driver, so nothing is half set up. */
    public function addCab(array $in, int $by): int
    {
        $row    = self::cabRow($in);
        $plan   = CabRecord::planRow($in);
        $driver = self::text($in['driver'] ?? '', 80);
        return $this->exclusive(function () use ($row, $plan, $driver, $in, $by) {
            $now = date('Y-m-d H:i:s');
            $id  = (int) DB::table('cabs')->insertGetId($row + ['driver_name' => '', 'active' => 1, 'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('cab_plans')->insert($plan + ['cab_id' => $id, 'created_by' => $by ?: null, 'created_at' => $now]);
            $this->log($by, 'cab_added', 'cabs', $id, $row + $plan);
            if ($driver !== '') {
                $this->record()->putDriver($id, null, ['name' => $driver, 'phone' => $in['driver_phone'] ?? '', 'lang' => $in['lang'] ?? 'pa'], $by);
            }
            return $id;
        });
    }

    public function saveCab(int $id, array $in, int $by): void
    {
        $row = self::cabRow($in);
        $this->exclusive(function () use ($id, $row, $by) {
            $was = $this->cab($id);
            if (!$was) {
                throw new \DomainException('That cab was not found.');
            }
            // While a cab is out of use, updated_at says since when (see restoreCab)
            DB::table('cabs')->where('id', $id)->update($row + ($was->active ? ['updated_at' => date('Y-m-d H:i:s')] : []));
            $this->log($by, 'cab_updated', 'cabs', $id, $row);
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
            $used = DB::table('cab_runs')->where('cab_id', $id)->exists() || DB::table('cab_invoices')->where('cab_id', $id)->exists()
                || DB::table('cab_user_terms')->where('cab_id', $id)->exists() || DB::table('cab_users')->where('cab_id', $id)->exists();
            if (!$used) {
                foreach (array_merge(['cab_plans', 'cab_calendar', 'cab_drivers', 'cab_alerts'], CabVendors::ready() ? ['cab_vendor_spans'] : []) as $t) {
                    DB::table($t)->where('cab_id', $id)->delete();
                }
                DB::table('cabs')->where('id', $id)->delete();
                $this->log($by, 'cab_deleted', 'cabs', $id, ['owner' => $cab->owner_name]);
                return 'deleted';
            }
            DB::table('cabs')->where('id', $id)->update(['active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->log($by, 'cab_retired', 'cabs', $id, ['owner' => $cab->owner_name]);
            return 'retired';
        });
    }

    /** @return int how many empty days while it was away became days off */
    public function restoreCab(int $id, int $by): int
    {
        return $this->exclusive(function () use ($id, $by) {
            $cab = $this->cab($id);
            if (!$cab || $cab->active) {
                return 0;
            }
            // Removed by mistake and back within a day or so: the cab may well have run, so nothing is written off
            $off = strtotime($cab->updated_at) > time() - 129600 ? 0 : $this->record()->restAway($cab, $cab->updated_at, $by);
            DB::table('cabs')->where('id', $id)->update(['active' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->log($by, 'cab_restored', 'cabs', $id, ['days_off' => $off]);
            return $off;
        });
    }

    // =========================================================================
    // Cab users: who rides, and in which cab. No money here.
    // =========================================================================

    public function user(int $id): ?object
    {
        return DB::table('cab_users')->where('id', $id)->first();
    }

    public function allUsers(): array
    {
        return DB::table('cab_users')->orderBy('name')->orderBy('id')->get()->keyBy('id')->all();
    }

    /** False until the migration for it has run. */
    public static function hasSecondPhone(): bool
    {
        static $has = null;
        return $has ??= DB::schema()->hasColumn('cab_users', 'phone2');
    }

    /** CRM staff who could be picked as a cab user. */
    public function staff(): array
    {
        return DB::table('users')->where('status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'role'])->keyBy('id')->all();
    }

    public function saveUser(?int $id, array $in, int $by): int
    {
        $userId = (int) ($in['user_id'] ?? 0) ?: null;
        $row = ['user_id' => $userId, 'name' => self::text($in['name'] ?? '', 120), 'area' => self::text($in['area'] ?? '', 120),
            'phone' => self::text($in['phone'] ?? '', 40), 'cab_id' => (int) ($in['cab_id'] ?? 0) ?: null];
        if (isset($in['phone2']) && self::hasSecondPhone()) {
            $row['phone2'] = self::text($in['phone2'], 40);
            if ($row['phone2'] !== '' && CabLogin::phoneKey($row['phone2']) === null) {
                throw new \DomainException('Enter the second number as a 10-digit mobile number, or leave it empty.');
            }
        }
        $ends = trim((string) ($in['ends_on'] ?? ''));
        $starts = trim((string) ($in['starts_on'] ?? ''));
        $first  = $starts === '' ? date('Y-m-d') : self::date($starts);
        $row['ends_on'] = $ends === '' ? null : self::date($ends);
        if ($row['name'] === '') {
            throw new \DomainException("Enter the person's name.");
        }
        if ($ends !== '' && $row['ends_on'] === null) {
            throw new \DomainException("Enter the last day as a real date, or leave it empty.");
        }
        if ($id === null && ($first === null || $first > self::addDays(date('Y-m-d'), 92))) {
            throw new \DomainException('Enter the first day as a real date in the next three months.');
        }
        $vendors = CabVendors::ready() ? new CabVendors($this) : null;
        [$id, $asked] = $this->exclusive(function () use ($id, $row, $userId, $first, $vendors, $by) {
            $was = $id !== null ? $this->user($id) : null;
            if ($id !== null && !$was) {
                throw new \DomainException('That person was not found.');
            }
            if ($row['cab_id'] === null || !$this->cab($row['cab_id'])) {
                throw new \DomainException('Choose the cab they use.');
            }
            if ($row['ends_on'] !== null && $row['ends_on'] < ($was->starts_on ?? $first)) {
                throw new \DomainException('The last day is before they started using the cab.');
            }
            if ($userId !== null) {
                if ((int) ($was->user_id ?? 0) !== $userId && !isset($this->staff()[$userId])) {
                    throw new \DomainException('That staff member is not active in the CRM.');
                }
                $twin = DB::table('cab_users')->where('user_id', $userId)->when($id, fn($q) => $q->where('id', '!=', $id))
                    ->where(fn($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', date('Y-m-d')))->value('name');
                if ($twin !== null && ($row['ends_on'] === null || $row['ends_on'] >= date('Y-m-d'))) {
                    throw new \DomainException("{$twin} is already on the cab list.");
                }
            }
            $now = date('Y-m-d H:i:s');
            $asked = $vendors && $this->vendorMustAnswer($was, $row['cab_id'], $vendors);
            if ($asked) {
                $row += ['vendor_state' => 'ask', 'vendor_note' => ''];
            } elseif ($vendors && $was && (int) $was->cab_id !== $row['cab_id']) {
                $row += ['vendor_state' => 'ok', 'vendor_note' => ''];   // an answer about another cab says nothing about this one
            }
            if ($vendors && $was && CabLogin::phoneKey($was->phone) !== CabLogin::phoneKey($row['phone'])) {
                CabLogin::end('staff', $id);   // they sign in with their number, so another number needs a new link
            }
            if ($id === null) {
                $id = (int) DB::table('cab_users')->insertGetId($row + ['starts_on' => $first, 'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now]);
                $this->log($by, 'cab_user_added', 'cab_users', $id, $row);
            } else {
                DB::table('cab_users')->where('id', $id)->update($row + ['updated_at' => $now]);
                $this->log($by, 'cab_user_updated', 'cab_users', $id, $row);
            }
            return [$id, $asked];
        });
        if ($asked) {
            $vendors->askAbout($this->user($id));
        }
        return $id;
    }

    /** New on a vendor's cab, or moved to another vendor's: they say whether there is a seat. */
    private function vendorMustAnswer(?object $was, int $cabId, CabVendors $vendors): bool
    {
        if ($was && (int) $was->cab_id === $cabId) {
            return false;
        }
        $cab  = $this->cab($cabId);
        $from = $was && $was->cab_id ? $this->cab((int) $was->cab_id) : null;
        if ($was) {
            DB::table('cab_charge_asks')->where('cab_user_id', $was->id)->where('state', 'pending')->update(['state' => 'dropped', 'decided_at' => date('Y-m-d H:i:s')]);
        }
        return $vendors->startState($cab) === 'ask' && !($from && (int) ($from->vendor_id ?? 0) === (int) $cab->vendor_id && $was->vendor_state === 'ok');
    }

    public function deleteUser(int $id, int $by): void
    {
        $this->exclusive(function () use ($id, $by) {
            $user = $this->user($id);
            if ($user) {
                if (CabVendors::ready()) {
                    CabLogin::end('staff', $id);
                    DB::table('cab_cancels')->where('cab_user_id', $id)->delete();
                    DB::table('cab_charge_asks')->where('cab_user_id', $id)->where('state', 'pending')->update(['state' => 'dropped', 'decided_by' => $by ?: null, 'decided_at' => date('Y-m-d H:i:s')]);
                }
                DB::table('cab_users')->where('id', $id)->delete();
                $this->log($by, 'cab_user_removed', 'cab_users', $id, ['name' => $user->name]);
            }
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

    /** Bills (not cancelled) that cover any of these days for this cab. */
    public function locks(int $cabId, string $start, string $end): array
    {
        return DB::table('cab_invoices')->where('kind', 'owner')->where('cab_id', $cabId)->where('status', '!=', 'cancelled')
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start)
            ->orderByDesc('period_end')->get(['id', 'invoice_no', 'party_name', 'period_start', 'period_end', 'data'])->all();
    }

    /**
     * Work out a cab bill without saving it. Returns everything that gets printed.
     * Refuses while any day in it still needs the driver or an admin.
     */
    public function draft(int $cabId, mixed $start, mixed $end, mixed $extras = [], mixed $notes = ''): array
    {
        [$start, $end] = $this->checkPeriod($start, $end);
        $extras = $this->checkExtras($extras);
        $cab = $this->cab($cabId);
        if (!$cab) {
            throw new \DomainException('Pick the cab to bill for.');
        }
        if ($hit = $this->locks($cabId, $start, $end)[0] ?? null) {
            throw new \DomainException('This cab is already billed for ' . self::periodLabel($hit->period_start, $hit->period_end)
                . " on {$hit->invoice_no}. Choose days after that, or cancel that bill first.");
        }
        if ($turn = CabVendors::changedHands($cabId, $start, $end)) {
            throw new \DomainException('This cab went to another vendor on ' . self::nice($turn) . '. Make one bill up to ' . self::nice(self::addDays($turn, -1), 'j F') . ' and another from ' . self::nice($turn, 'j F') . '.');
        }
        $days = $this->record()->days($cab, $start, $end);
        if ($days[$start]['state'] === 'before') {
            $first = $this->record()->plans($cabId)[0]->from_date ?? null;
            throw new \DomainException($first === null ? 'Set the rate and times for this cab first.' : "This cab's first rate starts on " . self::nice($first) . '. Start the bill from that day.');
        }
        $by = ['missing' => [], 'check' => [], 'open' => [], 'next' => []];
        foreach ($days as $d => $x) {
            // A day is over once its drop time has passed, also when the driver answered a little early
            $status = $x['share'] > 0 && $x['dropAt'] > time() && ($x['run']->pay ?? null) === null ? 'open' : $x['status'];
            if (isset($by[$status])) {
                $by[$status][] = $d;
            }
        }
        if ($by['missing']) {
            throw new \DomainException('These days are not filled in yet: ' . self::dayList($by['missing']) . '. Fill them on the Cab record, then make the bill.');
        }
        if ($by['check']) {
            throw new \DomainException('These days are waiting for you to check: ' . self::dayList($by['check']) . '. Check them on the Cab record, then make the bill.');
        }
        if ($open = array_merge($by['open'], $by['next'])) {
            sort($open);
            throw new \DomainException(self::nice($open[0], 'l j F') . " isn't finished yet. " . ($open[0] > $start ? 'Bill up to ' . self::nice(self::addDays($open[0], -1), 'j F') . ', or wait.' : 'Wait until the cab has done the drop.'));
        }
        $lines = $grid = [];
        foreach ($days as $d => $x) {
            $grid[$d] = $x['status'];
            if ($x['share'] > 0) {
                $key = number_format($x['rate'], 2, '.', '');
                $lines[$key] ??= ['rate' => $x['rate'], 'full' => 0, 'half' => 0, 'days' => 0.0, 'amount' => 0.0];
                $lines[$key][$x['share'] === 1.0 ? 'full' : 'half']++;
                $lines[$key]['days'] += $x['share'];
            }
        }
        foreach ($lines as &$l) {
            $l['amount'] = round($l['days'] * $l['rate'], 2);
        }
        unset($l);
        $lines    = array_values($lines);
        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        $drivers  = array_column(array_filter($this->record()->drivers($cabId), fn($v) => $v->active), 'name');
        return ['v' => 2, 'kind' => 'owner', 'for_id' => $cabId, 'company' => $this->company(),
            'party' => ['name' => $cab->owner_name, 'vehicle_no' => $cab->vehicle_no, 'driver_name' => implode(', ', $drivers), 'phone' => $cab->phone,
                'address' => $cab->address, 'pay_details' => $cab->pay_details],
            'start' => $start, 'end' => $end, 'lines' => $lines, 'grid' => $grid, 'extras' => $extras, 'subtotal' => $subtotal,
            'total' => round($subtotal + array_sum(array_column($extras, 'amount')), 2),
            'days' => round(array_sum(array_column($lines, 'days')), 1), 'notes' => self::notes($notes)];
    }

    /** Notes keep their line breaks. */
    private static function notes(mixed $value): string
    {
        $value = is_string($value) ? str_replace("\r", '', $value) : '';
        $value = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value) ?? '';
        return mb_substr(trim((string) preg_replace("/\n{3,}/", "\n\n", $value)), 0, 600);
    }

    /** @param mixed $seen the total on the admin's screen; a bill that has changed since then is not saved behind their back */
    public function createInvoice(int $cabId, mixed $start, mixed $end, mixed $extras, mixed $notes, int $by, mixed $seen = null): int
    {
        return $this->exclusive(function () use ($cabId, $start, $end, $extras, $notes, $by, $seen) {
            $draft = $this->draft($cabId, $start, $end, $extras, $notes);
            if (is_numeric($seen) && abs((float) $seen - $draft['total']) > 0.004) {
                throw new \DomainException('The cab record changed while you were looking, so the total is now ' . self::inr($draft['total']) . '. Check the bill again, then save.');
            }
            if ($draft['days'] <= 0) {
                throw new \DomainException("The cab didn't run on any of those days, so there is nothing to bill.");
            }
            if ($draft['total'] < 0) {
                throw new \DomainException('The deductions are more than the bill. Make them smaller.');
            }
            if ($draft['total'] == 0.0) {
                throw new \DomainException('The bill comes to zero, so there is nothing to save.');
            }
            return $this->store($draft, $by);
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
        $id = (int) DB::table('cab_invoices')->insertGetId([
            'invoice_no' => $no, 'kind' => 'owner', 'cab_id' => $draft['for_id'], 'cab_user_id' => null,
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

    /** @param array{cab?: int, status?: string, month?: string} $f */
    public function invoices(array $f = []): array
    {
        $q = DB::table('cab_invoices');
        if (!empty($f['cab'])) {
            $q->where('cab_id', (int) $f['cab']);
        }
        if (in_array($f['status'] ?? '', ['unpaid', 'paid', 'cancelled'], true)) {
            $q->where('status', $f['status']);
        }
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) ($f['month'] ?? ''))) {
            $q->whereBetween('period_start', [$f['month'] . '-01', $f['month'] . '-31']);
        }
        return $q->orderByDesc('id')->limit(500)->get(['id', 'invoice_no', 'kind', 'party_name', 'period_start', 'period_end', 'days', 'total', 'status', 'paid_on'])->all();
    }

    /** Still to pay to cab owners. */
    public function unpaid(): array
    {
        $r = DB::table('cab_invoices')->where('status', 'unpaid')->where('kind', 'owner')->selectRaw('COUNT(*) AS n, SUM(total) AS total')->first();
        return ['n' => (int) ($r->n ?? 0), 'total' => (float) ($r->total ?? 0)];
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
        (new CabVendors($this))->tellPaid($this->invoice($id));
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
