<?php

namespace App\Controllers;

use App\Models\ETicket;
use App\Models\User;
use App\Models\RecordNote;
use App\Services\ETicketService;
use App\Services\ETicketEmailService;
use App\Services\FareTermsService;
use App\Services\ReissueVoucherService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * ETicketController
 *
 * Agent-facing routes (/etickets) — behind AuthMiddleware + AttendanceGateMiddleware
 * Public customer routes (/eticket) — token-based, no auth
 */
class ETicketController
{
    private ETicketService      $service;
    private ETicketEmailService $emailService;

    public function __construct()
    {
        $this->service      = new ETicketService();
        $this->emailService = new ETicketEmailService();
    }

    // =========================================================================
    // LIST
    // =========================================================================

    public function index(Request $request, Response $response): Response
    {
        $role     = $_SESSION['role']    ?? 'agent';
        $userId   = (int)($_SESSION['user_id'] ?? 0);
        $isAdmin  = $role === User::ROLE_ADMIN;

        $params  = $request->getQueryParams();
        $page    = max(1, (int)($params['page'] ?? 1));
        $filters = [
            'status'    => $params['status']    ?? '',
            'pnr'       => $params['pnr']       ?? '',
            'search'    => $params['search']     ?? '',
            'date_from' => $params['date_from']  ?? '',
            'date_to'   => $params['date_to']    ?? '',
        ];

        if ($role === User::ROLE_MANAGER || $role === User::ROLE_SUPERVISOR) {
            // Managers and team leaders see their team's e-tickets plus their own
            $teamIds = array_values(array_unique(array_merge($this->getManagerTeamIds($userId), [$userId])));
            $result  = $this->service->list($page, 25, $filters, null, $teamIds);
        } elseif ($isAdmin || $role === User::ROLE_CSA) {
            $result = $this->service->list($page, 25, $filters, null);
        } else {
            $result = $this->service->list($page, 25, $filters, $userId);
        }

        $view = $result + ['filters' => $filters, 'role' => $role, 'isAdmin' => ($isAdmin || in_array($role, [User::ROLE_MANAGER, User::ROLE_SUPERVISOR], true))];
        return $this->render($response, 'eticket/list.php', $view);
    }

    // =========================================================================
    // CREATE FORM
    // =========================================================================

    public function createForm(Request $request, Response $response): Response
    {
        $role    = $_SESSION['role']    ?? 'agent';
        $userId  = (int)($_SESSION['user_id'] ?? 0);
        $isAdmin = ($role === User::ROLE_ADMIN);

        // CSA cannot create e-tickets
        if ($role === User::ROLE_CSA) {
            $_SESSION['flash_error'] = 'Access denied.';
            return $response->withHeader('Location', '/etickets')->withStatus(302);
        }

        $agentId = $isAdmin ? null : $userId;
        $options = $this->service->getAutofillOptions($agentId);

        return $this->render($response, 'eticket/create.php', [
            'autofill_options' => $options,
            'prefill'          => null,
            'role'             => $role,
            'defaultPolicy'    => FareTermsService::render(FareTermsService::NON_REFUNDABLE, [])['eticket_policy'],
        ]);
    }

    // =========================================================================
    // STORE (POST /etickets/create)
    // =========================================================================

    public function store(Request $request, Response $response): Response
    {
        $userId  = (int)($_SESSION['user_id'] ?? 0);
        $role    = $_SESSION['role'] ?? 'agent';
        $body    = $request->getParsedBody() ?? [];

        if ($role === User::ROLE_CSA) {
            return $response->withHeader('Location', '/etickets?error=' . urlencode('Access denied.'))->withStatus(302);
        }

        // CSRF
        if (empty($body['csrf_token']) || $body['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
            return $this->jsonError($response, 'CSRF validation failed.', 403);
        }

        // Parse ticket_data from form POST (array of rows)
        $ticketData = [];
        $paxNames   = $body['pax_name']      ?? [];
        $paxTypes   = $body['pax_type']      ?? [];
        $paxDobs    = $body['pax_dob']       ?? [];
        $ticketNos  = $body['ticket_number'] ?? [];
        $seats      = $body['seat']          ?? [];

        foreach ($paxNames as $i => $paxName) {
            if (empty(trim($paxName))) continue;
            $ticketData[] = [
                'pax_name'      => trim($paxName),
                'pax_type'      => trim($paxTypes[$i] ?? 'adult'),
                'dob'           => trim($paxDobs[$i]  ?? ''),
                'ticket_number' => trim($ticketNos[$i] ?? ''),
                'seat'          => trim($seats[$i]    ?? ''),
            ];
        }

        // Parse flight_data from hidden JSON field
        $flightData    = null;
        $fareBreakdown = [];
        $extraData     = null;

        if (!empty($body['flight_data_json'])) {
            $flightData = json_decode($body['flight_data_json'], true) ?: null;
        }
        if (!empty($body['fare_breakdown_json'])) {
            $fareBreakdown = json_decode($body['fare_breakdown_json'], true) ?: [];
        }
        if (!empty($body['extra_data_json'])) {
            $extraData = json_decode($body['extra_data_json'], true) ?: null;
        }

        // ── Manual mode (no linked transaction) — manager/admin only ────────
        // Escape hatch for when a transaction cannot be logged (e.g. the
        // hosting layer blocking saves, Aug 2026) but the customer still needs
        // their ticket. Requires BOTH the explicit checkbox AND the role, so an
        // agent's form with a missing transaction fails loudly instead of
        // quietly creating an unlinked ticket.
        $txnId    = (int)($body['transaction_id'] ?? 0);
        $isManual = !empty($body['manual_mode']);

        if ($txnId === 0 && !$isManual) {
            return $response->withHeader('Location', '/etickets/create?error='
                . urlencode('Select a transaction to auto-fill, or tick "Manual e-ticket" (managers/admins only).'))->withStatus(302);
        }
        if ($isManual && !in_array($role, [User::ROLE_ADMIN, User::ROLE_MANAGER], true)) {
            return $response->withHeader('Location', '/etickets/create?error='
                . urlencode('Manual e-tickets (no linked booking) can only be issued by a manager or admin.'))->withStatus(302);
        }

        // The booking number is a hidden field, so the browser can send any value.
        // Same rule as "Load Data" (transactionData): own booking, own team's, or admin.
        if ($txnId !== 0 && !$this->canAccessTransactionId($txnId)) {
            return $response->withHeader('Location', '/etickets/create?error='
                . urlencode('That booking was not found, or it belongs to another agent.'))->withStatus(302);
        }

        $data = [
            'transaction_id' => $txnId,
            'manual'         => $isManual && $txnId === 0,
            'customer_name'  => $body['customer_name']  ?? '',
            'customer_email' => $body['customer_email'] ?? '',
            'customer_phone' => $body['customer_phone'] ?? '',
            'pnr'            => $body['pnr']            ?? '',
            'airline'        => $body['airline']        ?? '',
            'order_id'       => $body['order_id']       ?? '',
            'total_amount'   => $body['total_amount']   ?? 0,
            'currency'       => $body['currency']       ?? 'USD',
            'ticket_data'    => $ticketData,
            'flight_data'    => $flightData,
            'fare_breakdown' => $fareBreakdown,
            'extra_data'     => $extraData,
            'endorsements'   => $body['endorsements']   ?? '',
            'baggage_info'   => $body['baggage_info']   ?? '',
            'fare_rules'     => $body['fare_rules']     ?? '',
            'policy_text'    => $body['policy_text']    ?? ETicketService::DEFAULT_POLICY,
            'agent_notes'    => $body['agent_notes']    ?? '',
        ];

        // Reissuance voucher: always the one on the signed acceptance, never the
        // browser's copy of extra_data (the amount is set at acceptance stage).
        $ftvExtra = is_array($data['extra_data'] ?? null) ? $data['extra_data'] : [];
        unset($ftvExtra['ftv']);
        $ftvAcc = $txnId ? \App\Models\Transaction::find($txnId)?->acceptance : null;
        if ($ftvAcc && $ftvAcc->type === 'reissue' && is_array($ftvAcc->extra_data['ftv'] ?? null)) {
            $ftvExtra['ftv'] = $ftvAcc->extra_data['ftv'];
        }
        $data['extra_data'] = $ftvExtra ?: null;

        // Fare terms: server-rendered from the fare type + blanks (agents), or the
        // manager/admin's unlocked manual text. Stores the acknowledgement phrase.
        $terms = FareTermsService::resolveFromRequest($body, $role, 'eticket', $body['currency'] ?? 'USD');
        if ($terms['missing']) {
            return $response->withHeader('Location', '/etickets/create?error='
                . urlencode('Fill in the Fare Type blanks: ' . implode(', ', $terms['missing'])))->withStatus(302);
        }
        $data['fare_type']         = $terms['fare_type'];
        $data['fare_terms_values'] = $terms['fare_terms_values'];
        $data['endorsements']      = $terms['endorsements'];
        $data['fare_rules']        = $terms['fare_rules'];
        $data['policy_text']       = $terms['policy_text'];
        $data['refund_ack_text']   = $terms['refund_ack_text'];

        try {
            $eticket = $this->service->create($data, $userId);
        } catch (\RuntimeException $e) {
            // Redirect back with error
            return $response->withHeader('Location', '/etickets/create?error=' . urlencode($e->getMessage()))->withStatus(302);
        }

        // Auto-send email if requested
        // Reissuance with a Future Travel Voucher: never send blind — the agent
        // reviews the email + voucher (and the voucher PDF is made) first.
        if (!empty($body['send_now']) && ReissueVoucherService::forEticket($eticket)) {
            return $response->withHeader('Location', '/etickets/' . $eticket->id . '/preview?created=1')->withStatus(302);
        }

        if (!empty($body['send_now'])) {
            $result = $this->emailService->send($eticket);
            if ($result['success']) {
                $this->service->markSent($eticket, $eticket->customer_email);
            } else {
                $this->service->markEmailFailed($eticket);
            }
        }

        return $response->withHeader('Location', '/etickets/' . $eticket->id . '?created=1')->withStatus(302);
    }

    // =========================================================================
    // VIEW
    // =========================================================================

    public function view(Request $request, Response $response, array $args): Response
    {
        $role   = $_SESSION['role'] ?? 'agent';
        $userId = (int)($_SESSION['user_id'] ?? 0);

        $eticket = ETicket::with(['agent', 'transaction'])->findOrFail((int)$args['id']);

        // Only managers were scoped here, so any agent/supervisor/CSA could open
        // another agent's e-ticket by changing the ID — and this page renders the
        // customer-facing token URL, which grants permanent auth-free access.
        if (!$this->canAccessETicket($eticket)) {
            $_SESSION['flash_error'] = 'Access denied.';
            return $response->withHeader('Location', '/etickets')->withStatus(302);
        }

        $notes   = RecordNote::where('entity_type', 'eticket')
            ->where('entity_id', $eticket->id)
            ->orderBy('created_at', 'asc')
            ->get();

        return $this->render($response, 'eticket/view.php', [
            'eticket' => $eticket,
            'notes'   => $notes,
            'created' => (bool)($_GET['created'] ?? false),
            'sent'    => (bool)($_GET['sent']    ?? false),
        ]);
    }

    // =========================================================================
    // SEND EMAIL (POST /etickets/{id}/send)
    // =========================================================================

    public function sendEmail(Request $request, Response $response, array $args): Response
    {
        $eticket = ETicket::findOrFail((int)$args['id']);
        $body    = $request->getParsedBody() ?? [];
        $role    = $_SESSION['role'] ?? 'agent';

        // CSA cannot send e-ticket emails
        if ($role === User::ROLE_CSA) {
            return $response->withHeader('Location', '/etickets/' . $eticket->id . '?send_error=1')->withStatus(302);
        }

        // Ownership check — without this, any agent could post to another agent's
        // e-ticket ID and (via resend_email below) mail that customer's full
        // itinerary and passenger details to an address of their choosing.
        if (!$this->canAccessETicket($eticket)) {
            $_SESSION['flash_error'] = 'Access denied.';
            return $response->withHeader('Location', '/etickets')->withStatus(302);
        }

        if (empty($body['csrf_token']) || $body['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
            return $this->jsonError($response, 'CSRF validation failed.', 403);
        }

        // Optional override email for resend — admin/manager only. An arbitrary
        // caller-supplied recipient is an exfiltration channel, so agents may
        // only resend to the address already on the record.
        $canOverride   = in_array($role, [User::ROLE_ADMIN, User::ROLE_MANAGER], true);
        $overrideEmail = ($canOverride && !empty($body['resend_email'])) ? trim($body['resend_email']) : null;
        if ($overrideEmail !== null && !filter_var($overrideEmail, FILTER_VALIDATE_EMAIL)) {
            return $response->withHeader('Location', '/etickets/' . $eticket->id . '?send_error=1')->withStatus(302);
        }
        $sendTo        = $overrideEmail ?? $eticket->customer_email;

        // Reissuance voucher: the PDF is made at Preview & Send; without it, go there.
        if (ReissueVoucherService::forEticket($eticket)) {
            $vch = ReissueVoucherService::voucherFor($eticket);
            if (!$vch || !ReissueVoucherService::pdfAbsPath($vch)) {
                $_SESSION['flash_error'] = 'Review the e-ticket and Future Travel Voucher before sending.';
                return $response->withHeader('Location', '/etickets/' . $eticket->id . '/preview')->withStatus(302);
            }
        }

        $result = $this->emailService->send($eticket, $overrideEmail);

        if ($result['success']) {
            $this->service->markSent($eticket, $sendTo);
            RecordNote::log('eticket', $eticket->id, (int)($_SESSION['user_id'] ?? 0),
                'E-Ticket emailed to ' . $sendTo, 'sent');
            return $response->withHeader('Location', '/etickets/' . $eticket->id . '?sent=1')->withStatus(302);
        }

        return $response->withHeader('Location', '/etickets/' . $eticket->id . '?send_error=1')->withStatus(302);
    }

    // =========================================================================
    // PREVIEW & SEND — reissuance e-tickets with a Future Travel Voucher
    // GET /etickets/{id}/preview: the customer email as it will be sent, plus the
    // voucher in the standard design. The agent's browser renders the voucher to
    // PDF and uploads it (POST /etickets/{id}/voucher-pdf); Send attaches it.
    // =========================================================================

    public function preview(Request $request, Response $response, array $args): Response
    {
        $eticket = ETicket::with(['transaction', 'acceptance'])->findOrFail((int) $args['id']);
        if (!$this->canAccessETicket($eticket) || ($_SESSION['role'] ?? '') === User::ROLE_CSA) {
            $_SESSION['flash_error'] = 'Access denied.';
            return $response->withHeader('Location', '/etickets')->withStatus(302);
        }

        $ftv = ReissueVoucherService::forEticket($eticket);
        if (!$ftv) {
            // Not a reissuance voucher ticket — the normal page sends directly
            return $response->withHeader('Location', '/etickets/' . $eticket->id)->withStatus(302);
        }

        try {
            $voucher = ReissueVoucherService::ensureIssued($eticket, $ftv, (int) ($_SESSION['user_id'] ?? 0));
        } catch (\Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            return $response->withHeader('Location', '/etickets/' . $eticket->id)->withStatus(302);
        }

        $flashError = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_error']);

        return $this->render($response, 'eticket/preview.php', [
            'eticket'    => $eticket,
            'voucher'    => $voucher,
            'ftv'        => $ftv,
            'emailHtml'  => $this->emailService->buildHtmlEmail($eticket, $eticket->publicUrl()),
            'hasPdf'     => (bool) ReissueVoucherService::pdfAbsPath($voucher),
            'role'       => $_SESSION['role'] ?? 'agent',
            'flashError' => $flashError,
            'justCreated'=> isset($request->getQueryParams()['created']),
        ]);
    }

    public function uploadVoucherPdf(Request $request, Response $response, array $args): Response
    {
        $eticket = ETicket::with(['transaction', 'acceptance'])->findOrFail((int) $args['id']);
        if (!$this->canAccessETicket($eticket) || ($_SESSION['role'] ?? '') === User::ROLE_CSA) {
            return $this->jsonError($response, 'Access denied.', 403);
        }
        $ftv = ReissueVoucherService::forEticket($eticket);
        $voucher = $ftv ? ReissueVoucherService::voucherFor($eticket) : null;
        if (!$voucher || (int) ($request->getParsedBody()['voucher_id'] ?? 0) !== (int) $voucher->id) {
            // The voucher changed since the preview loaded — reload rather than attach a stale PDF
            return $this->jsonError($response, 'The voucher changed since this page loaded. Please reload the preview.', 409);
        }

        $error = ReissueVoucherService::savePdf($voucher, $request->getUploadedFiles()['voucher_pdf'] ?? null);
        if ($error) {
            return $this->jsonError($response, $error, 422);
        }

        $response->getBody()->write(json_encode(['success' => true, 'voucher_no' => $voucher->voucher_no]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    /** GET /etickets/{id}/voucher.pdf — the exact PDF the customer gets. */
    public function voucherPdf(Request $request, Response $response, array $args): Response
    {
        $eticket = ETicket::with(['transaction', 'acceptance'])->findOrFail((int) $args['id']);
        if (!$this->canAccessETicket($eticket)) {
            return $response->withStatus(404);
        }
        $voucher = ReissueVoucherService::voucherFor($eticket);
        $path    = $voucher ? ReissueVoucherService::pdfAbsPath($voucher) : null;
        if (!$path) {
            return $response->withStatus(404);
        }
        $response->getBody()->write((string) file_get_contents($path));
        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'inline; filename="' . ReissueVoucherService::pdfFilename($voucher) . '"')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, no-store');
    }

    // =========================================================================
    // ADD NOTE (POST /etickets/{id}/note)
    // =========================================================================

    public function addNote(Request $request, Response $response, array $args): Response
    {
        $eticket = ETicket::findOrFail((int)$args['id']);
        $body    = $request->getParsedBody() ?? [];

        // Same rule as viewing it: only people who may open this e-ticket can add to its notes.
        if (!$this->canAccessETicket($eticket)) {
            return $this->jsonError($response, 'Access denied.', 403);
        }

        if (empty($body['csrf_token']) || $body['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
            return $this->jsonError($response, 'CSRF validation failed.', 403);
        }

        $note = trim($body['note'] ?? '');
        if (!$note) {
            return $response->withHeader('Location', '/etickets/' . $eticket->id)->withStatus(302);
        }

        RecordNote::log('eticket', $eticket->id, (int)($_SESSION['user_id'] ?? 0), $note, 'note');

        return $response->withHeader('Location', '/etickets/' . $eticket->id)->withStatus(302);
    }

    // =========================================================================
    // AJAX — AUTOFILL OPTIONS (GET /etickets/autofill-options)
    // =========================================================================

    public function autofillOptions(Request $request, Response $response): Response
    {
        $role    = $_SESSION['role']    ?? 'agent';
        $userId  = (int)($_SESSION['user_id'] ?? 0);
        $isAdmin = ($role === User::ROLE_ADMIN);
        $agentId = $isAdmin ? null : $userId;

        $options = $this->service->getAutofillOptions($agentId);

        $response->getBody()->write(json_encode(['success' => true, 'options' => $options]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    // =========================================================================
    // AJAX — TRANSACTION DATA (GET /etickets/transaction-data/{id})
    // =========================================================================

    public function transactionData(Request $request, Response $response, array $args): Response
    {
        $txnId = (int)$args['id'];

        // Was unscoped: any authenticated user could walk transaction IDs and
        // pull customer contact details and passenger DOBs as JSON.
        if (!$this->canAccessTransactionId($txnId)) {
            return $this->jsonError($response, 'Access denied.', 403);
        }

        try {
            $data = $this->service->getTransactionAutofill($txnId);
            if (!$data) {
                return $this->jsonError($response, 'Transaction not found.', 404);
            }
        } catch (\RuntimeException $e) {
            $msg = match($e->getMessage()) {
                'not_eligible'  => 'This transaction has not been approved and charged yet.',
                'already_issued'=> 'An e-ticket has already been issued for this transaction.',
                default         => $e->getMessage(),
            };
            return $this->jsonError($response, $msg);
        }

        $response->getBody()->write(json_encode(['success' => true, 'data' => $data]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    // =========================================================================
    // PUBLIC — VIEW (GET /eticket?token=xxx)
    // =========================================================================

    public function publicView(Request $request, Response $response): Response
    {
        $token   = $request->getQueryParams()['token'] ?? '';
        $eticket = $this->service->findByToken($token);

        if (!$eticket) {
            return $this->renderPublic($response, 'eticket/public_invalid.php', []);
        }

        return $this->renderPublic($response, 'eticket/public_eticket.php', ['eticket' => $eticket]);
    }

    // =========================================================================
    // PUBLIC — ACKNOWLEDGE (POST /eticket/acknowledge)
    // =========================================================================

    public function publicAcknowledge(Request $request, Response $response): Response
    {
        $body  = $request->getParsedBody() ?? [];
        $token = $body['token'] ?? '';

        $eticket = $this->service->findByToken($token);

        if (!$eticket) {
            return $response->withHeader('Location', '/eticket/confirmed?status=invalid')->withStatus(302);
        }

        if (!$eticket->isAcknowledged()) {
            $forensic = $this->service->collectForensicData();
            $this->service->processAcknowledgment($eticket, $forensic);

            // Send acknowledgment notice to firm
            $this->emailService->sendAcknowledgmentNotice($eticket->fresh());
        }

        return $response->withHeader('Location', '/eticket/confirmed?token=' . urlencode($token))->withStatus(302);
    }

    // =========================================================================
    // PUBLIC — CONFIRMED (GET /eticket/confirmed)
    // =========================================================================

    public function publicConfirmed(Request $request, Response $response): Response
    {
        $token   = $request->getQueryParams()['token'] ?? '';
        $status  = $request->getQueryParams()['status'] ?? '';
        $eticket = $token ? $this->service->findByToken($token) : null;

        return $this->renderPublic($response, 'eticket/public_confirmed.php', [
            'eticket' => $eticket,
            'status'  => $status,
        ]);
    }

    // =========================================================================
    // PUBLIC — CONTACT FORM (POST /eticket/contact)
    // =========================================================================

    /**
     * Handle the customer's "Contact Us" message submitted on the public e-ticket page.
     *
     * - Validates token and message.
     * - Calls ETicketService::processContactAcknowledgment() (stores reply + flips status once).
     * - Calls ETicketEmailService::sendContactNotice() (internal email to reservation@).
     * - Returns JSON {success: true} — consumed by the page AJAX handler.
     *
     * Rate-limiting protection: if the customer sends more than 10 messages
     * in a single session the request is rejected to prevent abuse.
     */
    public function publicContact(Request $request, Response $response): Response
    {
        $body    = $request->getParsedBody() ?? [];
        $token   = trim($body['token']   ?? '');
        $message = trim($body['message'] ?? '');

        // --- Validate inputs ---
        if (empty($token)) {
            return $this->jsonError($response, 'Invalid request.', 400);
        }
        if (empty($message)) {
            return $this->jsonError($response, 'Please enter a message before sending.', 422);
        }
        if (mb_strlen($message) > 3000) {
            return $this->jsonError($response, 'Message is too long (max 3000 characters).', 422);
        }

        // --- Rate-limit: max 10 contact messages per session ---
        $sessionKey = 'eticket_contact_count_' . md5($token);
        $count = (int) ($_SESSION[$sessionKey] ?? 0);
        if ($count >= 10) {
            return $this->jsonError($response, 'Too many messages sent. Please contact us directly.', 429);
        }

        // --- Find the e-ticket ---
        $eticket = $this->service->findByToken($token);
        if (!$eticket) {
            return $this->jsonError($response, 'E-ticket not found.', 404);
        }

        // --- Process the reply (stores in eticket_replies, flips status if first time) ---
        $forensic = $this->service->collectForensicData();
        $this->service->processContactAcknowledgment($eticket, $message, $forensic);

        // --- Notify the firm via email (fire and forget — failure is non-fatal) ---
        try {
            $this->emailService->sendContactNotice($eticket->fresh(), $message);
        } catch (\Throwable $e) {
            // Email failure must not break the customer-facing response
            error_log('[ETicket] sendContactNotice failed: ' . $e->getMessage());
        }

        // --- Increment session counter ---
        $_SESSION[$sessionKey] = $count + 1;

        // --- Return success JSON ---
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    private function render(Response $response, string $view, array $data = []): Response
    {
        $viewPath = __DIR__ . '/../Views/' . $view;
        extract($data);
        ob_start();
        require $viewPath;
        $html = ob_get_clean();
        $response->getBody()->write($html);
        return $response;
    }

    private function renderPublic(Response $response, string $view, array $data = []): Response
    {
        // Ensure CSRF token exists for public pages that may have forms
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $this->render($response, $view, $data);
    }

    private function jsonError(Response $response, string $message, int $status = 422): Response
    {
        $response->getBody()->write(json_encode(['success' => false, 'error' => $message]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    /**
     * Returns the IDs of agents directly reporting to the given manager.
     * Returns [-1] if the manager has no assigned agents.
     */
    private function getManagerTeamIds(int $managerId): array
    {
        $manager = \App\Models\User::find($managerId);
        if (!$manager) return [-1];
        $ids = $manager->getTeamAgentIds(true); // include suspended ex-reports for record access
        return empty($ids) ? [-1] : $ids;
    }

    /**
     * Whether the current user may read/act on an e-ticket.
     * Admin: any. Manager/supervisor: own team, or their own. Others: own only.
     */
    private function canAccessETicket(ETicket $eticket): bool
    {
        $role    = $_SESSION['role'] ?? 'agent';
        $userId  = (int) ($_SESSION['user_id'] ?? 0);
        $ownerId = (int) ($eticket->agent_id ?? 0);

        if ($role === User::ROLE_ADMIN) {
            return true;
        }
        if ($ownerId === $userId) {
            return true;
        }
        if ($role === User::ROLE_MANAGER || $role === User::ROLE_SUPERVISOR) {
            return in_array($ownerId, $this->getManagerTeamIds($userId), true);
        }
        return false;
    }

    /**
     * Whether the current user may read a transaction (for e-ticket autofill).
     * Mirrors canAccessETicket, keyed on the transaction's owning agent.
     */
    private function canAccessTransactionId(int $txnId): bool
    {
        $role    = $_SESSION['role'] ?? 'agent';
        $userId  = (int) ($_SESSION['user_id'] ?? 0);
        $ownerId = (int) (\App\Models\Transaction::where('id', $txnId)->value('agent_id') ?? 0);

        if (!$ownerId) {
            return false;
        }
        if ($role === User::ROLE_ADMIN || $ownerId === $userId) {
            return true;
        }
        if ($role === User::ROLE_MANAGER || $role === User::ROLE_SUPERVISOR) {
            return in_array($ownerId, $this->getManagerTeamIds($userId), true);
        }
        return false;
    }
}
