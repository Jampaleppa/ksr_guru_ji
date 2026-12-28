<?php

declare(strict_types=1);

require_once __DIR__ . '/../payment-core/bootstrap.php';

use KsrPay\PaymentManager;
use KsrPay\PaymentMethodEvaluator;
use KsrPay\PaymentRouter;
use KsrPay\IdempotencyManager;
use KsrPay\SecurityManager;
use KsrPay\AmountCalculator;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: /');
    exit;
}

$userId  = SecurityManager::getActiveUserId();
$sec     = new SecurityManager();
$orderId = (int)($_POST['order_id'] ?? 0);
$method  = strtolower(trim((string)($_POST['method'] ?? '')));

if (!SecurityManager::canAccessOrder($pdo, $orderId)) {
    header('Location: /login.php?redirect=' . urlencode('/payment/index.php?oid=' . $orderId));
    exit;
}

// CSRF
$csrfToken = $_POST['csrf_token'] ?? '';
if (!$sec->validateCSRFToken($csrfToken)) {
    header('Location: /payment/index.php?oid=' . $orderId . '&err=csrf');
    exit;
}

if ($orderId < 1 || $method === '') {
    header('Location: /payment/index.php?oid=' . $orderId . '&err=invalid_method');
    exit;
}

// Enforce real-time method & condition eligibility before creating transaction
$oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$oStmt->execute([$orderId]);
$oRow = $oStmt->fetch(PDO::FETCH_ASSOC);
if (!$oRow) {
    header('Location: /payment/index.php?oid=' . $orderId . '&err=invalid_order');
    exit;
}

$rawAmt = (!empty($oRow['net_amount']) && (float)$oRow['net_amount'] > 0) ? (float)$oRow['net_amount'] : (float)($oRow['total'] ?? 0);
$paise  = AmountCalculator::toPaise($rawAmt);
$evalCtx = [
    'amount_paise'   => $paise,
    'currency'       => 'INR',
    'user_id'        => $userId,
    'is_guest'       => ($userId < 1),
    'pincode'        => (string)($oRow['pincode'] ?? ''),
    'service_type'   => (string)($oRow['order_type'] ?? 'grocery'),
    'shipping_state' => 'standard',
];
$evaluator = new PaymentMethodEvaluator($pdo);
$eval      = $evaluator->evaluateOne($method, $evalCtx);
if (empty($eval['available'])) {
    $errKey = ($method === 'cod' && ($eval['reason_code'] ?? '') === 'ABOVE_MAX_AMOUNT') ? 'cod_limit' : 'invalid_method';
    header('Location: /payment/index.php?oid=' . $orderId . '&err=' . $errKey);
    exit;
}

$idem = new IdempotencyManager($pdo);
$key  = $idem->generate($orderId, $userId, $method);
$mgr  = new PaymentManager($pdo);

try {
    $result = $mgr->createPayment($orderId, $userId, $method, $key);
} catch (\Throwable $e) {
    error_log('create_payment error: ' . $e->getMessage());
    header('Location: /payment/payment_failed.php?oid=' . $orderId . '&err=create_failed');
    exit;
}

$pid    = urlencode($result['payment_id']);
$router = $router ?? new PaymentRouter($pdo);
if (in_array($method, ['razorpay', 'card', 'netbanking'], true)) {
    header('Location: /payment/index.php?oid=' . $orderId . '&pid=' . $pid . '&launch_rzp=1&method=' . urlencode($method));
    exit;
}
header('Location: ' . $router->getCheckoutUrl($method, $result['payment_id'], $orderId));
exit;
