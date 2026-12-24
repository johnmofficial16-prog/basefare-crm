<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Office Cab, day by day: the plan (rate, times, days off), the driver's answers from
 * the phone app, and what each day counts for.
 *
 * One "cab day" is the pick-up plus the drop that follows it. For a night shift the drop
 * is the next morning, so it still belongs to the day of the pick-up.
 *
 * Each day has a window:
 *   pickOpen  2 h before the pick-up time. The app starts asking.
 *   dropOpen  2 h before the drop time.
 *   closeAt   6 h after the drop, or when the next day opens if that is sooner.
 *             After this the day is "missed": the driver still has to fill it, and it
 *             only counts once an admin has checked it.
 *
 * What a day counts for (status):
 *   full     both ways, filled on time           → counts straight away
 *   check    one way only, late, early, on a day off, or no cab user clocked in → an admin decides
 *            Also anything that ARRIVES after the day closed, whatever time the phone gives for the
 *            tap: a phone's clock can be changed, so it is shown to the admin but never trusted for pay.
 *   missing  the window closed with an answer missing
 *   none     the driver said the cab didn't go
 *   open / next   still running / not started yet
 *   off / holiday / before   nothing expected
 * An admin's decision (cab_runs.pay) always wins over the driver's answers.
 */
class CabRecord
{
    private const OPEN_BEFORE = 7200;
    private const CLOSE_AFTER = 21600;
    private const REMIND_AFTER = 2700;
    private const MAX_PER_HOUR = 60;     // answers one driver can change in an hour
    public const NO_CAB = 'nocab';   // kind in cab_alerts, and a reason to check a day
    private const FORCED       = 'runs'; // cab_calendar.name of a day an admin said runs although it would be off

    public const SHARE = ['full' => 1.0, 'half' => 0.5, 'none' => 0.0];
    public const LANGS = ['pa' => 'Punjabi', 'hi' => 'Hindi', 'en' => 'English'];
    public const WHY   = ['ill' => 'driver ill', 'car' => 'car broke down', 'office' => 'office said no', 'other' => 'other reason'];
    public const WEEK  = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    private const CENTRE = 'MOH';   // the office the cab serves, as named in the HR holiday list

    public function __construct(private CabService $svc)
    {
    }

    // =========================================================================
    // The plan: rate and times
    // =========================================================================

    /** Oldest first. */
    public function plans(int $cabId): array
    {
        return DB::table('cab_plans')->where('cab_id', $cabId)->orderBy('from_date')->get()->all();
    }

    private static function planOn(array $plans, string $day): ?object
    {
        $hit = null;
        foreach ($plans as $p) {
            if ($p->from_date <= $day) {
                $hit = $p;
            }
        }
        return $hit;
    }

    private static function clock(mixed $value, string $what): string
    {
        $value = is_string($value) ? substr(trim($value), 0, 5) : '';
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw new \DomainException("Enter the {$what}.");
        }
        return $value . ':00';
    }

    /** @return array{pick_time: string, drop_time: string, drop_next_day: int} */
    private static function times(array $in): array
    {
        $pick = self::clock($in['pick_time'] ?? '', 'pick-up time');
        $drop = self::clock($in['drop_time'] ?? '', 'drop time');
        $next = (string) ($in['drop_next_day'] ?? '0') === '1' ? 1 : 0;
        $gap  = (strtotime("2000-01-01 {$drop}") - strtotime("2000-01-01 {$pick}")) / 60 + $next * 1440;
        if ($gap < 30) {
            throw new \DomainException($next ? 'The drop has to be after the pick-up.' : 'The drop is before the pick-up. If the drop is the next morning, choose "Next day".');
        }
        if ($gap > 21 * 60) {
            throw new \DomainException('The drop is more than 21 hours after the pick-up. Check the times, and whether the drop is the same day.');
        }
        return ['pick_time' => $pick, 'drop_time' => $drop, 'drop_next_day' => $next];
    }

    /** A checked cab_plans row from form input. */
    public static function planRow(array $in): array
    {
        $from = CabService::date($in['from_date'] ?? '') ?? (trim((string) ($in['from_date'] ?? '')) === '' ? date('Y-m-d') : null);
        if ($from === null) {
            throw new \DomainException('Enter the date this starts from.');
        }
        if ($from > CabService::addDays(date('Y-m-d'), 366) || $from < CabService::addDays(date('Y-m-d'), -366)) {
            throw new \DomainException('The start date is more than a year away. Check it.');
        }
        $rate = CabService::money($in['rate'] ?? '', 'the rate for a day');
        if ($rate <= 0) {
            throw new \DomainException('Enter the rate for a day.');
        }
        $off = array_values(array_unique(array_filter(array_map('strval', (array) ($in['off_days'] ?? [])), fn($d) => preg_match('/^[0-6]$/', $d))));
        sort($off);
        if (count($off) === 7) {
            throw new \DomainException('The cab has to run on at least one day of the week.');
        }
        return ['from_date' => $from, 'rate' => $rate] + self::times($in) + ['off_days' => implode(',', $off)];
    }

    public function savePlan(int $cabId, array $in, int $by): string
    {
        $row = self::planRow($in);
        return $this->svc->exclusive(function () use ($cabId, $row, $by) {
            if (!$this->svc->cab($cabId)) {
                throw new \DomainException('That cab was not found.');
            }
            $this->refuseBilled($cabId, $row['from_date'], $this->until($cabId, $row['from_date']));
            DB::table('cab_plans')->updateOrInsert(['cab_id' => $cabId, 'from_date' => $row['from_date']],
                $row + ['created_by' => $by ?: null, 'created_at' => date('Y-m-d H:i:s')]);
            $this->svc->log($by, 'cab_plan_saved', 'cabs', $cabId, $row);
            return $row['from_date'];
        });
    }

    /**
     * A new rate from a day on, with the times of $plan. Later plans that only repeated the old rate get it too;
     * one with its own rate was planned on purpose and stays.
     * Only call inside exclusive().
     * @return string the day it starts: never before the cab's first rate
     */
    public function putRate(int $cabId, ?object $plan, string $from, float $rate, int $by): string
    {
        if (!$plan) {
            throw new \DomainException('This cab has no rate and times yet. Add them first.');
        }
        $from = max($from, $plan->from_date);
        $this->refuseBilled($cabId, $from, '2098-12-31');
        $now = date('Y-m-d H:i:s');
        DB::table('cab_plans')->updateOrInsert(['cab_id' => $cabId, 'from_date' => $from], ['rate' => $rate, 'pick_time' => $plan->pick_time, 'drop_time' => $plan->drop_time,
            'drop_next_day' => $plan->drop_next_day, 'off_days' => $plan->off_days, 'created_by' => $by ?: null, 'created_at' => $now]);
        DB::table('cab_plans')->where('cab_id', $cabId)->where('from_date', '>', $from)->where('rate', $plan->rate)->update(['rate' => $rate]);
        $this->svc->log($by, 'cab_plan_saved', 'cabs', $cabId, ['from_date' => $from, 'rate' => $rate]);
        return $from;
    }

    public function removePlan(int $cabId, int $planId, int $by): void
    {
        $this->svc->exclusive(function () use ($cabId, $planId, $by) {
            $plan = DB::table('cab_plans')->where('cab_id', $cabId)->where('id', $planId)->first();
            if (!$plan) {
                return;
            }
            if (DB::table('cab_plans')->where('cab_id', $cabId)->count() < 2) {
                throw new \DomainException('A cab needs a rate and times. Change them instead.');
            }
            $until = $this->until($cabId, $plan->from_date);
            $this->refuseBilled($cabId, $plan->from_date, $until);
            $first = !DB::table('cab_plans')->where('cab_id', $cabId)->where('from_date', '<', $plan->from_date)->exists();
            if ($first && DB::table('cab_runs')->where('cab_id', $cabId)->where('day', '<=', $until)->exists()) {
                throw new \DomainException('This is the first rate, and days have already been filled in under it. Without it they would be worth nothing. To change it, save a new rate from ' . CabService::nice($plan->from_date) . ' instead.');
            }
            DB::table('cab_plans')->where('id', $planId)->delete();
            $this->svc->log($by, 'cab_plan_removed', 'cabs', $cabId, ['from_date' => $plan->from_date, 'rate' => $plan->rate]);
        });
    }

    /** Last day a rate starting on $from applies to: the day before the next one. */
    private function until(int $cabId, string $from): string
    {
        $next = DB::table('cab_plans')->where('cab_id', $cabId)->where('from_date', '>', $from)->min('from_date');
        return $next === null ? '2098-12-31' : CabService::addDays($next, -1);
    }

    private function refuseBilled(int $cabId, string $from, string $until): void
    {
        if ($l = $this->svc->locks($cabId, $from, $until)[0] ?? null) {
            throw new \DomainException('Days up to ' . CabService::nice($l->period_end) . " are already billed on {$l->invoice_no}. Start from a later date, or cancel that bill first.");
        }
    }

    // =========================================================================
    // The days
    // =========================================================================

    /** day => holiday name, from the HR portal's list. */
    private function holidays(string $start, string $end): array
    {
        static $has = null;
        if (!($has ??= DB::schema()->hasTable('hr_holidays'))) {
            return [];
        }
        return DB::table('hr_holidays')->whereBetween('day', [$start, $end])
            ->where(fn($q) => $q->whereNull('centres')->orWhere('centres', '')->orWhereRaw("FIND_IN_SET(?, REPLACE(centres, ' ', ''))", [self::CENTRE]))
            ->pluck('name', 'day')->all();
    }

    /** What is meant to happen on a day, before looking at what did. */
    private static function expect(array $plans, ?object $own, ?string $holiday, string $day): array
    {
        $plan = self::planOn($plans, $day);
        if (!$plan) {
            return ['state' => 'before', 'name' => '', 'rate' => 0.0, 'pickAt' => null, 'dropAt' => null, 'pickOpen' => null, 'dropOpen' => null, 'own' => false, 'ownTimes' => false, 'usualOff' => false];
        }
        $times = $own && $own->pick_time !== null && $own->drop_time !== null ? $own : $plan;
        $pick  = strtotime("{$day} {$times->pick_time}");
        $drop  = strtotime(((int) $times->drop_next_day ? CabService::addDays($day, 1) : $day) . ' ' . $times->drop_time);
        $usual = in_array((string) (int) (new \DateTimeImmutable($day))->format('w'), explode(',', $plan->off_days), true);
        // A row that only changes the times follows the plan and the holiday list for everything else,
        // so a holiday announced later still counts. A row without times, or marked FORCED, means "it runs".
        $says = $own && ($own->kind !== 'run' || $own->pick_time === null || $own->name === self::FORCED);
        [$state, $name] = $says ? [$own->kind, $own->kind === 'run' ? '' : $own->name] : ($holiday !== null ? ['holiday', $holiday] : [$usual ? 'off' : 'run', '']);
        return ['state' => $state, 'name' => $name, 'rate' => round((float) $plan->rate, 2), 'pickAt' => $pick, 'dropAt' => $drop,
            'pickOpen' => $pick - self::OPEN_BEFORE, 'dropOpen' => max($pick, $drop - self::OPEN_BEFORE), 'own' => (bool) $own, 'ownTimes' => $times === $own, 'usualOff' => $usual || $holiday !== null];   // by the week or the holiday list, whatever was said about this one day
    }

    /**
     * Everything about each day from $start to $end.
     * @return array<string, array> day => state, name, rate, times, run (row|null), lock, lock_id, status, reasons, share
     */
    public function days(object $cab, string $start, string $end, ?int $now = null): array
    {
        $now ??= time();
        $id    = (int) $cab->id;
        $after = CabService::addDays($end, 1);   // a day closes when the next one opens
        $plans = $this->plans($id);
        $own   = DB::table('cab_calendar')->where('cab_id', $id)->whereBetween('day', [$start, $after])->get()->keyBy('day')->all();
        $hol   = $this->holidays($start, $after);
        $runs  = DB::table('cab_runs')->where('cab_id', $id)->whereBetween('day', [$start, $end])->get()->keyBy('day')->all();
        $locks = $this->svc->locks($id, $start, $end);
        $bills = [];   // bill id => day => status, for bills made per day
        foreach ($locks as $l) {
            $data = json_decode((string) $l->data, true);
            $bills[(int) $l->id] = ($data['v'] ?? 1) >= 2 && is_array($data['grid'] ?? null) ? $data['grid'] : [];
        }
        $all   = [];
        foreach (CabService::dates($start, $after) as $d) {
            $all[$d] = self::expect($plans, $own[$d] ?? null, $hol[$d] ?? null, $d);
        }
        $out = [];
        foreach (CabService::dates($start, $end) as $d) {
            $x = $all[$d];
            $x['closeAt'] = null;
            if ($x['dropAt'] !== null) {
                $next = $all[CabService::addDays($d, 1)]['pickOpen'];
                $x['closeAt'] = max($x['dropAt'] + 1800, min($x['dropAt'] + self::CLOSE_AFTER, $next ?? PHP_INT_MAX));
            }
            $x['run']  = $runs[$d] ?? null;
            $x['lock'] = $x['lock_id'] = null;
            foreach ($locks as $l) {
                if ($l->period_start <= $d && $l->period_end >= $d) {
                    $x['lock'] = $l->invoice_no;
                    $x['lock_id'] = (int) $l->id;
                }
            }
            [$x['status'], $x['reasons']] = self::judge($x, $now);
            if ($x['lock'] !== null) {
                // Settled by the bill: a holiday added or removed later must not reopen it
                $x['status']  = $bills[$x['lock_id']][$d] ?? (in_array($x['status'], ['check', 'missing', 'open', 'next'], true) ? 'before' : $x['status']);
                $x['reasons'] = [];
            }
            $out[$d] = $x;
        }
        $this->checkAgainstAttendance($id, $out, $now);
        // The vendor told staff there was no cab that day, so a driver's "yes" is not enough
        foreach (DB::table('cab_alerts')->where('cab_id', $id)->where('kind', self::NO_CAB)->whereBetween('day', [$start, $end])->pluck('day') as $d) {
            if (in_array($out[$d]['status'], ['full', 'check'], true) && $out[$d]['lock'] === null && ($out[$d]['run']->pay ?? null) === null) {
                $out[$d]['status']    = 'check';
                $out[$d]['reasons'][] = self::NO_CAB;
            }
        }
        foreach ($out as &$x) {
            $x['share'] = self::SHARE[$x['status']] ?? 0.0;
        }
        return $out;
    }

    /** @return array{0: string, 1: list<string>} status and, for "check", why */
    private static function judge(array $x, int $now): array
    {
        $r = $x['run'];
        if ($r && $r->pay !== null) {
            return [$r->pay, []];
        }
        $pick = $r->pick ?? null;
        $drop = $r->dropoff ?? null;
        $ran  = $pick === 'yes' || $drop === 'yes';
        if ($x['state'] !== 'run' && !$ran) {
            return [$x['state'], []];
        }
        if ($pick === null || $drop === null) {
            if ($x['closeAt'] !== null && $now < $x['closeAt']) {
                return [$pick === null && $drop === null && $now < $x['pickOpen'] ? 'next' : 'open', []];
            }
            if ($x['state'] === 'run') {
                return ['missing', []];
            }
            // A day off that was only started: not "missed", but an admin should see it
        }
        $flags = [$r->pick_flag, $r->dropoff_flag];
        $why   = [];
        if ($x['state'] !== 'run') {
            $why[] = $x['state'] === 'holiday' ? 'holiday' : 'offday';
        }
        if (in_array('late', $flags, true)) {
            $why[] = 'late';
        }
        if (in_array('sent', $flags, true)) {
            $why[] = 'sent';
        }
        if (in_array('back', $flags, true)) {
            $why[] = 'back';
        }
        if ($ran && in_array('early', $flags, true)) {
            $why[] = 'early';
        }
        if ($pick !== $drop) {
            $why[] = 'oneway';
        }
        return $why ? ['check', $why] : [$ran ? 'full' : 'none', []];
    }

    /**
     * A quiet cross-check: the driver says both ways, but nobody on this cab's list clocked in.
     * Only used when at least two people on the list have a CRM login, so one person's leave can't set it off.
     */
    private function checkAgainstAttendance(int $cabId, array &$days, int $now): void
    {
        $look = array_filter($days, fn($x) => $x['status'] === 'full' && $x['run']->pay === null && $x['dropAt'] <= $now && $x['lock'] === null);
        if (!$look) {
            return;
        }
        $riders = DB::table('cab_users')->where('cab_id', $cabId)->whereNotNull('user_id')->get(['user_id', 'starts_on', 'ends_on'])->all();
        if (count($riders) < 2) {
            return;
        }
        $from = min(array_column($look, 'pickAt')) - 3 * 3600;
        $to   = max(array_column($look, 'dropAt'));
        $ins  = DB::table('attendance_sessions')->whereIn('user_id', array_column($riders, 'user_id'))
            ->whereBetween('clock_in', [date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $to)])->get(['user_id', 'clock_in'])->all();
        foreach ($look as $d => $x) {
            $on = array_map(fn($r) => (int) $r->user_id, array_filter($riders, fn($r) => $r->starts_on <= $d && ($r->ends_on === null || $r->ends_on >= $d)));
            if (count($on) < 2) {
                continue;
            }
            foreach ($ins as $i) {
                $t = strtotime($i->clock_in);
                if (in_array((int) $i->user_id, $on, true) && $t >= $x['pickAt'] - 3 * 3600 && $t <= $x['dropAt']) {
                    continue 2;
                }
            }
            $days[$d]['status']  = 'check';
            $days[$d]['reasons'] = ['nostaff'];
        }
    }

    /** @return array{full: int, half: int, none: int, share: float, money: float, need: list<string>} */
    public static function summary(array $days): array
    {
        $s = ['full' => 0, 'half' => 0, 'none' => 0, 'share' => 0.0, 'money' => 0.0, 'need' => []];
        foreach ($days as $d => $x) {
            if (isset(self::SHARE[$x['status']])) {
                $s[$x['status']]++;
                $s['share'] += $x['share'];
                $s['money'] += $x['share'] * $x['rate'];
            } elseif ($x['status'] === 'check' || $x['status'] === 'missing') {
                $s['need'][] = $d;
            }
        }
        $s['money'] = round($s['money'], 2);
        return $s;
    }

    /** How far back unfinished days are still chased: three full months before this one. */
    public static function lookBack(string $today): string
    {
        return date('Y-m-01', strtotime(substr($today, 0, 7) . '-01 -3 months'));
    }

    /** A short mark of how a day stands, so a click on an old page can be told apart from a fresh one. */
    public static function mark(array $x): string
    {
        $r = $x['run'];
        return substr(md5(json_encode([$x['state'], $x['lock'], $r->pick ?? null, $r->pick_flag ?? '', $r->dropoff ?? null, $r->dropoff_flag ?? '', $r->pay ?? null, $r->note ?? ''])), 0, 10);
    }

    /** Days waiting for an admin, all cabs. For the number in the sidebar. */
    public function waiting(): int
    {
        $n = 0;
        $from = self::lookBack(date('Y-m-d'));
        foreach ($this->svc->cabs(true) as $cab) {
            $n += count(self::summary($this->days($cab, $from, date('Y-m-d')))['need']);
        }
        return $n;
    }

    /** The same number for the sidebar, kept for two minutes so pages stay quick. Never breaks a page. */
    public static function badge(): int
    {
        try {
            $kept = $_SESSION['cab_waiting'] ?? null;
            if (!is_array($kept) || $kept['at'] < time() - 120) {
                $kept = ['at' => time(), 'n' => CabService::ready() ? (new CabService())->record()->waiting() + CabVendors::pending() : 0];
                $_SESSION['cab_waiting'] = $kept;
            }
            return (int) $kept['n'];
        } catch (\Throwable $e) {
            error_log('[office cab] badge: ' . $e->getMessage());
            return 0;
        }
    }

    // =========================================================================
    // What an admin can do to a day
    // =========================================================================

    private function open(object $cab, string $day): array
    {
        $x = $this->days($cab, $day, $day)[$day];
        if ($x['lock'] !== null) {
            throw new \DomainException(CabService::nice($day, 'j F') . " is already billed on {$x['lock']}. Cancel that bill first if the day is wrong.");
        }
        if ($x['state'] === 'before') {
            throw new \DomainException(CabService::nice($day, 'j F') . " is before this cab's first rate. Add a rate that starts on or before that day.");
        }
        return $x;
    }

    /**
     * One day. $do: full | half | none (settle it), undo (go back to the driver's answers),
     * off | holiday | normal (change the plan), times (other times that day).
     */
    public function setDay(int $cabId, mixed $day, string $do, array $in, int $by): void
    {
        $day = CabService::date($day);
        if ($day === null) {
            throw new \DomainException('That is not a real date.');
        }
        $this->svc->exclusive(function () use ($cabId, $day, $do, $in, $by) {
            $cab = $this->svc->cab($cabId);
            if (!$cab) {
                throw new \DomainException('That cab was not found.');
            }
            $x = $this->open($cab, $day);
            if (($in['seen'] ?? '') !== '' && $in['seen'] !== self::mark($x)) {
                throw new \DomainException(CabService::nice($day, 'j F') . ' has changed since you opened the page, so nothing was saved. Look at it again.');
            }
            $this->apply($cabId, $day, $x, $do, $in, $by, false);
            $this->svc->log($by, 'cab_day_set', 'cabs', $cabId, ['day' => $day, 'to' => $do, 'was' => $x['status']] + array_filter(['note' => CabService::text($in['note'] ?? '', 200)]));
        });
    }

    /**
     * Several days at once. Billed days, and days already settled with a ride, are left alone.
     * "The cab runs", with or without other times, also turns on days the office had marked off by hand, but only from
     * today on: turning on one that is over would make it unfilled, or paid. The usual weekly day off and holidays stay
     * off, and one of those that was switched on by hand stays on.
     * @return array{done: int, kept: int, why: array<string, int>} why = how many were left alone, by reason (CabController::LEFT)
     */
    public function setDays(int $cabId, mixed $from, mixed $to, string $do, array $in, int $by): array
    {
        $from = CabService::date($from);
        $to   = CabService::date($to);
        if ($from === null || $to === null) {
            throw new \DomainException('Enter the first and last day.');
        }
        if ($to < $from) {
            throw new \DomainException('The last day is before the first day.');
        }
        if ($to > CabService::addDays($from, 61)) {
            throw new \DomainException('That is more than two months. Do it in smaller parts.');
        }
        if (!in_array($do, ['full', 'none', 'off', 'holiday', 'normal', 'times'], true)) {
            throw new \DomainException('Choose what to do with those days.');
        }
        return $this->svc->exclusive(function () use ($cabId, $from, $to, $do, $in, $by) {
            $cab = $this->svc->cab($cabId);
            if (!$cab) {
                throw new \DomainException('That cab was not found.');
            }
            $done  = $kept = 0;
            $why   = [];
            $today = date('Y-m-d');
            foreach ($this->days($cab, $from, $to) as $d => $x) {
                $blank  = $x['run'] === null || ($x['run']->pay === null && $x['run']->pick === null && $x['run']->dropoff === null);
                $fills  = isset(self::SHARE[$do]);
                $opens  = $d >= $today && !$x['usualOff'] && ($do === 'normal' || ($do === 'times' && $x['state'] === 'off'));
                $closed = $x['state'] !== 'run' && !$opens && $do !== 'off' && $do !== 'holiday';
                $left   = match (true) {
                    $x['lock'] !== null      => 'billed',
                    $x['state'] === 'before' => 'before',
                    $fills && !$blank        => 'filled',
                    $closed                  => 'off',
                    $fills && time() < $x['pickOpen'] => 'later',
                    !$fills && !$blank && in_array($x['status'], ['full', 'half'], true) => 'filled',
                    default => null,
                };
                if ($left !== null) {
                    $kept++;
                    $why[$left] = ($why[$left] ?? 0) + 1;
                    continue;
                }
                $this->apply($cabId, $d, $x, $do, $in, $by, !($do === 'normal' && $x['usualOff']));   // switched on by hand: written down again, or it would be off
                $done++;
            }
            if ($done) {
                $this->svc->log($by, 'cab_days_set', 'cabs', $cabId, ['from' => $from, 'to' => $to, 'as' => $do, 'done' => $done, 'kept' => $kept]);
            }
            return ['done' => $done, 'kept' => $kept, 'why' => $why];
        });
    }

    private function apply(int $cabId, string $day, array $x, string $do, array $in, int $by, bool $bulk): void
    {
        $now = date('Y-m-d H:i:s');
        $at  = ['cab_id' => $cabId, 'day' => $day];
        if (isset(self::SHARE[$do])) {
            if (time() < $x['pickOpen']) {
                throw new \DomainException("The cab hasn't run on " . CabService::nice($day, 'j F') . ' yet.');
            }
            $this->putRun($at, ['pay' => $do, 'note' => CabService::text($in['note'] ?? '', 200), 'decided_by' => $by ?: null, 'decided_at' => $now], $x['run']);
            return;
        }
        if ($do === 'undo') {
            $this->forget($at, $x['run']);
            return;
        }
        $plan  = ['kind' => 'run', 'name' => '', 'pick_time' => null, 'drop_time' => null, 'drop_next_day' => null];
        $usual = fn(): string => $this->days($this->svc->cab($cabId), $day, $day)[$day]['state'];   // once this day's own row is gone
        if ($do === 'times') {
            $plan = self::times($in) + $plan;
        } elseif ($do === 'off' || $do === 'holiday') {
            $plan['kind'] = $do;
            $plan['name'] = $do === 'holiday' ? CabService::text($in['name'] ?? '', 80) : '';
            // The day is judged again as a day off. In a range, not over an answer of yes: the office may have
            // said "no cab" to it, and undoing the range later would bring the driver's yes back as a paid day.
            if (!$bulk || !in_array('yes', [$x['run']->pick ?? null, $x['run']->dropoff ?? null], true)) {
                $this->forget($at, $x['run']);
            }
        } elseif ($do !== 'normal') {
            throw new \DomainException('Choose what to do with that day.');
        }
        DB::table('cab_calendar')->where($at)->delete();
        if ($do === 'normal') {
            // Several days: back to the usual plan, days off included. One day: "yes, it runs", so if the
            // plan or a holiday says otherwise, that has to be written down.
            if ($bulk || $usual() === 'run') {
                return;
            }
        } elseif ($do === 'times' && $usual() !== 'run') {
            $plan['name'] = self::FORCED;   // new times on a day that is normally off mean the cab does run
        }
        DB::table('cab_calendar')->insert($at + $plan + ['created_by' => $by ?: null, 'created_at' => $now]);
    }

    private function putRun(array $at, array $row, ?object $was): void
    {
        $now = date('Y-m-d H:i:s');
        if ($was) {
            DB::table('cab_runs')->where('id', $was->id)->update($row + ['updated_at' => $now]);
        } else {
            DB::table('cab_runs')->insert($at + $row + ['created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Drop an admin's decision; a day the driver never answered leaves nothing behind. */
    private function forget(array $at, ?object $run): void
    {
        if (!$run) {
            return;
        }
        if ($run->pick === null && $run->dropoff === null) {
            DB::table('cab_runs')->where('id', $run->id)->delete();
            return;
        }
        DB::table('cab_runs')->where('id', $run->id)->update(['pay' => null, 'note' => '', 'decided_by' => null, 'decided_at' => null, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * The cab comes back after a break: the empty days in between were days off, not missed ones. Only call inside exclusive().
     * @param string $since when the cab stopped. Pick-ups before that moment may well have happened, so those days stay.
     * @return int how many days became days off
     */
    public function restAway(object $cab, string $since, int $by): int
    {
        $to   = CabService::addDays(date('Y-m-d'), -1);
        $from = max(substr($since, 0, 10), CabService::addDays($to, -400));
        $n    = 0;
        foreach ($from > $to ? [] : $this->days($cab, $from, $to) as $d => $x) {
            if (in_array($x['status'], ['missing', 'open'], true) && $x['run'] === null && $x['pickAt'] >= strtotime($since)) {
                $this->apply((int) $cab->id, $d, $x, 'off', [], $by, true);
                $n++;
            }
        }
        return $n;
    }

    // =========================================================================
    // Drivers and their private link
    // =========================================================================

    public function drivers(int $cabId): array
    {
        return DB::table('cab_drivers')->where('cab_id', $cabId)->orderByDesc('active')->orderBy('id')->get()->all();
    }

    public function driver(int $cabId, int $id): ?object
    {
        return DB::table('cab_drivers')->where('cab_id', $cabId)->where('id', $id)->first();
    }

    private static function newToken(): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        return ['link_hash' => hash('sha256', $token), 'link_enc' => (new EncryptionService())->encrypt($token)];
    }

    /** Only call inside exclusive(). */
    public function putDriver(int $cabId, ?int $id, array $in, int $by): int
    {
        $row = ['name' => CabService::text($in['name'] ?? '', 80), 'phone' => CabService::text($in['phone'] ?? '', 40),
            'lang' => isset(self::LANGS[$in['lang'] ?? '']) ? $in['lang'] : 'pa'];
        if ($row['name'] === '') {
            throw new \DomainException("Enter the driver's name.");
        }
        $now = date('Y-m-d H:i:s');
        if ($id === null) {
            $id = (int) DB::table('cab_drivers')->insertGetId($row + self::newToken() + ['cab_id' => $cabId, 'app_from' => date('Y-m-d'), 'active' => 1,
                'created_by' => $by ?: null, 'created_at' => $now, 'updated_at' => $now]);
            $this->svc->log($by, 'cab_driver_added', 'cab_drivers', $id, $row);
            return $id;
        }
        $was = $this->driver($cabId, $id);
        if (!$was) {
            throw new \DomainException('That driver was not found.');
        }
        // While a link is off, updated_at says since when (see driverAction)
        DB::table('cab_drivers')->where('id', $id)->update($row + ($was->active ? ['updated_at' => $now] : []));
        $this->svc->log($by, 'cab_driver_updated', 'cab_drivers', $id, $row);
        return $id;
    }

    public function saveDriver(int $cabId, ?int $id, array $in, int $by): int
    {
        return $this->svc->exclusive(function () use ($cabId, $id, $in, $by) {
            if (!$this->svc->cab($cabId)) {
                throw new \DomainException('That cab was not found.');
            }
            return $this->putDriver($cabId, $id, $in, $by);
        });
    }

    /** $do: link (new link, the old one stops), stop, start. */
    public function driverAction(int $cabId, int $id, string $do, int $by): void
    {
        $this->svc->exclusive(function () use ($cabId, $id, $do, $by) {
            $was = $this->driver($cabId, $id);
            if (!$was) {
                throw new \DomainException('That driver was not found.');
            }
            // Switched off by mistake and back on within a day or so: keep asking about the days in between
            $brief = strtotime($was->updated_at) > time() - 129600;
            $row = match ($do) {
                'link'  => self::newToken() + ['push' => null, 'first_seen_at' => null, 'last_seen_at' => null],
                'stop'  => ['active' => 0, 'push' => null],
                'start' => ['active' => 1] + (CabVendors::ready() ? ['left_with' => null] : []) + ($brief ? [] : ['app_from' => date('Y-m-d')]),
                default => throw new \DomainException('Choose what to do.'),
            };
            DB::table('cab_drivers')->where('id', $id)->update($row + ['updated_at' => date('Y-m-d H:i:s')]);
            $this->svc->log($by, 'cab_driver_' . $do, 'cab_drivers', $id, []);
        });
    }

    /** All links of a cab stop for good, because it leaves the vendor who sent them. Only call inside exclusive(). */
    public function endLinks(int $cabId, int $vendorId): void
    {
        foreach (DB::table('cab_drivers')->where('cab_id', $cabId)->get(['id', 'active', 'left_with']) as $d) {
            DB::table('cab_drivers')->where('id', $d->id)->update(self::newToken() + ['active' => 0, 'push' => null, 'first_seen_at' => null, 'last_seen_at' => null, 'left_with' => $d->left_with ?? $vendorId]
                + ($d->active ? ['updated_at' => date('Y-m-d H:i:s')] : []));
        }
    }

    /** The address to send the driver, or null if it can't be read back (then a new link is needed). */
    public static function link(object $driver): ?string
    {
        try {
            $token = (new EncryptionService())->decrypt($driver->link_enc);
        } catch (\Throwable $e) {
            return null;
        }
        // The address the admin is on right now is certain to work; the setting is only for scripts
        $host  = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $site  = preg_match('/^[a-z0-9.-]+(:[0-9]+)?$/i', $host) ? ($https ? 'https://' : 'http://') . $host : rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');
        return $site . '/driver/' . $token;
    }

    /** The driver behind a link, with ->cab. Null for a wrong, old or switched-off link. */
    public function byToken(string $token): ?object
    {
        if (!preg_match('/^[A-Za-z0-9_-]{24}$/', $token)) {
            return null;
        }
        $driver = DB::table('cab_drivers')->where('link_hash', hash('sha256', $token))->where('active', 1)->first();
        $cab    = $driver ? $this->svc->cab((int) $driver->cab_id) : null;
        if (!$cab || !$cab->active) {
            return null;
        }
        $driver->cab = $cab;
        return $driver;
    }

    public function seen(object $driver): void
    {
        $now = time();
        if ($driver->last_seen_at === null || strtotime($driver->last_seen_at) < $now - 300) {
            $at = date('Y-m-d H:i:s', $now);
            DB::table('cab_drivers')->where('id', $driver->id)->update(['last_seen_at' => $at] + ($driver->first_seen_at === null ? ['first_seen_at' => $at] : []));
        }
    }

    // =========================================================================
    // The phone app
    // =========================================================================

    /** Everything the phone needs to work out what to ask, also while it is offline. Times are in milliseconds. */
    public function forDriver(object $driver, ?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $first = date('Y-m-01', strtotime(substr($today, 0, 7) . '-01 -1 month'));
        $days  = $this->days($driver->cab, self::lookBack($today), CabService::addDays($today, 14), $now);
        $since = CabVendors::ready() ? CabVendors::since($driver->cab) : null;
        if ($since !== null) {
            $days = array_filter($days, fn($d) => $d >= $since, ARRAY_FILTER_USE_KEY);   // what another vendor drove and earned is not shown
        }
        // Older than last month, only the days still waiting for this driver
        $days  = array_filter($days, fn($x, $d) => $d >= $first || ($x['status'] === 'missing' && $d >= $driver->app_from), ARRAY_FILTER_USE_BOTH);
        $ms    = fn(?int $t): ?int => $t === null ? null : $t * 1000;
        $at    = fn(?string $t): ?int => $t === null ? null : strtotime($t) * 1000;
        $list  = $months = [];
        foreach ($days as $d => $x) {
            if ($d >= $first) {
                $months[substr($d, 0, 7)][$d] = $x;   // older months are not complete here, so no totals for them
            }
            $r = $x['run'];
            $list[] = ['d' => $d, 'st' => $x['state'], 'n' => $x['name'], 's' => $x['status'], 'pa' => $ms($x['pickAt']), 'da' => $ms($x['dropAt']), 'po' => $ms($x['pickOpen']),
                'do' => $ms($x['dropOpen']), 'cl' => $ms($x['closeAt']), 'p' => $r->pick ?? null, 'pt' => $at($r->pick_at ?? null), 'pw' => $r->pick_why ?? '',
                'o' => $r->dropoff ?? null, 'ot' => $at($r->dropoff_at ?? null), 'ow' => $r->dropoff_why ?? '',
                'fix' => $x['lock'] !== null || ($r->pay ?? null) !== null, 'ask' => $d >= $driver->app_from && $x['state'] !== 'before'];
        }
        $sums = [];
        foreach ($months as $m => $set) {
            $s = self::summary($set);
            $sums[$m] = ['days' => $s['share'], 'money' => $s['money'], 'wait' => count(array_filter($set, fn($x) => $x['status'] === 'check'))];
        }
        return ['ok' => true, 'now' => $now * 1000, 'today' => $today, 'name' => $driver->name, 'lang' => $driver->lang, 'cab' => $driver->cab->vehicle_no,
            'days' => $list, 'months' => $sums];
    }

    /**
     * One answer from the phone. Safe to send twice.
     * @param array{day?: mixed, leg?: mixed, v?: mixed, why?: mixed, age?: mixed} $in
     *        v: yes | no | '' (take the answer back); age: seconds since the tap, for answers kept while offline
     * @return string saved | settled (the office already decided this day) | closed (already answered, too late to change)
     */
    public function answer(object $driver, array $in, ?int $now = null): string
    {
        $now ??= time();
        $day  = CabService::date($in['day'] ?? '');
        $leg  = $in['leg'] ?? '';
        $v    = $in['v'] ?? null;
        $why  = is_string($in['why'] ?? null) && isset(self::WHY[$in['why']]) ? $in['why'] : '';
        $age  = $in['age'] ?? 0;
        $tap  = $now - max(0, min(60 * 86400, is_numeric($age) ? (int) $age : 0));
        if ($day === null || !in_array($leg, ['pick', 'drop'], true) || !in_array($v, ['yes', 'no', ''], true)) {
            throw new \DomainException('bad_request');
        }
        $col  = $leg === 'pick' ? 'pick' : 'dropoff';
        $why  = $v === 'no' ? $why : '';
        $same = fn(?object $r): bool => $v === '' ? ($r->{$col} ?? null) === null : ($r->{$col} ?? null) === $v && $r->{"{$col}_why"} === $why;
        // Sent twice, or nothing to change: no lock, no write, no log line
        if ($same(DB::table('cab_runs')->where('cab_id', $driver->cab_id)->where('day', $day)->first())) {
            return 'saved';
        }
        return $this->svc->exclusive(function () use ($driver, $day, $leg, $col, $v, $why, $same, $tap, $now) {
            // Read again inside the lock: the link may have been switched off a moment ago
            $me  = DB::table('cab_drivers')->where('id', $driver->id)->where('link_hash', $driver->link_hash)->where('active', 1)->first();
            $cab = $me ? $this->svc->cab((int) $me->cab_id) : null;
            if (!$cab || !$cab->active) {
                throw new \DomainException('not_asked');
            }
            $x = $this->days($cab, $day, $day, $now)[$day];
            if ($x['state'] === 'before' || $day < $me->app_from) {
                throw new \DomainException('not_asked');
            }
            if ($tap < $x['pickOpen'] - 43200) {
                throw new \DomainException('too_soon');
            }
            $r = $x['run'];
            if ($x['lock'] !== null || ($r && $r->pay !== null)) {
                return 'settled';
            }
            if ($same($r)) {
                return 'saved';
            }
            $had = $r->{$col} ?? null;
            // A later answer is already here (another driver, or the same one online). One phone sends its answers
            // in order, but a slow line makes the first look later than it was: allow for that.
            if ($had !== null && strtotime($r->{"{$col}_at"}) > $tap + ((int) $r->driver_id === (int) $me->id ? 60 : 0)) {
                return 'closed';
            }
            // "Closed" goes by when the answer ARRIVES. The tap time comes from the phone, whose clock anyone
            // can change: it is kept for the admin to see, but an answer that arrives late is always checked.
            $closed = $now > $x['closeAt'];
            $onTime = $tap <= $x['closeAt'];
            // An answer already waiting for an admin after a take-back may still be corrected; it stays with the admin.
            if ($closed && $had !== null && !$onTime && $r->{"{$col}_flag"} !== 'back') {
                return 'closed';
            }
            // A day that is over is not emptied any more: the answer stays, and an admin looks at it
            $back = $v === '' && $closed;
            if ($back && $r->{"{$col}_flag"} === 'back') {
                return 'saved';
            }
            if (!$this->allow((int) $me->id, $now)) {
                return 'again';
            }
            $opens = $leg === 'pick' ? $x['pickOpen'] : $x['dropOpen'];
            $row   = $v === '' ? [$col => null, "{$col}_at" => null, "{$col}_why" => '', "{$col}_flag" => '']
                : [$col => $v, "{$col}_at" => date('Y-m-d H:i:s', $tap), "{$col}_why" => $why,
                    "{$col}_flag" => $closed ? ($onTime ? 'sent' : 'late') : ($v === 'yes' && $tap < $opens ? 'early' : '')];
            if ($back) {
                $row = ["{$col}_flag" => 'back'];
            }
            $this->putRun(['cab_id' => (int) $cab->id, 'day' => $day], $row + ($back ? [] : ['driver_id' => (int) $me->id]), $r);
            $this->svc->log(0, 'cab_driver_answer', 'cabs', (int) $cab->id, ['driver' => $me->name, 'day' => $day, 'leg' => $leg, 'answer' => $v === '' ? 'taken back' : $v]
                + array_filter(['was' => $had, 'why' => $why, 'flag' => $row["{$col}_flag"], 'phone_says' => $now - $tap > 60 ? date('Y-m-d H:i', $tap) : '']));
            return 'saved';
        }, 3);
    }

    /** A person changes a handful of answers a day. Past the limit the phone keeps the rest and tries again later. */
    private function allow(int $driverId, int $now): bool
    {
        $key  = 'cab.rate.' . $driverId;
        $hour = date('YmdH', $now);
        [$h, $n] = array_pad(explode('|', (string) DB::table('system_config')->where('key', $key)->value('value')), 2, '0');
        $n = $h === $hour ? (int) $n : 0;
        if ($n >= self::MAX_PER_HOUR) {
            return false;
        }
        DB::table('system_config')->updateOrInsert(['key' => $key], ['value' => $hour . '|' . ($n + 1)]);
        return true;
    }

    public function setLang(object $driver, mixed $lang): void
    {
        if (is_string($lang) && isset(self::LANGS[$lang]) && $lang !== $driver->lang) {
            DB::table('cab_drivers')->where('id', $driver->id)->where('link_hash', $driver->link_hash)->where('active', 1)->update(['lang' => $lang, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }

    public function setPush(object $driver, mixed $sub): bool
    {
        $endpoint = is_array($sub) ? ($sub['endpoint'] ?? '') : '';
        if (!is_string($endpoint) || !CabPush::allowed($endpoint)) {
            return false;
        }
        DB::table('cab_drivers')->where('id', $driver->id)->where('link_hash', $driver->link_hash)->where('active', 1)->update(['push' => $endpoint, 'updated_at' => date('Y-m-d H:i:s')]);
        return true;
    }

    // =========================================================================
    // Reminders. Called often (the CRM bell and the reminder cron); each one goes out once.
    // =========================================================================

    public function tick(?int $now = null, bool $force = false): array
    {
        $out = ['driver' => 0, 'admin' => 0];
        if (!CabService::ready()) {
            return $out;
        }
        $now ??= time();
        if (!$force) {
            // At most every five minutes, and only one caller at a time gets it
            DB::table('system_config')->insertOrIgnore(['key' => 'cab.tick', 'value' => '0']);
            if (DB::table('system_config')->where('key', 'cab.tick')->whereRaw('CAST(value AS UNSIGNED) < ?', [$now - 300])->update(['value' => (string) $now]) !== 1) {
                return $out;
            }
        }
        $today = date('Y-m-d', $now);
        foreach ($this->svc->cabs(true) as $cab) {
            $drivers = array_filter($this->drivers((int) $cab->id), fn($d) => $d->active);
            foreach ($this->days($cab, CabService::addDays($today, -35), $today, $now) as $day => $x) {
                if ($x['status'] === 'open') {
                    $to  = array_filter($drivers, fn($d) => $d->push !== null && $d->app_from <= $day);
                    $due = array_filter(['pick' => 'pick', 'drop' => 'dropoff'], fn($col, $leg) => ($x['run']->{$col} ?? null) === null && $now >= $x[$leg . 'At'] + self::REMIND_AFTER, ARRAY_FILTER_USE_BOTH);
                    $new = $to ? array_filter(array_keys($due), fn($leg) => $this->claim((int) $cab->id, $day, $leg)) : [];
                    foreach ($new ? $to : [] as $d) {
                        $code = CabPush::send($d->push);
                        if ($code === 404 || $code === 410) {
                            DB::table('cab_drivers')->where('id', $d->id)->update(['push' => null]);   // the app was removed from that phone
                        }
                        $out['driver'] += $code >= 200 && $code < 300 ? 1 : 0;
                    }
                }
                // Only fresh ones: setting up a cab with past days must not set off a pile of alerts
                if (in_array($x['status'], ['missing', 'check'], true) && $x['closeAt'] < $now) {
                    $since = $x['status'] === 'check' ? max($x['closeAt'], strtotime($x['run']->updated_at)) : $x['closeAt'];
                    if ($since > $now - 129600 && $this->claim((int) $cab->id, $day, $x['status'])) {
                        $out['admin'] += $this->tellOffice($cab, $day, $x['status']);
                    }
                }
            }
        }
        return $out;
    }

    private function claim(int $cabId, string $day, string $kind): bool
    {
        return DB::table('cab_alerts')->insertOrIgnore(['cab_id' => $cabId, 'day' => $day, 'kind' => $kind, 'created_at' => date('Y-m-d H:i:s')]) === 1;
    }

    private function tellOffice(object $cab, string $day, string $status): int
    {
        $n = 0;
        foreach (DB::table('users')->whereIn('role', CabService::ROLES)->where('status', 'active')->whereNull('deleted_at')->pluck('id') as $id) {
            Notification::create(['user_id' => $id, 'type' => 'office_cab',
                'title' => $status === 'missing' ? 'Cab day not filled in' : 'Cab day to check',
                'body'  => CabService::nice($day, 'l j F') . ', ' . CabService::cabLabel($cab) . ($status === 'missing' ? ". The driver hasn't filled it in." : '. It counts once you check it.'),
                'link'  => '/cabs?cab=' . (int) $cab->id . '&month=' . substr($day, 0, 7)]);
            $n++;
        }
        return $n;
    }
}
