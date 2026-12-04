<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\SecurityManager;
use KsrPay\PaymentStateMachine;
use KsrPay\AuditLogger;

header('Content-Type: application/json');

// ── Auth (logged-in user or session guest order) ─────────────────────────────
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ── POST only ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$userId = SecurityManager::getActiveUserId();
$sec    = new SecurityManager();

// ── CSRF ─────────────────────────────────────────────────────────────────────
$csrfToken = $_POST['csrf_token'] ?? '';
if (!$sec->validateCSRFToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Please reload the page.']);
    exit;
}

// ── Input ─────────────────────────────────────────────────────────────────────
$paymentId = trim($_POST['payment_id'] ?? '');
$orderId   = (int)($_POST['order_id'] ?? 0);
$utr       = strtoupper(trim($_POST['utr'] ?? ''));

if ($paymentId === '' || $orderId < 1 || $utr === '') {
    echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    exit;
}
if (!SecurityManager::canAccessOrder($pdo, $orderId)) {
    http_response_code($userId > 0 ? 403 : 401);
    echo json_encode(['success' => false, 'message' => $userId > 0 ? 'Access denied.' : 'Please log in.']);
    exit;
}

// Validate UTR format: 10–22 alphanumeric
if (!preg_match('/^[A-Z0-9]{10,22}$/', $utr)) {
    echo json_encode(['success' => false, 'message' => 'Invalid UTR format. Must be 10–22 alphanumeric characters.']);
    exit;
}

// ── Rate limit: max 3 UTR submissions per payment per hour ───────────────────
$rlKey = 'utr_submit_' . $paymentId . '_' . $userId;
if (!$sec->rateLimitCheck($rlKey, 3, 3600)) {
    echo json_encode(['success' => false, 'message' => 'Too many submissions. Please wait and try again.']);
    exit;
}

// ── Load payment row (ownership verified above) ───────────────────────────────
$ptStmt = $pdo->prepare(
    "SELECT pt.id, pt.status, pt.order_id, pt.amount_paise
     FROM payment_transactions pt
     JOIN orders o ON o.id = pt.order_id
     WHERE pt.payment_id = ? AND pt.order_id = ?
     LIMIT 1"
);
$ptStmt->execute([$paymentId, $orderId]);
$payment = $ptStmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Payment not found.']);
    exit;
}

// ── Duplicate UTR check: reject if same UTR used for a DIFFERENT payment ─────
$dupStmt = $pdo->prepare(
    "SELECT payment_id FROM payment_transactions
     WHERE customer_utr = ? AND payment_id != ?
     LIMIT 1"
);
$dupStmt->execute([$utr, $paymentId]);
$dup = $dupStmt->fetchColumn();

if ($dup) {
    echo json_encode([
        'success' => false,
        'message' => 'This UTR has already been submitted for another order. If this is a mistake, contact support.',
    ]);
    exit;
}

// ── Check status is transitionable ───────────────────────────────────────────
$currentStatus = ksrNormalizePaymentStatus($payment['status']);
if (!paymentStatusCanTransition($currentStatus, 'upi_awaiting')) {
    echo json_encode([
        'success' => false,
        'message' => 'This payment is already ' . ksrPaymentStatusMessage($currentStatus),
    ]);
    exit;
}

// ── Update payment_transactions ───────────────────────────────────────────────
try {
    $nowSql = ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
    $pdo->beginTransaction();

    // Store the unverified UTR
    $pdo->prepare(
        "UPDATE payment_transactions SET customer_utr = ?, updated_at = {$nowSql} WHERE payment_id = ?"
    )->execute([$utr, $paymentId]);

    // Sync order & legacy payments row cleanly when present
    try {
        $pdo->prepare(
            "UPDATE orders SET transaction_id = ?, payment_status = 'upi_awaiting' WHERE id = ? AND status NOT IN ('delivered', 'cancelled')"
        )->execute([$utr, $orderId]);
        $pdo->prepare(
            "UPDATE payments SET transaction_id = ?, gateway_payment_id = ?, status = 'upi_awaiting' WHERE order_id = ?"
        )->execute([$utr, $utr, $orderId]);
    } catch (\Throwable $ignore) {
    }

    // Insert into payment_references
    $pdo->prepare(
        "INSERT INTO payment_references (payment_transaction_id, ref_type, ref_value, submitted_by, source)
         VALUES (?, 'customer_utr', ?, ?, 'customer')"
    )->execute([(int)$payment['id'], $utr, $userId > 0 ? $userId : null]);

    // Transition status
    $stateMachine = new PaymentStateMachine($pdo, new AuditLogger($pdo));
    $transitioned = $stateMachine->transition($paymentId, 'upi_awaiting', [
        'actor_type' => 'customer',
        'actor_id'   => $userId > 0 ? $userId : null,
        'notes'      => "Customer submitted UTR: {$utr}",
    ]);

    if (!$transitioned) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Could not update payment status. Please contact support.']);
        exit;
    }

    $pdo->commit();

    echo json_encode([
        'success'  => true,
        'message'  => 'UTR submitted successfully! We will verify your payment within 1–2 business hours.',
        'redirect' => '/payment/payment_pending.php?pid=' . urlencode($paymentId),
    ]);

} catch (\Throwable $e) {
    $pdo->rollBack();
    error_log('UPI submit_reference error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error. Please try again.']);
}

