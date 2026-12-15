<?php

namespace App\Services;

use App\Models\AttendanceSession;
use App\Models\AttendanceBreak;
use App\Models\AttendanceOverride;
use App\Models\User;
use App\Services\ShiftService;
use App\Services\BreakAbuseDetector;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * AttendanceService
 * 
 * The single most important class in the entire CRM.
 * All clock-in/out, break, and state machine logic lives here.
 * Controllers should NEVER contain business logic — only this service.
 *
 * Architecture References: Sections 1.1, 1.3, 1.5, 1.6
 */
class AttendanceService
{
    // State machine states
    const STATE_NOT_CLOCKED_IN = 'not_clocked_in';
    const STATE_CLOCKED_IN     = 'clocked_in';
    const STATE_ON_BREAK       = 'on_break';
    const STATE_CLOCKED_OUT    = 'clocked_out';

    private ShiftService $shiftService;
    private BreakAbuseDetector $abuseDetector;

    public function __construct()
    {
        $this->shiftService  = new ShiftService();
        $this->abuseDetector = new BreakAbuseDetector();
    }

    // =========================================================================
    // STATE MACHINE (Section 1.6)
    // =========================================================================

    /**
     * Get the current attendance state for a user.
     * Uses a 60-second PHP session cache to reduce DB load.
     *
     * @return array ['state' => string, 'session' => ?AttendanceSession, 'break' => ?AttendanceBreak]
     */
    public function getCurrentState(int $userId): array
    {
        $cacheKey = "att_state_{$userId}";
        $cacheTs  = "att_state_ts_{$userId}";

        // Check session cache — only re-query if stale (>60 seconds)
        if (
            isset($_SESSION[$cacheKey], $_SESSION[$cacheTs]) &&
            (time() - $_SESSION[$cacheTs]) < 60
        ) {
            $cached = $_SESSION[$cacheKey];
            // Re-hydrate the session object if we have an active session
            if ($cached['state'] !== self::STATE_NOT_CLOCKED_IN && $cached['state'] !== self::STATE_CLOCKED_OUT) {
                $session = AttendanceSession::find($cached['session_id'] ?? 0);
                if (!$session || $session->status !== AttendanceSession::STATUS_ACTIVE) {
                    // DB says session is no longer active — cache was stale
                    $this->bustStateCache($userId);
                    return $this->getCurrentState($userId); // recurse once
                }
                $activeBreak = $session->getActiveBreak();
                return [
                    'state'   => $activeBreak ? self::STATE_ON_BREAK : self::STATE_CLOCKED_IN,
                    'session' => $session,
                    'break'   => $activeBreak,
                ];
            }
            return ['state' => $cached['state'], 'session' => null, 'break' => null];
        }

        // B1 FIX: Check for ANY active session — no date restriction.
        // The active session always wins regardless of which day it was opened.
        // (Stranded sessions from missed clock-outs are caught this way.)
        $session = AttendanceSession::active()
                       ->forUser($userId)
                       ->latest('id') // most recent active session wins
                       ->first();

        if (!$session) {
            // No active session — check if they completed ANY session today
            $completedSession = AttendanceSession::forUser($userId)
                             ->forDate(date('Y-m-d'))
                             ->whereIn('status', [AttendanceSession::STATUS_COMPLETED, AttendanceSession::STATUS_AUTO_CLOSED])
                             ->latest('id')
                             ->first();

            $state = self::STATE_NOT_CLOCKED_IN;
            
            if ($completedSession) {
                $state = self::STATE_CLOCKED_OUT;
                // OPTION A FIX: If the admin updated their shift schedule AFTER they clocked out,
                // auto-unlock the state so they can clock in for the new shift.
                $shift = $this->shiftService->getAgentShiftForDate($userId, date('Y-m-d'));
                if ($shift && $shift->updated_at && $completedSession->clock_out) {
                    if (strtotime($shift->updated_at) > strtotime($completedSession->clock_out)) {
                        $state = self::STATE_NOT_CLOCKED_IN;
                    }
                }
            }

            $this->cacheState($userId, ['state' => $state]);
            return ['state' => $state, 'session' => null, 'break' => null];
        }

        $activeBreak = $session->getActiveBreak();
        $state = $activeBreak ? self::STATE_ON_BREAK : self::STATE_CLOCKED_IN;

        $this->cacheState($userId, ['state' => $state, 'session_id' => $session->id]);

        return ['state' => $state, 'session' => $session, 'break' => $activeBreak];
    }

    // =========================================================================
    // CLOCK IN (Section 1.3)
    // =========================================================================

    /**
     * Attempt to clock in an agent.
     * Enforces shift scheduling rules and grace periods.
     *
     * @return array ['success' => bool, 'message' => string, 'blocked_reason' => ?string, 'session' => ?AttendanceSession]
     */
    public function attemptClockIn(int $userId, string $ip, string $userAgent): array
    {
        // 1. Verify no active session already exists
        $existing = AttendanceSession::active()->forUser($userId)->first();
        if ($existing) {
            return ['success' => false, 'message' => 'You already have an active clock-in session.', 'blocked_reason' => 'already_active'];
        }

        // 2. Get the user record
        $user = User::find($userId);
        if (!$user || $user->status !== User::STATUS_ACTIVE) {
            return ['success' => false, 'message' => 'Your account is not active.', 'blocked_reason' => 'account_inactive'];
        }

        // 3. Admins and Managers bypass shift enforcement
        if (in_array($user->role, [User::ROLE_ADMIN, User::ROLE_MANAGER])) {
            return $this->createSession($userId, '09:00:00', '18:00:00', 0, $ip, $userAgent);
        }

        // 4. Get today's shift schedule
        $today = date('Y-m-d');
        $shift = $this->shiftService->getAgentShiftForDate($userId, $today);

        // Team leaders start their own day like managers do (John, 15 Dec 2026): no
        // shift needed, never blocked as too early or too late, no approval. If they
        // do have a shift today, its times and any lateness are still recorded.
        if ($user->role === User::ROLE_SUPERVISOR) {
            if (!$shift) {
                // No set hours. Start and end are the same time of day, which is how a
                // 24-hour window is already stored: the auto clock-out job then waits a
                // full day before treating the session as forgotten.
                $from = date('H:i:00');
                return $this->createSession($userId, $from, $from, 0, $ip, $userAgent);
            }
            $lateSecs = time() - strtotime($today . ' ' . $shift->shift_start);
            return $this->createSession($userId, $shift->shift_start, $shift->shift_end,
                $lateSecs > 0 ? (int) round($lateSecs / 60) : 0, $ip, $userAgent);
        }

        if (!$shift) {
            // Check for an override that allows login without a shift
            $override = AttendanceOverride::where('agent_id', $userId)
                            ->where('shift_date', $today)
                            ->where('override_type', AttendanceOverride::TYPE_LATE_LOGIN)
                            ->first();
            if ($override) {
                return $this->createSession($userId, '09:00:00', '18:00:00', 0, $ip, $userAgent);
            }
            return ['success' => false, 'message' => 'You are not scheduled today. Contact your admin.', 'blocked_reason' => 'not_scheduled'];
        }

        // 5. Enforce shift timing (Section 1.3)
        $now = new \DateTime();
        $shiftStart = new \DateTime($today . ' ' . $shift->shift_start);
        $gracePeriod = $user->grace_period_mins ?? 30;

        $earliestAllowed = (clone $shiftStart)->modify("-{$gracePeriod} minutes");
        $latestAllowed   = (clone $shiftStart)->modify("+{$gracePeriod} minutes");

        // Case A: Too early
        if ($now < $earliestAllowed) {
            $startFormatted = $shiftStart->format('g:i A');
            $earliestFormatted = $earliestAllowed->format('g:i A');
            return [
                'success'          => false,
                'message'          => "Too early. Your shift starts at {$startFormatted}. You can clock in from {$earliestFormatted}.",
                'blocked_reason'   => 'too_early',
                'shift_start'      => $shift->shift_start,
                'earliest_allowed' => $earliestFormatted,
            ];
        }

        // Case B: Within grace period window → ALLOW
        if ($now <= $latestAllowed) {
            $lateMins = 0;
            if ($now > $shiftStart) {
                $lateMins = (int) round(($now->getTimestamp() - $shiftStart->getTimestamp()) / 60);
            }
            return $this->createSession($userId, $shift->shift_start, $shift->shift_end, $lateMins, $ip, $userAgent);
        }

        // Case C: Past grace period → BLOCKED, need admin override
        $minsLate = (int) round(($now->getTimestamp() - $shiftStart->getTimestamp()) / 60);

        // Check if admin already approved an override for today
        $override = AttendanceOverride::where('agent_id', $userId)
                        ->where('shift_date', $today)
                        ->where('override_type', AttendanceOverride::TYPE_LATE_LOGIN)
                        ->first();

        if ($override) {
            // Override exists — allow clock-in with full late minutes recorded
            return $this->createSession($userId, $shift->shift_start, $shift->shift_end, $minsLate, $ip, $userAgent);
        }

        // Log the failed attempt
        $this->logFailedAttempt($userId, $today, $minsLate, $ip);

        return [
            'success'        => false,
            'message'        => "You are {$minsLate} minutes late. Contact your admin for an override.",
            'blocked_reason' => 'too_late',
            'late_minutes'   => $minsLate,
        ];
    }

    // =========================================================================
    // CLOCK OUT (Section 1.6)
    // =========================================================================

    /**
     * Clock out the current user. Validates state and computes totals.
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function clockOut(int $userId): array
    {
        $stateInfo = $this->getCurrentState($userId);

        // Validate state transition: must be clocked_in (NOT on break)
        if ($stateInfo['state'] === self::STATE_ON_BREAK) {
            // Auto-end the current break before clocking out
            $this->endBreak($userId);
        }

        $session = $stateInfo['session'];
        if (!$session || $stateInfo['state'] === self::STATE_NOT_CLOCKED_IN) {
            return ['success' => false, 'message' => 'You are not clocked in.', 'code' => 409];
        }
        if ($stateInfo['state'] === self::STATE_CLOCKED_OUT) {
            return ['success' => false, 'message' => 'You have already clocked out today.', 'code' => 409];
        }

        try {
            $now = date('Y-m-d H:i:s');

            // Calculate total break minutes
            $totalBreakMins = (int) AttendanceBreak::where('session_id', $session->id)
                ->whereNotNull('break_end')
                ->sum('duration_mins');

            // Calculate total work minutes = (clock_out - clock_in) - total_break_mins
            $clockInTs  = strtotime($session->clock_in);
            $clockOutTs = strtotime($now);
            $grossMins  = (int) round(($clockOutTs - $clockInTs) / 60);
            $netWorkMins = max(0, $grossMins - $totalBreakMins);

            $session->update([
                'clock_out'        => $now,
                'total_work_mins'  => $netWorkMins,
                'total_break_mins' => $totalBreakMins,
                'status'           => AttendanceSession::STATUS_COMPLETED,
            ]);

            // P2 #26 — Detect early departure (overnight-shift aware)
            // A 24-hour window (start = end) has no finishing time to leave before.
            $earlyNote = '';
            if ($session->scheduled_end && $session->scheduled_end !== $session->scheduled_start) {
                $clockInDate    = date('Y-m-d', $clockInTs);
                $scheduledEndTs = strtotime($clockInDate . ' ' . $session->scheduled_end);
                // If shift crosses midnight (overnight), shift end is on the next day
                if ($scheduledEndTs <= strtotime($clockInDate . ' ' . $session->scheduled_start)) {
                    $scheduledEndTs += 86400;
                }
                if ($clockOutTs < $scheduledEndTs) {
                    $earlyMins = (int) round(($scheduledEndTs - $clockOutTs) / 60);
                    $earlyNote = " (Left {$earlyMins} mins early)";
                    // Log early departure
                    Capsule::table('activity_log')->insert([
                        'user_id'     => $userId,
                        'action'      => 'early_departure',
                        'entity_type' => 'attendance_sessions',
                        'entity_id'   => $session->id,
                        'details'     => json_encode(['early_minutes' => $earlyMins]),
                        'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                        'created_at'  => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            $this->bustStateCache($userId);

            return ['success' => true, 'message' => "Clocked out. Net work: {$netWorkMins} minutes.{$earlyNote}"];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::clockOut] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while clocking out.'];
        }
    }

    // =========================================================================
    // BREAK MANAGEMENT (Section 1.5, 1.6)
    // =========================================================================

    /**
     * Start a break for the current user.
     * Validates state (must be clocked_in), enforces break type limits.
     *
     * @param  string $type  One of: lunch, short, washroom
     * @return array ['success' => bool, 'message' => string]
     */
    public function startBreak(int $userId, string $type): array
    {
        // Validate break type
        $validTypes = [AttendanceBreak::TYPE_LUNCH, AttendanceBreak::TYPE_SHORT, AttendanceBreak::TYPE_WASHROOM];
        if (!in_array($type, $validTypes)) {
            return ['success' => false, 'message' => "Invalid break type: {$type}", 'code' => 422];
        }

        // Validate state: must be clocked_in (NOT already on break)
        $stateInfo = $this->getCurrentState($userId);
        if ($stateInfo['state'] !== self::STATE_CLOCKED_IN) {
            return [
                'success' => false,
                'message' => 'Cannot start break in current state: ' . $stateInfo['state'],
                'code'    => 409,
                'state'   => $stateInfo['state'],
            ];
        }

        $session = $stateInfo['session'];

        // Enforce break limits (Section 1.5)
        if ($type === AttendanceBreak::TYPE_LUNCH) {
            $lunchCount = AttendanceBreak::where('session_id', $session->id)
                ->where('break_type', AttendanceBreak::TYPE_LUNCH)->count();
            if ($lunchCount >= AttendanceBreak::MAX_LUNCH_BREAKS) {
                return ['success' => false, 'message' => 'You have already taken your lunch break.', 'code' => 422];
            }
        } elseif ($type === AttendanceBreak::TYPE_SHORT) {
            $shortCount = AttendanceBreak::where('session_id', $session->id)
                ->where('break_type', AttendanceBreak::TYPE_SHORT)->count();
            if ($shortCount >= AttendanceBreak::MAX_SHORT_BREAKS) {
                return ['success' => false, 'message' => 'You have used both short breaks.', 'code' => 422];
            }
        }
        // Washroom breaks are unlimited (but monitored by BreakAbuseDetector)

        try {
            AttendanceBreak::create([
                'session_id'  => $session->id,
                'break_type'  => $type,
                'break_start' => date('Y-m-d H:i:s'),
            ]);

            $this->bustStateCache($userId);

            $typeLabel = ucfirst($type);
            return ['success' => true, 'message' => "{$typeLabel} break started."];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::startBreak] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while starting the break.'];
        }
    }

    /**
     * End the current break for the user.
     * Calculates duration, runs washroom abuse detection.
     *
     * @return array ['success' => bool, 'message' => string, 'flagged' => bool]
     */
    public function endBreak(int $userId): array
    {
        $stateInfo = $this->getCurrentState($userId);
        if ($stateInfo['state'] !== self::STATE_ON_BREAK) {
            return [
                'success' => false,
                'message' => 'You are not currently on a break.',
                'code'    => 409,
                'state'   => $stateInfo['state'],
            ];
        }

        $session = $stateInfo['session'];
        $activeBreak = $stateInfo['break'];

        if (!$activeBreak) {
            return ['success' => false, 'message' => 'No active break found.', 'code' => 409];
        }

        try {
            $now = date('Y-m-d H:i:s');
            $duration = $activeBreak->calculateDuration();

            // If calculateDuration returns 0 because break_end wasn't set yet, compute manually
            $startTs = strtotime($activeBreak->break_start);
            $endTs   = strtotime($now);
            $duration = max(1, (int) round(($endTs - $startTs) / 60));

            $activeBreak->update([
                'break_end'     => $now,
                'duration_mins' => $duration,
            ]);

            // Reload the break to get updated values for abuse detection
            $activeBreak->refresh();

            // Update session total_break_mins
            $totalBreakMins = (int) AttendanceBreak::where('session_id', $session->id)
                ->whereNotNull('break_end')
                ->sum('duration_mins');
            $session->update(['total_break_mins' => $totalBreakMins]);

            // Run washroom abuse detection (Section 1.5)
            $abuseResult = $this->abuseDetector->analyze($activeBreak, $session);

            $this->bustStateCache($userId);

            $typeLabel = ucfirst($activeBreak->break_type);
            $msg = "{$typeLabel} break ended ({$duration} mins).";
            if ($abuseResult['flagged']) {
                $msg .= ' ⚠️ Break usage has been flagged for admin review.';
            }

            return ['success' => true, 'message' => $msg, 'flagged' => $abuseResult['flagged']];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::endBreak] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while ending the break.'];
        }
    }

    // =========================================================================
    // ADMIN: Override Approval (Section 1.3, 1.9)
    // =========================================================================

    /**
     * Admin approves a late-login override for an agent.
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function approveOverride(int $adminId, int $agentId, string $date, string $reason): array
    {
        // Validate: admin, manager, or supervisor
        $admin = User::find($adminId);
        if (!$admin || !in_array($admin->role, [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR])) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }
        if ($this->outsideTeam($admin, $agentId)) {
            return ['success' => false, 'message' => 'That person is not in your team.'];
        }

        // Validate reason is substantive
        if (strlen(trim($reason)) < 5) {
            return ['success' => false, 'message' => 'Override reason must be at least 5 characters.'];
        }

        try {
            // Create the override record
            AttendanceOverride::create([
                'agent_id'       => $agentId,
                'shift_date'     => $date,
                'override_type'  => AttendanceOverride::TYPE_LATE_LOGIN,
                'override_by'    => $adminId,
                'reason'         => trim($reason),
                'original_value' => 'blocked',
                'new_value'      => 'allowed',
            ]);

            // Log the action
            Capsule::table('activity_log')->insert([
                'user_id'     => $adminId,
                'action'      => 'override_approved',
                'entity_type' => 'attendance_overrides',
                'entity_id'   => $agentId,
                'details'     => json_encode(['agent_id' => $agentId, 'date' => $date, 'reason' => $reason]),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            $agent = User::find($agentId);
            $agentName = $agent ? $agent->name : "Agent #{$agentId}";

            return ['success' => true, 'message' => "Override approved for {$agentName} on {$date}. They can now clock in."];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::approveOverride] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while approving the override.'];
        }
    }

    /**
     * Admin denies a late-login override for an agent.
     * P0 #9 — Persist the denial in the database with a reason.
     */
    public function denyOverride(int $adminId, int $agentId, string $date, string $reason): array
    {
        $admin = User::find($adminId);
        if (!$admin || !in_array($admin->role, [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR])) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }
        if ($this->outsideTeam($admin, $agentId)) {
            return ['success' => false, 'message' => 'That person is not in your team.'];
        }

        if (strlen(trim($reason)) < 3) {
            return ['success' => false, 'message' => 'Denial reason must be at least 3 characters.'];
        }

        try {
            AttendanceOverride::create([
                'agent_id'       => $agentId,
                'shift_date'     => $date,
                'override_type'  => AttendanceOverride::TYPE_DENIAL,
                'override_by'    => $adminId,
                'reason'         => trim($reason),
                'original_value' => 'blocked',
                'new_value'      => 'denied',
            ]);

            Capsule::table('activity_log')->insert([
                'user_id'     => $adminId,
                'action'      => 'override_denied',
                'entity_type' => 'attendance_overrides',
                'entity_id'   => $agentId,
                'details'     => json_encode(['agent_id' => $agentId, 'date' => $date, 'reason' => $reason]),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            $agent = User::find($agentId);
            $agentName = $agent ? $agent->name : "Agent #{$agentId}";
            return ['success' => true, 'message' => "Override denied for {$agentName} on {$date}."];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::denyOverride] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while denying the override.'];
        }
    }

    /**
     * P1 #10 — Admin manually clocks in an agent, bypassing all rules.
     */
    /**
     * @param string $reason  Why the session is being opened on the agent's behalf.
     *                        Required — see AttendanceController::adminClockIn, which
     *                        rejects an empty or too-short reason before we get here.
     */
    /**
     * Managers and team leaders act only on people in their own team (team
     * leaders: their agents; managers: their team leaders and everyone under
     * them). Admins act on anyone. (John, 22 Oct: "only their agents".)
     */
    private function outsideTeam(User $actor, int $agentId): bool
    {
        if ($actor->role === User::ROLE_ADMIN) {
            return false;
        }
        return !in_array($agentId, array_map('intval', $actor->getTeamAgentIds(true)), true);
    }

    public function adminClockIn(int $adminId, int $agentId, string $ip, string $reason = ''): array
    {
        $admin = User::find($adminId);
        if (!$admin || !in_array($admin->role, [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR])) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }
        if ($this->outsideTeam($admin, $agentId)) {
            return ['success' => false, 'message' => 'That person is not in your team.'];
        }

        $existing = AttendanceSession::active()->forUser($agentId)->first();
        if ($existing) {
            return ['success' => false, 'message' => 'Agent already has an active session.'];
        }

        $agent = User::find($agentId);
        if (!$agent) {
            return ['success' => false, 'message' => 'Agent not found.'];
        }

        // Get shift for default times, fallback to 9-6
        $shift = $this->shiftService->getAgentShiftForDate($agentId, date('Y-m-d'));
        $schedStart = $shift ? $shift->shift_start : '09:00:00';
        $schedEnd   = $shift ? $shift->shift_end : '18:00:00';

        // 'admin-manual' is still written to user_agent for backward compatibility
        // (older reports and scripts key off it); created_via/created_by_user_id are
        // the fields to read from here on.
        $result = $this->createSession(
            $agentId, $schedStart, $schedEnd, 0, $ip, 'admin-manual',
            AttendanceSession::VIA_ADMIN, $adminId, ($reason !== '' ? $reason : null)
        );

        if ($result['success']) {
            Capsule::table('activity_log')->insert([
                'user_id'     => $adminId,
                'action'      => 'admin_clock_in',
                'entity_type' => 'attendance_sessions',
                'entity_id'   => $result['session']->id ?? null,
                'details'     => json_encode([
                    'agent_id'   => $agentId,
                    'agent_name' => $agent->name,
                    'reason'     => $reason,
                ]),
                'ip_address'  => $ip,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            // B4 FIX: Bust the agent's state cache so the middleware re-reads from DB.
            // Without this, agent still sees STATE_CLOCKED_OUT from the old cached state.
            $this->bustStateCache($agentId);
        }

        return $result;
    }

    /**
     * P1 #10 — Admin manually clocks out an agent.
     */
    public function adminClockOut(int $adminId, int $agentId): array
    {
        $admin = User::find($adminId);
        if (!$admin || !in_array($admin->role, [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR])) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }
        if ($this->outsideTeam($admin, $agentId)) {
            return ['success' => false, 'message' => 'That person is not in your team.'];
        }

        // Direct DB lookup — bypasses getCurrentState date-scope so stranded sessions are found.
        $session = AttendanceSession::active()->forUser($agentId)->latest('id')->first();
        if (!$session) {
            return ['success' => false, 'message' => 'Agent does not have an active session.', 'code' => 409];
        }

        try {
            $now = date('Y-m-d H:i:s');

            // Auto-close any open break first
            $activeBreak = $session->getActiveBreak();
            if ($activeBreak) {
                $breakDuration = max(1, (int) round((strtotime($now) - strtotime($activeBreak->break_start)) / 60));
                $activeBreak->update(['break_end' => $now, 'duration_mins' => $breakDuration]);
            }

            $totalBreakMins = (int) \App\Models\AttendanceBreak::where('session_id', $session->id)
                ->whereNotNull('break_end')->sum('duration_mins');

            $clockInTs  = strtotime($session->clock_in);
            $clockOutTs = strtotime($now);
            $grossMins  = (int) round(($clockOutTs - $clockInTs) / 60);
            $netWorkMins = max(0, $grossMins - $totalBreakMins);

            $session->update([
                'clock_out'        => $now,
                'total_work_mins'  => $netWorkMins,
                'total_break_mins' => $totalBreakMins,
                'status'           => \App\Models\AttendanceSession::STATUS_COMPLETED,
            ]);

            $this->bustStateCache($agentId);

            $agent = User::find($agentId);
            Capsule::table('activity_log')->insert([
                'user_id'     => $adminId,
                'action'      => 'admin_clock_out',
                'entity_type' => 'attendance_sessions',
                'entity_id'   => $session->id,
                'details'     => json_encode(['agent_id' => $agentId, 'agent_name' => $agent?->name, 'net_work_mins' => $netWorkMins]),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'created_at'  => $now,
            ]);

            return ['success' => true, 'message' => "Clocked out {$agent?->name}. Net work: {$netWorkMins} minutes."];
        } catch (\Throwable $e) {
            error_log('[AttendanceService::adminClockOut] Error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while clocking out.'];
        }
    }

    /**
     * G2 — Admin force-ends an active break for an agent.
     */
    public function adminForceEndBreak(int $adminId, int $agentId): array
    {
        $admin = User::find($adminId);
        if (!$admin || !in_array($admin->role, [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR])) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }
        if ($this->outsideTeam($admin, $agentId)) {
            return ['success' => false, 'message' => 'That person is not in your team.'];
        }

        $session = AttendanceSession::active()->forUser($agentId)->latest('id')->first();
        if (!$session) {
            return ['success' => false, 'message' => 'Agent is not currently clocked in.'];
        }

        $activeBreak = $session->getActiveBreak();
        if (!$activeBreak) {
            return ['success' => false, 'message' => 'Agent is not currently on a break.'];
        }

        try {
            $now = date('Y-m-d H:i:s');
            $duration = max(1, (int) round((strtotime($now) - strtotime($activeBreak->break_start)) / 60));

            $activeBreak->update(['break_end' => $now, 'duration_mins' => $duration]);

            $totalBreakMins = (int) AttendanceBreak::where('session_id', $session->id)
                ->whereNotNull('break_end')->sum('duration_mins');
            $session->update(['total_break_mins' => $totalBreakMins]);

            Capsule::table('activity_log')->insert([
                'user_id'     => $adminId,
                'action'      => 'admin_force_end_break',
                'entity_type' => 'attendance_breaks',
                'entity_id'   => $activeBreak->id,
                'details'     => json_encode(['agent_id' => $agentId, 'break_type' => $activeBreak->break_type, 'duration_mins' => $duration]),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'created_at'  => $now,
            ]);

            $this->bustStateCache($agentId);
            $agent = User::find($agentId);
            return ['success' => true, 'message' => "Break ended for {$agent?->name} ({$duration} mins)."];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::adminForceEndBreak] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while ending the break.'];
        }
    }

    /**
     * P1 #6 — Get remaining break counts for a session.
     */

    public function getBreaksRemaining(?AttendanceSession $session): array
    {
        if (!$session) {
            return ['lunch' => AttendanceBreak::MAX_LUNCH_BREAKS, 'short' => AttendanceBreak::MAX_SHORT_BREAKS, 'washroom' => 'unlimited'];
        }

        $lunchUsed = AttendanceBreak::where('session_id', $session->id)
            ->where('break_type', AttendanceBreak::TYPE_LUNCH)->count();
        $shortUsed = AttendanceBreak::where('session_id', $session->id)
            ->where('break_type', AttendanceBreak::TYPE_SHORT)->count();

        return [
            'lunch'    => max(0, AttendanceBreak::MAX_LUNCH_BREAKS - $lunchUsed),
            'short'    => max(0, AttendanceBreak::MAX_SHORT_BREAKS - $shortUsed),
            'washroom' => 'unlimited',
        ];
    }

    /**
     * P1 #4 — Get agent's attendance history.
     */
    public function getAgentHistory(int $userId, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        // Defaults: last 7 days
        $dateFrom = $dateFrom ?? date('Y-m-d', strtotime('-6 days'));
        $dateTo   = $dateTo   ?? date('Y-m-d');

        $sessions = AttendanceSession::forUser($userId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date', 'desc')
            ->with('breaks')
            ->get();

        // Load flagged abuse reasons from activity_log keyed by break_id
        $allBreakIds = $sessions->flatMap(fn($s) => $s->breaks->pluck('id'))->filter()->values();
        $abuseLogMap = [];
        if ($allBreakIds->isNotEmpty()) {
            $logs = Capsule::table('activity_log')
                ->where('action', 'break_abuse_detected')
                ->where('entity_type', 'attendance_breaks')
                ->whereIn('entity_id', $allBreakIds->toArray())
                ->get()
                ->keyBy('entity_id');
            foreach ($logs as $breakId => $log) {
                $details = json_decode($log->details, true);
                $abuseLogMap[$breakId] = $details['reasons'] ?? [];
            }
        }

        $summary = [
            'total_sessions'    => $sessions->count(),
            'total_work_mins'   => $sessions->sum('total_work_mins'),
            'total_break_mins'  => $sessions->sum('total_break_mins'),
            'total_late_mins'   => $sessions->sum('late_minutes'),
            'late_count'        => $sessions->where('late_minutes', '>', 0)->count(),
            'flagged_breaks'    => 0,
        ];

        foreach ($sessions as $s) {
            $summary['flagged_breaks'] += $s->breaks->where('flagged', 1)->count();
        }

        return [
            'sessions'      => $sessions,
            'summary'       => $summary,
            'abuse_log_map' => $abuseLogMap,
            'date_from'     => $dateFrom,
            'date_to'       => $dateTo,
        ];
    }

    /**
     * P2 #12 — Get historical attendance data for admin panel.
     */
    /**
     * @param  string     $date
     * @param  int|null   $agentId   Optional single-agent filter (from the UI)
     * @param  array|null $agentIds  Optional hard scope — when non-null the result
     *                               is restricted to these user ids regardless of
     *                               $agentId. Used to keep managers/supervisors
     *                               inside their own team (see AttendanceController).
     */
    public function getHistoricalData(string $date, ?int $agentId = null, ?array $agentIds = null): array
    {
        $query = AttendanceSession::forDate($date)
            ->with(['breaks', 'user'])
            ->orderBy('clock_in', 'asc');

        if ($agentIds !== null) {
            $query->whereIn('user_id', count($agentIds) ? $agentIds : [-1]);
        }

        if ($agentId) {
            $query->forUser($agentId);
        }

        return $query->get()->toArray();
    }

    /**
     * Get full monthly attendance report for admin view.
     * Period: 1st to last day of the given month.
     *
     * @param  string     $yearMonth  Format: 'YYYY-MM'
     * @param  array|null $agentIds   Optional scope (for supervisor)
     * @return array
     */
    public function getMonthlyReport(string $yearMonth, ?array $agentIds = null): array
    {
        [$year, $month] = explode('-', $yearMonth);
        $daysInMonth    = (int) date('t', mktime(0, 0, 0, (int)$month, 1, (int)$year));
        $dateFrom       = "{$year}-{$month}-01";
        $dateTo         = sprintf('%s-%s-%02d', $year, $month, $daysInMonth);

        // All active agents (optionally scoped)
        $agentQuery = User::whereIn('role', [User::ROLE_AGENT, User::ROLE_MANAGER, User::ROLE_SUPERVISOR, User::ROLE_CSA])
            ->where('status', User::STATUS_ACTIVE)
            ->whereNull('deleted_at')
            ->orderBy('name');

        if ($agentIds !== null) {
            $agentQuery->whereIn('id', $agentIds);
        }
        $agents = $agentQuery->get();

        // All sessions in the period with breaks
        $sessions = AttendanceSession::whereBetween('date', [$dateFrom, $dateTo])
            ->with('breaks')
            ->get();

        // Build map: [agent_id][date] => session
        //
        // An agent can legitimately have MORE THAN ONE session on a date (a shift
        // edit auto-unlocks the day, an admin re-clocks them in, a split shift).
        // This used to be a bare `$sessionMap[$user_id][$date] = $s`, so the later
        // session silently overwrote the earlier one and its hours vanished — JSR
        // alone was understated by 91.7 hours in July, and PAYROLL READS THESE
        // FIGURES. Same-day sessions are now collapsed into one representative row
        // whose totals cover the whole day, which keeps the calendar grid at one
        // cell per date while making the numbers complete.
        //
        // The collapsed model is mutated IN MEMORY ONLY (never ->save()d) — it is a
        // display/aggregation vehicle, not a record to persist.
        $grouped = [];
        foreach ($sessions as $s) {
            $grouped[$s->user_id][$s->date][] = $s;
        }

        $sessionMap = [];
        foreach ($grouped as $uid => $byDate) {
            foreach ($byDate as $date => $daySessions) {
                if (count($daySessions) === 1) {
                    $sessionMap[$uid][$date] = $daySessions[0];
                    continue;
                }

                // Earliest clock-in first: that session carries the day's real
                // lateness (you arrive late once, not once per session).
                usort($daySessions, fn($a, $b) => strcmp((string) $a->clock_in, (string) $b->clock_in));

                $merged = $daySessions[0];
                $breaks = $merged->breaks;
                $work   = 0;
                $break  = 0;

                foreach ($daySessions as $i => $ds) {
                    $work  += (int) ($ds->total_work_mins ?? 0);
                    $break += (int) ($ds->total_break_mins ?? 0);
                    if ($i > 0) {
                        $breaks = $breaks->concat($ds->breaks);
                    }
                }

                $merged->total_work_mins  = $work;
                $merged->total_break_mins = $break;
                // late_minutes deliberately left as the earliest session's value.
                $merged->setRelation('breaks', $breaks);

                $sessionMap[$uid][$date] = $merged;
            }
        }

        // Build all calendar dates
        $dates = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dates[] = sprintf('%s-%s-%02d', $year, $month, $d);
        }

        // How many days of this month have actually happened yet (see days_absent).
        $today = date('Y-m-d');
        if ($dateFrom > $today) {
            $elapsedDays = 0;                       // month entirely in the future
        } elseif ($dateTo >= $today) {
            $elapsedDays = (int) date('j');         // current month → days so far
        } else {
            $elapsedDays = $daysInMonth;            // fully elapsed month
        }

        // Build per-agent summary
        $summary = [];
        foreach ($agents as $agent) {
            $agentSessions = $sessionMap[$agent->id] ?? [];
            $workMins      = 0;
            $breakMins     = 0;
            $lateMins      = 0;
            $daysPresent   = 0;
            $flaggedCount  = 0;
            $lateCount     = 0;

            foreach ($agentSessions as $s) {
                $workMins    += $s->total_work_mins ?? 0;
                $breakMins   += $s->total_break_mins ?? 0;
                $lateMins    += $s->late_minutes ?? 0;
                $daysPresent++;
                if (($s->late_minutes ?? 0) > 0) $lateCount++;
                foreach ($s->breaks as $b) {
                    if ($b->flagged) $flaggedCount++;
                }
            }

            // days_absent counted every remaining day of the month as an absence,
            // so on the 5th of a 31-day month every agent showed 26 days absent in
            // the payroll CSV. Only count days that have actually elapsed.
            // (Refinement still open: days the agent was not rostered at all should
            // not count as absent either — that needs the shift_schedules join.)
            $summary[$agent->id] = [
                'work_mins'    => $workMins,
                'break_mins'   => $breakMins,
                'late_mins'    => $lateMins,
                'days_present' => $daysPresent,
                'days_absent'  => max(0, $elapsedDays - $daysPresent),
                'late_count'   => $lateCount,
                'flagged_count'=> $flaggedCount,
            ];
        }

        return [
            'agents'        => $agents,
            'dates'         => $dates,
            'session_map'   => $sessionMap,
            'summary'       => $summary,
            'year_month'    => $yearMonth,
            'date_from'     => $dateFrom,
            'date_to'       => $dateTo,
            'days_in_month' => $daysInMonth,
        ];
    }

    // =========================================================================
    // ADMIN: Get Live Board Data (Section 1.9)
    // =========================================================================

    /**
     * Get live attendance status for agents (admin/manager: all, supervisor: scoped by agentIds).
     *
     * @param  array|null $agentIds  Optional list of user IDs to restrict to (for supervisor scoping)
     * @return array ['in' => [], 'on_break' => [], 'absent' => [], 'pending_override' => []]
     */
    public function getLiveBoardData(?array $agentIds = null): array
    {
        $today = date('Y-m-d');

        // Build agent query: all active non-deleted agents (optionally scoped to team)
        $agentQuery = User::whereIn('role', [User::ROLE_AGENT, User::ROLE_MANAGER, User::ROLE_SUPERVISOR, User::ROLE_CSA])
            ->where('status', User::STATUS_ACTIVE)
            ->whereNull('deleted_at')
            ->orderBy('name');

        if ($agentIds !== null) {
            $agentQuery->whereIn('id', $agentIds);
        }

        $allAgents = $agentQuery->get();
        // keyBy would silently drop the active session if a completed one had a lower index.
        // Instead: group by user_id, then prioritise: active > completed > auto_closed.
        // Fetch sessions for today OR any session that is currently still active (e.g. forgot to checkout yesterday)
        $todaySessionsRaw = AttendanceSession::where(function($q) use ($today) {
                $q->where('date', $today)
                  ->orWhere('status', AttendanceSession::STATUS_ACTIVE);
            })
            // createdBy is eager-loaded so the live board can name whoever opened
            // a session on an agent's behalf without an N+1. Harmless before the
            // 2026_08_03 migration: the FK is simply absent, so no query is issued.
            ->with(['breaks', 'user', 'createdBy'])
            ->orderBy('id', 'asc') // oldest first so active (created later) overwrites completed
            ->get();

        // Build a map: user_id => best session (active beats completed)
        $sessionMap = [];
        foreach ($todaySessionsRaw as $s) {
            $uid = $s->user_id;
            if (!isset($sessionMap[$uid])) {
                $sessionMap[$uid] = $s;
            } elseif ($s->status === AttendanceSession::STATUS_ACTIVE) {
                // An active session always replaces a completed one in the map
                $sessionMap[$uid] = $s;
            }
        }

        // B2 FIX: Added 'completed' bucket so finished agents don't vanish from the board.
        $board = [
            'in'               => [],
            'on_break'         => [],
            'completed'        => [], // Agents who finished their shift today
            'absent'           => [],
            'pending_override' => [],
        ];

        foreach ($allAgents as $agent) {
            $session = $sessionMap[$agent->id] ?? null;

            if (!$session) {
                // No session today — check if they're waiting for an override
                $hasOverride = AttendanceOverride::where('agent_id', $agent->id)
                    ->where('shift_date', $today)->exists();
                $failedAttempt = Capsule::table('activity_log')
                    ->where('user_id', $agent->id)
                    ->where('action', 'clock_in_blocked')
                    ->where('created_at', '>=', $today . ' 00:00:00')
                    ->exists();

                if ($failedAttempt && !$hasOverride) {
                    $board['pending_override'][] = $agent;
                } else {
                    $board['absent'][] = $agent;
                }
                continue;
            }

            if ($session->status === AttendanceSession::STATUS_ACTIVE) {
                $activeBreak = $session->getActiveBreak();
                if ($activeBreak) {
                    $board['on_break'][] = [
                        'agent'   => $agent,
                        'session' => $session,
                        'break'   => $activeBreak,
                    ];
                } else {
                    $board['in'][] = [
                        'agent'   => $agent,
                        'session' => $session,
                    ];
                }
            } else {
                // Completed or auto_closed — show in 'Completed Today' section
                $board['completed'][] = [
                    'agent'   => $agent,
                    'session' => $session,
                ];
            }
        }

        return $board;
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Create a new attendance session record in the database.
     */
    /** Cached per-process: has the clock-in-source migration been applied here? */
    private static ?bool $hasSourceCols = null;

    /**
     * Whether attendance_sessions carries created_via / created_by_user_id yet.
     * Checked once per process and cached, so this costs at most one query.
     * Returns false on any error — the caller then simply omits the columns.
     */
    private static function hasClockInSourceColumns(): bool
    {
        if (self::$hasSourceCols === null) {
            try {
                self::$hasSourceCols = Capsule::schema()->hasColumn('attendance_sessions', 'created_via');
            } catch (\Throwable $e) {
                self::$hasSourceCols = false;
            }
        }
        return self::$hasSourceCols;
    }

    /**
     * @param string   $via       AttendanceSession::VIA_SELF | VIA_ADMIN. Defaults to
     *                            self so the existing agent clock-in call sites are
     *                            unchanged; only adminClockIn() passes VIA_ADMIN.
     * @param int|null $byUserId  The admin/manager who opened it, when $via is admin.
     */
    private function createSession(
        int $userId,
        string $schedStart,
        string $schedEnd,
        int $lateMins,
        string $ip,
        string $ua,
        string $via = AttendanceSession::VIA_SELF,
        ?int $byUserId = null,
        ?string $reason = null
    ): array {
        try {
            // P1 #24 — Wrap in explicit transaction so SELECT FOR UPDATE actually acquires a row lock
            $session = Capsule::connection()->transaction(function () use ($userId, $schedStart, $schedEnd, $lateMins, $ip, $ua, $via, $byUserId, $reason) {
                // Check for existing active session under lock — prevents race on rapid double-click
                $locked = Capsule::connection()->select(
                    'SELECT id FROM attendance_sessions WHERE user_id = ? AND status = ? FOR UPDATE',
                    [$userId, AttendanceSession::STATUS_ACTIVE]
                );
                if (!empty($locked)) {
                    throw new \RuntimeException('already_active');
                }

                $attrs = [
                    'user_id'         => $userId,
                    'clock_in'        => date('Y-m-d H:i:s'),
                    'scheduled_start' => $schedStart,
                    'scheduled_end'   => $schedEnd,
                    'late_minutes'    => $lateMins,
                    'status'          => AttendanceSession::STATUS_ACTIVE,
                    'ip_address'      => $ip,
                    'user_agent'      => $ua,
                    'date'            => date('Y-m-d'),
                ];

                // Only set the source columns once the 2026_08_03 migration has
                // run. Without this guard, deploying the code ahead of the
                // migration would make every clock-in fail on an unknown column.
                if (self::hasClockInSourceColumns()) {
                    $attrs['created_via']        = $via;
                    $attrs['created_by_user_id'] = $byUserId;
                    $attrs['created_reason']     = $reason;
                }

                $sess = AttendanceSession::create($attrs);

                // Log inside transaction — rolls back with the session if DB fails
                Capsule::table('activity_log')->insert([
                    'user_id'     => $userId,
                    'action'      => 'clock_in',
                    'entity_type' => 'attendance_sessions',
                    'entity_id'   => $sess->id,
                    'details'     => json_encode([
                        'late_minutes'    => $lateMins,
                        'scheduled_start' => $schedStart,
                        'created_via'     => $via,
                        'created_by'      => $byUserId,
                    ]),
                    'ip_address'  => $ip,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);

                return $sess;
            });

            $this->bustStateCache($userId);

            $msg = $lateMins > 0
                ? "Clocked in ({$lateMins} minutes late)."
                : "Clocked in successfully.";

            return ['success' => true, 'message' => $msg, 'session' => $session];

        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'already_active') {
                return ['success' => false, 'message' => 'You already have an active clock-in session.', 'blocked_reason' => 'already_active'];
            }
            error_log("[AttendanceService::createSession] Runtime error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred during clock-in.'];
        } catch (\Throwable $e) {
            error_log("[AttendanceService::createSession] Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred during clock-in.'];
        }
    }

    /**
     * Log a failed clock-in attempt (for admin override queue).
     */
    private function logFailedAttempt(int $userId, string $date, int $lateMins, string $ip): void
    {
        try {
            Capsule::table('activity_log')->insert([
                'user_id'     => $userId,
                'action'      => 'clock_in_blocked',
                'entity_type' => 'attendance_sessions',
                'entity_id'   => null,
                'details'     => json_encode(['date' => $date, 'late_minutes' => $lateMins, 'reason' => 'exceeded_grace_period']),
                'ip_address'  => $ip,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log("[AttendanceService::logFailedAttempt] Error: " . $e->getMessage());
        }
    }

    /**
     * Cache the current state in PHP session.
     */
    private function cacheState(int $userId, array $state): void
    {
        $_SESSION["att_state_{$userId}"] = $state;
        $_SESSION["att_state_ts_{$userId}"] = time();
    }

    /**
     * Bust the state cache to force a fresh DB query on next call.
     */
    private function bustStateCache(int $userId): void
    {
        unset($_SESSION["att_state_{$userId}"], $_SESSION["att_state_ts_{$userId}"]);
    }
}
