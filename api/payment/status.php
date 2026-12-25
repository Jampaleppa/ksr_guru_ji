<?php

declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\SecurityManager;

header('Content-Type: application/json');
(new SecurityManager())->sendCORSHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'GET required.']);
    exit;
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

$paymentId   = trim((string)($_GET['pid'] ?? $_GET['payment_id'] ?? ''));
$statusToken = trim((string)($_GET['st'] ?? $_GET['token'] ?? $_SERVER['HTTP_X_STATUS_TOKEN'] ?? ''));

if ($paymentId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'pid is required.']);
    exit;
}

if (
    $statusToken === ''
    && empty($_SESSION['user_id'])
    && empty($_SESSION['admin_auth_id'])
    && empty($_SESSION['ksr_guest_orders'])
) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication or valid status token required.']);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT pt.payment_id, pt.order_id, pt.status, pt.method, pt.amount_paise,
            pt.created_at, pt.verified_at, pt.customer_utr,
            o.order_number
     FROM payment_transactions pt
     JOIN orders o ON o.id = pt.order_id
     WHERE pt.payment_id = ? LIMIT 1"
);
$stmt->execute([$paymentId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Payment not found.']);
    exit;
}

$orderId = (int)$row['order_id'];
if (
    !SecurityManager::canAccessOrder($pdo, $orderId)
    && !SecurityManager::validateStatusToken($statusToken, (string)$row['payment_id'], $orderId)
) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied for this payment status.']);
    exit;
}

$status   = ksrNormalizePaymentStatus($row['status']);
$calc     = new AmountCalculator();
$utrMask  = '';
if (!empty($row['customer_utr'])) {
    $u = $row['customer_utr'];
    $utrMask = strlen($u) > 8
        ? substr($u, 0, 4) . str_repeat('*', strlen($u) - 8) . substr($u, -4)
        : str_repeat('*', strlen($u));
}

// NEVER expose bank_confirmed_ref or admin details
echo json_encode([
    'success'      => true,
    'payment_id'   => $row['payment_id'],
    'order_number' => $row['order_number'],
    'status'       => $status,
    'message'      => ksrPaymentStatusMessage($status),
    'amount_inr'   => $calc->formatINR((int)$row['amount_paise']),
    'method'       => $row['method'],
    'verified'     => !empty($row['verified_at']),
    'terminal'     => paymentStatusIsTerminal($status),
    'utr_mask'     => $utrMask,
    'created_at'   => $row['created_at'],
]);
