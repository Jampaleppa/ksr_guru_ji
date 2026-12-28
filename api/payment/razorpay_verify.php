<?php
declare(strict_types=1);
// api/payment/razorpay_verify.php — Verify Razorpay browser callback signature & mark payment success

require_once __DIR__ . '/../../payment-core/bootstrap.php';
require_once __DIR__ . '/../../razorpay_helper.php';

use KsrPay\AuditLogger;
use KsrPay\PaymentStateMachine;
use KsrPay\SecurityManager;

header('Content-Type: application/json');
(new SecurityManager())->sendCORSHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required.']);
    exit;
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

$raw  = file_get_contents('php://input');
$body = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?? $_POST) : $_POST;

$orderId           = (int)($body['order_id'] ?? 0);
$paymentId         = trim((string)($body['payment_id'] ?? ''));
$razorpayOrderId   = trim((string)($body['razorpay_order_id'] ?? ''));
$razorpayPaymentId = trim((string)($body['razorpay_payment_id'] ?? ''));
$razorpaySignature = trim((string)($body['razorpay_signature'] ?? ''));

if ($orderId < 1 || $paymentId === '' || $razorpayOrderId === '' || $razorpayPaymentId === '' || $razorpaySignature === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required Razorpay verification fields.']);
    exit;
}

if (!SecurityManager::canAccessOrder($pdo, $orderId)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied for this order.']);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT * FROM payment_transactions WHERE payment_id = ? AND order_id = ? LIMIT 1"
);
$stmt->execute([$paymentId, $orderId]);
$tx = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tx) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Payment transaction not found.']);
    exit;
}

// Idempotent if already verified
$curStatus = ksrNormalizePaymentStatus((string)$tx['status']);
if ($curStatus === 'success') {
    echo json_encode([
        'success'      => true,
        'payment_id'   => $paymentId,
        'status'       => 'success',
        'redirect_url' => "/payment/payment_success.php?pid=" . urlencode($paymentId) . "&oid={$orderId}",
    ]);
    exit;
}

$isMock = str_starts_with($razorpayOrderId, 'rzp_order_mock_') || str_starts_with($razorpayPaymentId, 'pay_mock_');
if (!$isMock) {
    $remoteOrder = \RazorpayHelper::fetchOrder($razorpayOrderId);
    if (is_array($remoteOrder) && isset($remoteOrder['amount'])) {
        if ((int)$remoteOrder['amount'] !== (int)$tx['amount_paise']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Payment amount mismatch with gateway order.']);
            exit;
        }
    }
}

if (!\RazorpayHelper::verifySignature($razorpayOrderId, $razorpayPaymentId, $razorpaySignature)) {
    try {
        $sm = new PaymentStateMachine($pdo, new AuditLogger($pdo));
        if (!paymentStatusIsTerminal($curStatus)) {
            $sm->transition($paymentId, 'failed', [
                'actor_type'     => 'system',
                'failure_reason' => 'Razorpay signature verification failed.',
                'notes'          => "rzp_order={$razorpayOrderId} rzp_pay={$razorpayPaymentId}",
            ]);
        }
    } catch (\Throwable $e) {
        error_log('razorpay_verify fail transition error: ' . $e->getMessage());
    }
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Payment signature verification failed.']);
    exit;
}

try {
    $sm = new PaymentStateMachine($pdo, new AuditLogger($pdo));
    $pdo->beginTransaction();

    $sm->transition($paymentId, 'success', [
        'actor_type'          => 'customer',
        'actor_id'            => SecurityManager::getActiveUserId() ?: null,
        'verification_source' => 'razorpay_signature',
        'bank_confirmed_ref'  => $razorpayPaymentId,
        'notes'               => "Razorpay verified: order={$razorpayOrderId}, payment={$razorpayPaymentId}",
    ]);

    $pdo->prepare(
        "UPDATE orders SET payment_status = 'paid', transaction_id = ? WHERE id = ?"
    )->execute([$razorpayPaymentId, $orderId]);

    $pdo->commit();

    echo json_encode([
        'success'      => true,
        'payment_id'   => $paymentId,
        'status'       => 'success',
        'redirect_url' => "/payment/payment_success.php?pid=" . urlencode($paymentId) . "&oid={$orderId}",
    ]);
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('razorpay_verify error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to finalize payment verification.']);
}
