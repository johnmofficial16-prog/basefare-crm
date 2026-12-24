<?php

use Slim\App;
use App\Controllers\AuthController;
use App\Controllers\ShiftController;
use App\Controllers\AttendanceController;
use App\Controllers\DashboardController;
use App\Controllers\AcceptanceController;
use App\Controllers\TransactionController;
use App\Controllers\UserController;
use App\Controllers\ETicketController;
use App\Controllers\CustomerEmailController;
use App\Controllers\InvoiceController;
use App\Controllers\AnalyticsController;
use App\Controllers\ChargebackController;
use App\Controllers\ReminderController;
use App\Controllers\CabController;
use App\Controllers\CabVendorController;
use App\Controllers\RideController;
use App\Controllers\DriverController;
use App\Controllers\CallLogController;
use App\Controllers\KraController;
use App\Controllers\ChatController;
use App\Controllers\NoteController;
use App\Controllers\ThemeController;
use App\Controllers\NotificationController;
use App\Controllers\AdminController;
use App\Controllers\FareTermsController;
use App\Controllers\MobileAdminController;
use App\Controllers\SimpleViewController;
use App\Controllers\LetterController;
use App\Controllers\PayrollController;
use App\Controllers\VoucherController;
use App\Controllers\PerformanceController;
use App\Controllers\StaffSurveyController;
use App\Controllers\HrLinkController;
use App\Middleware\AuthMiddleware;
use App\Middleware\IpRestrictionMiddleware;
use App\Middleware\AttendanceGateMiddleware;
use App\Models\User;

// ==========================================================================
// Auth routes (public — no middleware)
// ==========================================================================
$app->get('/login', [AuthController::class, 'showLogin']);
$app->post('/login', [AuthController::class, 'processLogin']);
$app->get('/logout', [AuthController::class, 'logout']);

// ==========================================================================
// Live Scoreboard routes (public — no middleware, PIN protected)
// ==========================================================================
$app->get('/liveboard/score', [\App\Controllers\LiveBoardController::class, 'page']);
$app->post('/liveboard/score/auth', [\App\Controllers\LiveBoardController::class, 'auth']);
$app->get('/api/liveboard/feed', [\App\Controllers\LiveBoardController::class, 'feed']);

// ==========================================================================
// Client error beacon (public — pre-auth pages must report too; CSRF-exempt
// in CsrfMiddleware; rate-limited + length-capped in the controller)
// ==========================================================================
$app->post('/api/client-error', [\App\Controllers\ClientErrorController::class, 'report']);

// NOTE: an unauthenticated GET /api/test-shift debug route lived here. It sat
// outside every middleware group and leaked live transaction volume plus the
// 10 most recent transaction IDs to anonymous callers. Removed 2026-07-27.
// The CLI equivalent (scratch/test_shift.php) covers the same debugging need.

// ==========================================================================
// Attendance routes — require auth but OUTSIDE the AttendanceGate
// ==========================================================================
$app->group('', function ($group) {
    $group->get('/clock-in', [AttendanceController::class, 'lobbyPage']);
    $group->post('/clock-in', [AttendanceController::class, 'processClockIn']);
    $group->post('/clock-out', [AttendanceController::class, 'clockOut']);
    $group->post('/break/start', [AttendanceController::class, 'startBreak']);
    $group->post('/break/end', [AttendanceController::class, 'endBreak']);
    $group->get('/attendance/status', [AttendanceController::class, 'statusPoll']);
    $group->get('/attendance/waiting', [AttendanceController::class, 'overrideWait']);
    $group->get('/attendance/my', [AttendanceController::class, 'myAttendance']);
})->add(new IpRestrictionMiddleware())->add(new AuthMiddleware());

// Attendance Admin routes (admin + manager + supervisor, outside AttendanceGate)
$app->group('/attendance', function ($group) {
    $group->get('/admin', [AttendanceController::class, 'adminPanel']);
    $group->get('/admin/data', [AttendanceController::class, 'adminBoardData']);
    $group->get('/admin/history', [AttendanceController::class, 'adminHistory']);
    $group->get('/admin/monthly', [AttendanceController::class, 'adminMonthly']);
    $group->get('/admin/monthly/export', [AttendanceController::class, 'exportMonthlyCsv']);
    $group->get('/admin/export',  [AttendanceController::class, 'exportCsv']);    // admin/manager/supervisor
    $group->post('/override', [AttendanceController::class, 'approveOverride']);
    $group->post('/deny', [AttendanceController::class, 'denyOverride']);
    $group->post('/admin/clock-in', [AttendanceController::class, 'adminClockIn']);
    $group->post('/admin/clock-out', [AttendanceController::class, 'adminClockOut']);
    $group->post('/admin/force-end-break', [AttendanceController::class, 'adminForceEndBreak']);
})->add(new IpRestrictionMiddleware())->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR]));

// ==========================================================================
// CRM Core routes — BEHIND the AttendanceGate
// ==========================================================================
$app->group('', function ($group) {
    $group->get('/dashboard', [DashboardController::class, 'index']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// Agent Performance / Scores (admin + manager + supervisor, behind AttendanceGate)
// Team leads analyse agent-wise scores; export is PII-free (enforced in controller).
$app->group('/performance', function ($group) {
    $group->get('',                   [PerformanceController::class, 'index']);        // agents → own day-wise view
    $group->get('/export',            [PerformanceController::class, 'export']);       // team leads/admin only (enforced in controller)
    $group->get('/agent/{id:[0-9]+}', [PerformanceController::class, 'agentDetail']);  // team leads/admin drill-down
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR, User::ROLE_AGENT]));

// Shift Scheduling Routes (admin + manager, behind AttendanceGate). Team leaders don't schedule (22 Oct).
$app->group('/shifts', function ($group) {
    $group->get('/week', [ShiftController::class, 'weekView']);
    $group->post('/week/publish', [ShiftController::class, 'publishWeek']);
    $group->post('/week/approve', [ShiftController::class, 'approvePublish']);  // manager/admin only (enforced in controller)
    $group->post('/cell/update', [ShiftController::class, 'updateCell']);
    $group->post('/cell/delete', [ShiftController::class, 'deleteCell']);
    $group->get('/templates', [ShiftController::class, 'getTemplates']);
    $group->post('/templates', [ShiftController::class, 'saveTemplate']);
    $group->get('/pending-approvals', [ShiftController::class, 'pendingApprovals']); // manager/admin only (enforced in controller)
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER]));

// ==========================================================================
// Admin & User Management (admin only, behind AttendanceGate)
// ==========================================================================
// User Management (admin + manager, behind AttendanceGate)
// Controller enforces rank restrictions: managers cannot touch other managers or admins.
$app->group('/users', function ($group) {
    $group->get('',         [UserController::class, 'index']);
    $group->get('/export', [UserController::class, 'exportCsv']); // admin/manager only
    $group->get('/create', [UserController::class, 'createForm']);
    $group->post('/create', [UserController::class, 'store']);
    $group->get('/{id:[0-9]+}/edit', [UserController::class, 'editForm']);
    $group->post('/{id:[0-9]+}/edit', [UserController::class, 'update']);
    $group->post('/{id:[0-9]+}/toggle-status', [UserController::class, 'toggleStatus']);
    $group->post('/{id:[0-9]+}/reset-password', [UserController::class, 'resetPassword']);
    $group->post('/{id:[0-9]+}/delete', [UserController::class, 'delete']);
    $group->post('/{id:[0-9]+}/left', [UserController::class, 'markLeft']);        // manager, own team only
    $group->post('/{id:[0-9]+}/move', [UserController::class, 'moveWithinTeam']);  // manager, within own team only
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER]));

// Payroll / Salary Slip Maker (admin only)
$app->group('/payroll', function ($group) {
    $group->get('', [PayrollController::class, 'slipMaker']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// ==========================================================================
// Office Cab (admins and managers): which days the cab ran, the cabs and drivers, and the bills.
// ==========================================================================
$app->group('/cabs', function ($group) {
    $group->get('',                                    [CabController::class, 'record']);
    $group->post('/day',                               [CabController::class, 'setDay']);
    $group->post('/days',                              [CabController::class, 'setDays']);
    $group->get('/list',                               [CabController::class, 'cabs']);
    $group->get('/cab/new',                            [CabController::class, 'cabNew']);
    $group->post('/cab/new',                           [CabController::class, 'addCab']);
    $group->get('/cab/{id:[0-9]+}',                    [CabController::class, 'cab']);
    $group->post('/cab/{id:[0-9]+}',                   [CabController::class, 'saveCab']);
    $group->post('/cab/{id:[0-9]+}/plan',              [CabController::class, 'savePlan']);
    $group->post('/cab/{id:[0-9]+}/plan/{plan:[0-9]+}/remove', [CabController::class, 'removePlan']);
    $group->post('/cab/{id:[0-9]+}/driver',            [CabController::class, 'saveDriver']);
    $group->post('/cab/{id:[0-9]+}/driver/{driver:[0-9]+}', [CabController::class, 'saveDriver']);
    $group->post('/cab/{id:[0-9]+}/driver/{driver:[0-9]+}/{action:link|stop|start}', [CabController::class, 'driverAction']);
    $group->post('/cab/{id:[0-9]+}/{action:remove|restore}', [CabController::class, 'cabAction']);
    $group->get('/users',                              [CabController::class, 'users']);
    $group->get('/users/new',                          [CabController::class, 'userForm']);
    $group->post('/users/new',                         [CabController::class, 'saveUser']);
    $group->get('/users/{id:[0-9]+}',                  [CabController::class, 'userForm']);
    $group->post('/users/{id:[0-9]+}',                 [CabController::class, 'saveUser']);
    $group->post('/users/{id:[0-9]+}/delete',          [CabController::class, 'deleteUser']);
    $group->get('/invoices',                           [CabController::class, 'invoices']);
    $group->get('/invoices/new',                       [CabController::class, 'invoiceForm']);
    $group->post('/invoices/preview',                  [CabController::class, 'preview']);       // AJAX
    $group->post('/invoices/new',                      [CabController::class, 'saveInvoice']);   // AJAX
    $group->get('/invoices/{id:[0-9]+}',               [CabController::class, 'invoice']);
    $group->post('/invoices/{id:[0-9]+}/{action:paid|unpaid|cancel}', [CabController::class, 'invoiceAction']);
    $group->post('/company',                           [CabController::class, 'saveCompany']);
    // The vendor, and sign-ins for the cab app at /ride
    $group->get('/vendor',                             [CabVendorController::class, 'page']);
    $group->post('/vendor/save',                       [CabVendorController::class, 'save']);
    $group->post('/vendor/{id:[0-9]+}/{do:send|link|off|on|bank-yes|bank-no}', [CabVendorController::class, 'act']);
    $group->post('/vendor/{id:[0-9]+}/file',           [CabVendorController::class, 'addFile']);
    $group->post('/vendor/charge/{id:[0-9]+}/{do:yes|no}', [CabVendorController::class, 'charge']);
    $group->get('/file/{id:[0-9]+}',                   [CabVendorController::class, 'file']);
    $group->post('/file/{id:[0-9]+}/remove',           [CabVendorController::class, 'removeFile']);
    $group->post('/users/{id:[0-9]+}/{do:send|link|end|ok|ask}', [CabVendorController::class, 'person']);
    $group->post('/users/logins',                      [CabVendorController::class, 'oldPage']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware(\App\Services\CabService::ROLES));

// The cab app for the vendor and the staff who ride. Its own sign-in, outside the CRM login and
// the office network on purpose: they open it on their phones. See RideController.
$app->group('/ride', function ($group) {
    $group->get('',                           [RideController::class, 'app']);
    $group->get('/join/{link:[A-Za-z0-9_-]+}', [RideController::class, 'app']);
    $group->get('/app.webmanifest',           [RideController::class, 'manifest']);
    $group->map(['GET', 'POST'], '/api/{do:[a-z-]+}', [RideController::class, 'api']);
    $group->post('/upload',                   [RideController::class, 'upload']);
    $group->get('/file/{id:[0-9]+}',          [RideController::class, 'file']);
});

// The cab driver's phone app. Outside the CRM login and the office network on purpose:
// the private link is the key, and it opens only that driver's own cab days.
$app->group('/driver/{token:[A-Za-z0-9_-]{16,64}}', function ($group) {
    $group->get('',                  [DriverController::class, 'app']);
    $group->get('/app.webmanifest',  [DriverController::class, 'manifest']);
    $group->get('/data',             [DriverController::class, 'data']);
    $group->map(['GET', 'POST'], '/save', [DriverController::class, 'save']);
});

// ==========================================================================
// AI Buddy — maintenance surface (admin OR users.is_dev; the role list here
// admits any authed user because AuthMiddleware cannot express the dev flag —
// BuddyController::allowed() is the real gate, re-reading is_dev per request)
// ==========================================================================
$app->group('/buddy', function ($group) {
    $group->get('/maintenance',          [\App\Controllers\BuddyController::class, 'maintenancePage']);
    $group->get('/maintenance/digest',   [\App\Controllers\BuddyController::class, 'maintenanceDigest']);
    $group->get('/maintenance/history',  [\App\Controllers\BuddyController::class, 'maintenanceHistory']);
    $group->post('/maintenance/chat',    [\App\Controllers\BuddyController::class, 'maintenanceChat']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// Agent buddy — self-scoped tools, any authed role, agents behind the
// AttendanceGate (buddy is a work tool; admins/managers are gate-exempt).
$app->group('/buddy', function ($group) {
    $group->get('',           [\App\Controllers\BuddyController::class, 'agentPage']);
    $group->get('/boot',      [\App\Controllers\BuddyController::class, 'boot']);
    $group->get('/history',   [\App\Controllers\BuddyController::class, 'agentHistory']);
    // POST, not GET: draining the feed permanently mutates nudge state
    // (pending → delivered → seen), so it must sit behind CsrfMiddleware,
    // which only validates state-changing verbs.
    $group->post('/feed',     [\App\Controllers\BuddyController::class, 'feed']);
    $group->post('/greeting', [\App\Controllers\BuddyController::class, 'agentGreeting']);
    $group->post('/feedback', [\App\Controllers\BuddyController::class, 'feedback']);
    $group->post('/chat',     [\App\Controllers\BuddyController::class, 'agentChat']);
    // Aisha v2 (23 Oct 2026): the Tonight card, quiet mode/voice, "What Aisha
    // knows" with forget, the nudge buttons, a fresh chat, usage events.
    $group->get('/today',            [\App\Controllers\BuddyController::class, 'today']);
    $group->post('/settings',        [\App\Controllers\BuddyController::class, 'settings']);
    $group->get('/memory',           [\App\Controllers\BuddyController::class, 'memory']);
    $group->post('/memory/forget',   [\App\Controllers\BuddyController::class, 'forget']);
    $group->post('/nudge/{id:[0-9]+}/{action:done|snooze|open}', [\App\Controllers\BuddyController::class, 'nudgeAct']);
    $group->post('/new',             [\App\Controllers\BuddyController::class, 'newChat']);
    $group->post('/event',           [\App\Controllers\BuddyController::class, 'event']);
    $group->post('/tts',      [\App\Controllers\BuddyController::class, 'ttsSynthesize']);
    $group->get('/tts/{file}',[\App\Controllers\BuddyController::class, 'ttsAudio']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// Super Buddy (P2) — admin only. Cross-agent tools + the confirm-action
// endpoint, which is the ONLY path that executes a model-proposed action
// (human click; the model cannot reach it).
$app->group('/buddy/admin', function ($group) {
    $group->get('/history',        [\App\Controllers\BuddyController::class, 'adminHistory']);
    $group->post('/greeting',      [\App\Controllers\BuddyController::class, 'adminGreeting']);
    $group->post('/chat',          [\App\Controllers\BuddyController::class, 'adminChat']);
    $group->post('/confirm-action',[\App\Controllers\BuddyController::class, 'adminConfirmAction']);
    $group->post('/cancel-action', [\App\Controllers\BuddyController::class, 'adminCancelAction']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// Letters — Letter of Intent maker (admin only)
$app->group('/letters', function ($group) {
    $group->get('', [LetterController::class, 'loiMaker']);
    $group->get('/loi', [LetterController::class, 'loiMaker']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// Travel Vouchers (admin; managers and team leaders make their own and see their team's; only admins delete)
$app->group('/vouchers', function ($group) {
    $group->get('', [VoucherController::class, 'index']);
    $group->get('/maker', [VoucherController::class, 'maker']);
    $group->post('', [VoucherController::class, 'store']);
    $group->get('/{id}', [VoucherController::class, 'show']);
    $group->delete('/{id}', [VoucherController::class, 'destroy']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_SUPERVISOR]));

// ==========================================================================
// Centre Analytics (admin only, behind AttendanceGate)
// Per-centre performance + marketing ROI dashboards + AI insights.
// ==========================================================================
$app->group('/analytics', function ($group) {
    $group->get('',                            [AnalyticsController::class, 'index']);
    $group->get('/settings',                   [AnalyticsController::class, 'settings']);
    $group->post('/settings',                  [AnalyticsController::class, 'saveSettings']);
    $group->post('/spend',                     [AnalyticsController::class, 'spendStore']);
    $group->post('/spend/{id:[0-9]+}/delete',  [AnalyticsController::class, 'spendDelete']);
    $group->post('/ai',                        [AnalyticsController::class, 'aiAnalyze']);   // AJAX — PII-free aggregates
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// ==========================================================================
// Chargebacks & Refunds (admin only, behind AttendanceGate)
// Manually-entered chargeback/refund events, bifurcated per centre.
// ==========================================================================
$app->group('/chargebacks', function ($group) {
    $group->get('',                           [ChargebackController::class, 'index']);
    $group->post('',                          [ChargebackController::class, 'store']);          // AJAX add
    $group->post('/{id:[0-9]+}/update',       [ChargebackController::class, 'update']);         // AJAX edit
    $group->post('/{id:[0-9]+}/delete',       [ChargebackController::class, 'delete']);         // AJAX delete
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

$app->group('/admin', function ($group) {
    $group->get('/settings', [AdminController::class, 'settings']);
    $group->post('/settings', [AdminController::class, 'saveSettings']);
    $group->get('/ip-whitelist', [AdminController::class, 'ipWhitelist']);
    $group->post('/ip-whitelist', [AdminController::class, 'addIpWhitelist']);
    $group->post('/ip-whitelist/toggle', [AdminController::class, 'toggleIpWhitelist']);
    $group->post('/ip-whitelist/{id:[0-9]+}/delete', [AdminController::class, 'deleteIpWhitelist']);
    $group->get('/activity-log', [AdminController::class, 'activityLog']);
    $group->get('/error-console', [AdminController::class, 'errorConsole']);
    $group->post('/error-console/clear', [AdminController::class, 'clearErrorLog']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// Fare Terms wording + cabin defaults — managers and admins (agents only pick
// a fare type and fill blanks on the forms).
$app->group('/admin/fare-terms', function ($group) {
    $group->get('', [FareTermsController::class, 'index']);
    $group->post('/cabin-map', [FareTermsController::class, 'saveCabinMap']);
    $group->post('/template/{slug:[a-z_]+}', [FareTermsController::class, 'saveTemplate']);
    $group->post('/template/{slug:[a-z_]+}/reset', [FareTermsController::class, 'resetTemplate']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN, User::ROLE_MANAGER]));

// ==========================================================================
// Mobile Admin Quick Panel (admin ONLY, NO AttendanceGate — so admin
// can approve clock-ins without being clocked in themselves)
// ==========================================================================
$app->group('/admin/mobile', function ($group) {
    $group->get('', [MobileAdminController::class, 'page']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// ==========================================================================
// Simple view — simplified admin interface (admin ONLY, no AttendanceGate).
// Same powers as the full CRM; JSON actions reuse the same services.
// ==========================================================================
$app->group('/simple', function ($group) {
    $group->get('',            [SimpleViewController::class, 'home']);
    $group->get('/approvals',  [SimpleViewController::class, 'approvals']);
    $group->get('/team',       [SimpleViewController::class, 'team']);
    $group->get('/sales',      [SimpleViewController::class, 'sales']);
    $group->get('/reports',    [SimpleViewController::class, 'reports']);
    $group->post('/mode',      [SimpleViewController::class, 'mode']);
    $group->post('/api/booking/{id:[0-9]+}/approve',                   [SimpleViewController::class, 'approveBooking']);
    $group->post('/api/email/{id:[0-9]+}/{action:approve|reject}',     [SimpleViewController::class, 'email']);
    $group->post('/api/invoice/{id:[0-9]+}/{action:approve|reject}',   [SimpleViewController::class, 'invoice']);
    $group->post('/api/team/add',                                      [SimpleViewController::class, 'addPerson']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

$app->group('/api/admin/mobile', function ($group) {
    $group->get('/data',         [MobileAdminController::class, 'dashboardData']);
    $group->get('/transactions', [MobileAdminController::class, 'transactionsData']);
    $group->get('/actions',      [MobileAdminController::class, 'actionsData']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// ==========================================================================
// Acceptance Module — Agent-facing (behind Auth + AttendanceGate)
// ==========================================================================
$app->group('/acceptance', function ($group) {
    $group->get('',              [AcceptanceController::class, 'index']);
    $group->get('/export',       [AcceptanceController::class, 'exportCsv']);   // admin/manager only — enforced in controller
    $group->get('/create',       [AcceptanceController::class, 'createForm']);  // ?from_preauth=ID for promotion
    $group->post('/create',      [AcceptanceController::class, 'store']);
    $group->get('/{id:[0-9]+}',  [AcceptanceController::class, 'view']);
    $group->get('/{id:[0-9]+}/receipt', [AcceptanceController::class, 'receipt']);
    $group->post('/{id:[0-9]+}/resend',  [AcceptanceController::class, 'resend']);
    $group->post('/{id:[0-9]+}/cancel',  [AcceptanceController::class, 'cancel']);
    $group->post('/{id:[0-9]+}/note',    [AcceptanceController::class, 'addNote']);
    $group->get('/{id:[0-9]+}/download/{type}', [AcceptanceController::class, 'downloadEvidence']);
    $group->post('/{id:[0-9]+}/reveal-cc', [AcceptanceController::class, 'revealCC']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// WAF probe — records the SHAPE of a transaction submission (never its values)
// just before the form POSTs, so a WAF 403 that never reaches PHP can still be
// diagnosed. Deliberately on /api/* so it does not share the blocked path.
$app->post('/api/txn-probe', [TransactionController::class, 'probe'])
    ->add(new AuthMiddleware());

// ==========================================================================
// Transaction Recorder — Agent-facing (behind Auth + AttendanceGate)
// ==========================================================================
$app->group('/transactions', function ($group) {
    // List & Create
    $group->get('',                          [TransactionController::class, 'index']);
    $group->get('/export',                   [TransactionController::class, 'exportCsv']);   // admin/manager only — enforced in controller
    $group->get('/create',                   [TransactionController::class, 'createForm']);
    $group->post('/create',                  [TransactionController::class, 'store']);

    // AJAX endpoints
    $group->get('/autofill-options',         [TransactionController::class, 'autofillOptions']);
    $group->get('/acceptance-data/{id:[0-9]+}', [TransactionController::class, 'acceptanceData']);
    $group->post('/reveal-card',             [TransactionController::class, 'revealCard']);

    // Single transaction actions
    $group->get('/{id:[0-9]+}',              [TransactionController::class, 'view']);
    $group->get('/{id:[0-9]+}/proof',        [TransactionController::class, 'viewProof']);
    $group->get('/{id:[0-9]+}/edit',         [TransactionController::class, 'editForm']);
    $group->post('/{id:[0-9]+}/edit',        [TransactionController::class, 'update']);

    // Approve — manager + supervisor (supervisor scoped to own team, enforced in controller)
    $group->post('/{id:[0-9]+}/approve', [TransactionController::class, 'approve']);

    // Void — manager + admin only (enforced in controller)
    $group->post('/{id:[0-9]+}/void',    [TransactionController::class, 'void']);

    // Refund — admin only (enforced in controller). Keeps the sale; reduces Net MCO.
    $group->post('/{id:[0-9]+}/refund',  [TransactionController::class, 'refund']);

    // Dispute & Gateway — admin/manager only (enforced in controller)
    $group->post('/{id:[0-9]+}/dispute', [TransactionController::class, 'updateDispute']);
    $group->post('/{id:[0-9]+}/gateway', [TransactionController::class, 'updateGateway']);

    // Add note — all authenticated users
    $group->post('/{id:[0-9]+}/note',    [TransactionController::class, 'addNote']);

    // Booking reminders — admin/manager only (enforced in controller)
    $group->post('/{id:[0-9]+}/reminders', [ReminderController::class, 'store']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Booking Reminders — management page + cancel (admin/manager only)
// ==========================================================================
$app->group('/reminders', function ($group) {
    $group->get('',                      [ReminderController::class, 'index']);
    $group->post('/{id:[0-9]+}/cancel',  [ReminderController::class, 'cancel']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Messages — staff write to each other inside the CRM (CRM users only).
// Admins read every conversation at /messages/all (read-only, each open logged).
// ==========================================================================
$app->group('', function ($group) {
    $group->get('/messages',                         [ChatController::class, 'index']);
    $group->post('/messages',                        [ChatController::class, 'create']);
    $group->post('/messages/broadcast',              [ChatController::class, 'broadcast']);
    $group->post('/messages/{id:[0-9]+}/reply',      [ChatController::class, 'reply']);
    $group->get('/messages/{id:[0-9]+}/poll',        [ChatController::class, 'poll']);
    $group->get('/messages/file/{id:[0-9]+}',        [ChatController::class, 'file']);
    $group->get('/messages/all',                     [ChatController::class, 'all']);
    $group->get('/messages/all/{id:[0-9]+}',         [ChatController::class, 'allThread']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Choose your own password after someone else reset it (security audit
// 26 Oct 2026). AuthMiddleware sends every other page here until it's done.
// ==========================================================================
// Developer home + view switcher (users.is_dev). DevController 404s for anyone
// else; no IpRestrictionMiddleware (the dev account has no office-network limit).
$app->get('/dev', [\App\Controllers\DevController::class, 'index'])->add(new AuthMiddleware());
$app->post('/dev/view', [\App\Controllers\DevController::class, 'switchView'])->add(new AuthMiddleware());

// Admin sign-in, second step (app code). Before sign-in completes, so no AuthMiddleware:
// TwoStepController only acts on the session the password step left behind.
$app->get('/login/two-step', [\App\Controllers\TwoStepController::class, 'show']);
$app->post('/login/two-step', [\App\Controllers\TwoStepController::class, 'verify']);
$app->get('/account/backup-codes', [\App\Controllers\TwoStepController::class, 'backupCodes'])
    ->add(new AuthMiddleware());

$app->get('/account/password', [\App\Controllers\AccountController::class, 'passwordForm'])
    ->add(new AuthMiddleware());
$app->post('/account/password', [\App\Controllers\AccountController::class, 'savePassword'])
    ->add(new AuthMiddleware());

// ==========================================================================
// Theme — each person's own dark-mode switch (sidebar footer).
// ==========================================================================
$app->post('/theme', [ThemeController::class, 'save'])
    ->add(new IpRestrictionMiddleware())
    ->add(new AuthMiddleware());

// ==========================================================================
// Notepad — each user's own notes (slide-in panel on every page). Private to the writer.
// ==========================================================================
$app->group('/api/notes', function ($group) {
    $group->get('',                           [NoteController::class, 'index']);
    $group->post('',                          [NoteController::class, 'create']);
    $group->get('/{id:[0-9]+}',               [NoteController::class, 'show']);
    $group->post('/{id:[0-9]+}',              [NoteController::class, 'save']);
    $group->post('/{id:[0-9]+}/delete',       [NoteController::class, 'delete']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Call Logs — agents log every customer call; team leads monitor.
// Role rules (own-only edits, lead-only team page, admin-only delete/settings)
// are enforced in CallLogController.
// ==========================================================================
$app->group('', function ($group) {
    $group->get('/call-logs',                              [CallLogController::class, 'myPage']);
    $group->post('/call-logs',                             [CallLogController::class, 'store']);
    $group->post('/call-logs/{id:[0-9]+}/update',          [CallLogController::class, 'update']);
    $group->post('/call-logs/{id:[0-9]+}/follow-up-done',  [CallLogController::class, 'followUpDone']);
    $group->post('/call-logs/{id:[0-9]+}/delete',          [CallLogController::class, 'delete']);
    $group->get('/api/call-logs/lookup',                   [CallLogController::class, 'lookup']);
    $group->get('/call-logs/team',                         [CallLogController::class, 'teamPage']);
    $group->get('/call-logs/export',                       [CallLogController::class, 'export']);
    $group->post('/call-logs/settings',                    [CallLogController::class, 'saveSettings']);
    // My KRA — own targets, progress and incentive (rules set in Trio HR).
    $group->get('/kra',                                    [KraController::class, 'page']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// In-app Notifications (bell) — all authenticated users, outside the gate so
// the bell polls from every page (including attendance/clock-in surfaces).
// ==========================================================================
$app->group('', function ($group) {
    $group->get('/api/notifications',              [NotificationController::class, 'feed']);
    $group->get('/notifications',                  [NotificationController::class, 'index']);
    $group->post('/notifications/{id:[0-9]+}/read',[NotificationController::class, 'markRead']);
    $group->post('/notifications/read-all',        [NotificationController::class, 'markAllRead']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Staff survey — staff answer it in a pop-up (partials/staff_survey.php);
// admins read it. Outside the attendance gate so an answer is never lost to a
// clock-out mid-survey. Role rules are enforced in StaffSurveyController.
// ==========================================================================
$app->group('', function ($group) {
    $group->post('/survey',                [StaffSurveyController::class, 'submit']);
    $group->post('/survey/skip',           [StaffSurveyController::class, 'skip']);
    $group->post('/survey/more',           [StaffSurveyController::class, 'more']);
    $group->post('/survey/more/skip',      [StaffSurveyController::class, 'moreSkip']);
})
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// Trio HR — "Trio HR" in the sidebar: staff arrive signed in (signed one-time
// link), admins at the HR sign-in. No attendance gate: it works before clock-in.
$app->get('/hr', [HrLinkController::class, 'open'])
    ->add(new IpRestrictionMiddleware())
    ->add(new AuthMiddleware());

$app->group('/admin/survey', function ($group) {
    $group->get('',        [StaffSurveyController::class, 'index']);
    $group->get('/export', [StaffSurveyController::class, 'export']);
    $group->get('/person/{id:[0-9]+}', [StaffSurveyController::class, 'person']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware([User::ROLE_ADMIN]));

// ==========================================================================
// Customer Emails — AI-drafted, two-way (behind Auth + AttendanceGate)
// Agents draft (AI) → team leader, manager or admin approves → SMTP send. Replies pulled via IMAP.
// ==========================================================================
$app->group('/emails', function ($group) {
    $group->get('',                              [CustomerEmailController::class, 'index']);
    $group->get('/compose',                      [CustomerEmailController::class, 'composeForm']);
    $group->get('/booking-options',              [CustomerEmailController::class, 'bookingOptions']); // AJAX grounding picker
    $group->get('/itinerary/{id:[0-9]+}',        [CustomerEmailController::class, 'itinerary']);      // AJAX itinerary table from booking
    $group->post('/draft',                       [CustomerEmailController::class, 'draft']);          // AJAX → AI
    $group->post('/compose',                     [CustomerEmailController::class, 'store']);
    $group->get('/attachment/{id:[0-9]+}',       [CustomerEmailController::class, 'attachment']);     // access-checked file download
    $group->get('/approvals',                    [CustomerEmailController::class, 'approvals']);      // admin; manager + team leader: own team
    $group->post('/message/{mid:[0-9]+}/approve',[CustomerEmailController::class, 'approve']);        // same, never their own
    $group->post('/message/{mid:[0-9]+}/reject', [CustomerEmailController::class, 'reject']);
    $group->get('/{id:[0-9]+}',                  [CustomerEmailController::class, 'view']);
    $group->post('/{id:[0-9]+}/reply',           [CustomerEmailController::class, 'reply']);
    $group->post('/{id:[0-9]+}/close',           [CustomerEmailController::class, 'close']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Invoice Generator — Agent-facing (behind Auth + AttendanceGate)
// Anyone (except CSA) drafts; agents/supervisors submit for approval, managers
// /admins save & send. Delivery is a branded inline HTML email to the customer.
// ==========================================================================
$app->group('/invoices', function ($group) {
    $group->get('',                              [InvoiceController::class, 'index']);
    $group->get('/create',                       [InvoiceController::class, 'maker']);
    $group->get('/booking-options',              [InvoiceController::class, 'bookingOptions']);     // AJAX picker
    $group->get('/transaction-data/{id:[0-9]+}', [InvoiceController::class, 'transactionData']);    // AJAX prefill
    $group->post('/create',                      [InvoiceController::class, 'store']);
    $group->get('/approvals',                    [InvoiceController::class, 'approvals']);           // manager/admin only — enforced in controller
    $group->get('/{id:[0-9]+}',                  [InvoiceController::class, 'view']);
    $group->get('/{id:[0-9]+}/edit',             [InvoiceController::class, 'editForm']);
    $group->post('/{id:[0-9]+}/edit',            [InvoiceController::class, 'update']);
    $group->post('/{id:[0-9]+}/approve',         [InvoiceController::class, 'approve']);             // manager/admin only — enforced in controller
    $group->post('/{id:[0-9]+}/reject',          [InvoiceController::class, 'reject']);             // manager/admin only — enforced in controller
    $group->post('/{id:[0-9]+}/send',            [InvoiceController::class, 'send']);               // manager/admin only — enforced in controller
    $group->post('/{id:[0-9]+}/note',            [InvoiceController::class, 'addNote']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// Acceptance Module — Public customer-facing (NO auth — token-based)
// URL: https://base-fare.com/auth?token=xxx
// ==========================================================================
$app->get('/auth',           [AcceptanceController::class, 'publicView']);
$app->post('/auth',          [AcceptanceController::class, 'publicSubmit']);
$app->get('/auth/confirmed', [AcceptanceController::class, 'publicConfirmed']);

// Redirect root
$app->get('/', function ($request, $response) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    
    $userAgent = $request->getHeaderLine('User-Agent');
    $isMobile = preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $userAgent);
    $role = $_SESSION['role'] ?? '';
    
    if ($isMobile && $role === \App\Models\User::ROLE_ADMIN) {
        return $response->withHeader('Location', '/admin/mobile')->withStatus(302);
    }
    
    return $response->withHeader('Location', '/dashboard')->withStatus(302);
});

// ==========================================================================
// E-Ticket Module — Agent-facing (behind Auth + AttendanceGate)
// ==========================================================================
$app->group('/etickets', function ($group) {
    $group->get('',                                   [ETicketController::class, 'index']);
    $group->get('/create',                            [ETicketController::class, 'createForm']);
    $group->post('/create',                           [ETicketController::class, 'store']);
    $group->get('/autofill-options',                  [ETicketController::class, 'autofillOptions']);
    $group->get('/transaction-data/{id:[0-9]+}',      [ETicketController::class, 'transactionData']);
    $group->get('/{id:[0-9]+}',                       [ETicketController::class, 'view']);
    $group->post('/{id:[0-9]+}/send',                 [ETicketController::class, 'sendEmail']);
    $group->get('/{id:[0-9]+}/preview',               [ETicketController::class, 'preview']);          // reissuance voucher: review before send
    $group->post('/{id:[0-9]+}/voucher-pdf',          [ETicketController::class, 'uploadVoucherPdf']); // browser-rendered voucher PDF
    $group->get('/{id:[0-9]+}/voucher.pdf',           [ETicketController::class, 'voucherPdf']);
    $group->post('/{id:[0-9]+}/note',                 [ETicketController::class, 'addNote']);
})
->add(new AttendanceGateMiddleware())
->add(new IpRestrictionMiddleware())
->add(new AuthMiddleware());

// ==========================================================================
// E-Ticket Module — Public customer-facing (NO auth — token-based)
// URL: https://base-fare.com/eticket?token=xxx
// ==========================================================================
$app->get('/eticket',             [ETicketController::class, 'publicView']);
$app->post('/eticket/acknowledge',[ETicketController::class, 'publicAcknowledge']);
$app->post('/eticket/contact',    [ETicketController::class, 'publicContact']);
$app->get('/eticket/confirmed',   [ETicketController::class, 'publicConfirmed']);
