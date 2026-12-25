<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\SecurityManager;

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

// GET only
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'GET required.']);
    exit;
}

$paymentId   = trim((string)($_GET['pid'] ?? $_GET['payment_id'] ?? ''));
$statusToken = trim((string)($_GET['st'] ?? $_GET['token'] ?? $_SERVER['HTTP_X_STATUS_TOKEN'] ?? ''));

if ($paymentId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing pid.']);
    exit;
}

if (
    $statusToken === ''
    && empty($_SESSION['user_id'])
    && empty($_SESSION['admin_auth_id'])
    && empty($_SESSION['ksr_guest_orders'])
) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication or valid status token required.']);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT payment_id, order_id, status, customer_utr, verified_at FROM payment_transactions WHERE payment_id = ? LIMIT 1"
);
$stmt->execute([$paymentId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Payment not found.']);
    exit;
}

$orderId = (int)$row['order_id'];
if (
    !SecurityManager::canAccessOrder($pdo, $orderId)
    && !SecurityManager::validateStatusToken($statusToken, (string)$row['payment_id'], $orderId)
) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied for this payment status.']);
    exit;
}

$status   = ksrNormalizePaymentStatus($row['status']);
$verified = !empty($row['verified_at']);
$utrMask  = '';

if (!empty($row['customer_utr'])) {
    $u       = $row['customer_utr'];
    $utrMask = strlen($u) > 8
        ? substr($u, 0, 4) . str_repeat('*', strlen($u) - 8) . substr($u, -4)
        : str_repeat('*', strlen($u));
}

// NEVER expose bank_confirmed_ref or admin details here
echo json_encode([
    'success'  => true,
    'status'   => $status,
    'message'  => ksrPaymentStatusMessage($status),
    'verified' => $verified,
    'utr_mask' => $utrMask,
    'terminal' => paymentStatusIsTerminal($status),
]);

