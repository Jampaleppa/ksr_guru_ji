<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\PaymentManager;
use KsrPay\PaymentMethodEvaluator;
use KsrPay\IdempotencyManager;
use KsrPay\SecurityManager;

header('Content-Type: application/json');
(new SecurityManager())->sendCORSHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required.']); exit;
}

if (session_status() === PHP_SESSION_NONE) { session_start(); }

$body = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$orderId        = (int)($body['order_id']        ?? 0);
$method         = strtolower(trim((string)($body['payment_method'] ?? '')));
$idempotencyKey = trim((string)($body['idempotency_key'] ?? ''));
$userId         = SecurityManager::getActiveUserId();

if ($userId < 1 && !SecurityManager::canAccessOrder($pdo, $orderId)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required.']); exit;
}

if ($orderId < 1 || $method === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'order_id and payment_method are required.']); exit;
}

// Enforce real-time method eligibility server-side using authoritative order data
try {
    $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $oStmt->execute([$orderId]);
    $orderRow = $oStmt->fetch(PDO::FETCH_ASSOC);

    if (!$orderRow || !SecurityManager::canAccessOrder($pdo, $orderId)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => "Order #{$orderId} not found or access denied."]); exit;
    }

    $rawAmt = (!empty($orderRow['net_amount']) && (float)$orderRow['net_amount'] > 0)
        ? (float)$orderRow['net_amount']
        : (float)($orderRow['total'] ?? 0);
    $amountPaise = AmountCalculator::toPaise($rawAmt);

    $evalCtx = [
        'amount_paise'   => $amountPaise,
        'currency'       => (string)($body['currency'] ?? 'INR'),
        'user_id'        => $userId,
        'is_guest'       => ($userId < 1),
        'pincode'        => (string)($orderRow['pincode'] ?? $body['pincode'] ?? ''),
        'service_type'   => (string)($orderRow['order_type'] ?? $body['service_type'] ?? 'grocery'),
        'shipping_state' => (string)($body['shipping_state'] ?? 'standard'),
    ];
    if (array_key_exists('cod_serviceable', $body) && $body['cod_serviceable'] !== '') {
        $evalCtx['cod_serviceable'] = in_array(strtolower((string)$body['cod_serviceable']), ['1', 'true', 'yes'], true);
    }

    $evaluator = new PaymentMethodEvaluator($pdo);
    $eval      = $evaluator->evaluateOne($method, $evalCtx);

    if (empty($eval['available'])) {
        http_response_code(422);
        echo json_encode([
            'success'     => false,
            'error'       => $eval['reason'] ?: 'Selected payment method is not available for this order.',
            'reason'      => $eval['reason'],
            'reason_code' => $eval['reason_code'],
            'method'      => $method,
        ]);
        exit;
    }
} catch (\Throwable $e) {
    error_log('api/payment/create eligibility check error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to validate payment method eligibility.']);
    exit;
}

// Auto-generate idempotency key if not provided
if ($idempotencyKey === '') {
    $idem           = new IdempotencyManager($pdo);
    $idempotencyKey = $idem->generate($orderId, $userId, $method);
}

try {
    $mgr    = new PaymentManager($pdo);
    $result = $mgr->createPayment($orderId, $userId, $method, $idempotencyKey);

    if (in_array($method, ['razorpay', 'card', 'netbanking'], true)) {
        require_once dirname(__DIR__, 2) . '/razorpay_helper.php';
        $amountInr = round($result['amount_paise'] / 100, 2);
        $rzpOrder  = \RazorpayHelper::createOrder($amountInr, $result['payment_id']);
        if (empty($rzpOrder['success']) || empty($rzpOrder['id'])) {
            http_response_code(502);
            echo json_encode([
                'success' => false,
                'error'   => $rzpOrder['error'] ?? 'Unable to initialize Razorpay order.',
            ]);
            exit;
        }

        // Persist gateway_code + razorpay_order_id on payment_transactions
        $metaJson = json_encode([
            'razorpay_order_id' => $rzpOrder['id'],
            'mock'              => !empty($rzpOrder['mock']),
            'requested_method'  => $method,
        ], JSON_UNESCAPED_SLASHES);
        $pdo->prepare(
            "UPDATE payment_transactions SET gateway_code = 'razorpay', metadata = ? WHERE payment_id = ?"
        )->execute([$metaJson, $result['payment_id']]);

        $instructions = [
            'action'            => 'razorpay_checkout',
            'key_id'            => \RazorpayHelper::getKeyId(),
            'razorpay_order_id' => $rzpOrder['id'],
            'amount_paise'      => (int)$result['amount_paise'],
            'currency'          => 'INR',
            'name'              => 'KSR GURU JI',
            'description'       => 'Order #' . ($orderRow['order_number'] ?? $orderId),
            'payment_id'        => $result['payment_id'],
            'order_id'          => $orderId,
            'prefill_method'    => $method === 'card' ? 'card' : ($method === 'netbanking' ? 'netbanking' : null),
            'mock'              => !empty($rzpOrder['mock']),
        ];
    } else {
        $instructions = match ($method) {
            'upi'           => ['action' => 'redirect', 'url' => "/payment-methods/upi/merchant_qr.php?pid={$result['payment_id']}&oid={$orderId}"],
            'cod'           => ['action' => 'redirect', 'url' => "/payment-methods/cod/create_collection.php?pid={$result['payment_id']}&oid={$orderId}"],
            'bank_transfer' => ['action' => 'redirect', 'url' => "/payment-methods/bank-transfer/instructions.php?pid={$result['payment_id']}&oid={$orderId}"],
            default         => ['action' => 'redirect', 'url' => "/payment/index.php?oid={$orderId}"],
        };
    }

    echo json_encode([
        'success'      => true,
        'payment_id'   => $result['payment_id'],
        'amount_paise' => $result['amount_paise'],
        'amount_inr'   => $result['amount_inr'],
        'method'       => $method,
        'status'       => $result['status'],
        'idempotent'   => $result['idempotent'],
        'instructions' => $instructions,
    ]);
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('api/payment/create error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error. Please try again.']);
}
