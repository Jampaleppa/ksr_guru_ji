<?php
declare(strict_types=1);
// api/payment/methods.php — Real-time all-condition payment method evaluator

require_once dirname(__DIR__, 2) . '/payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\PaymentMethodEvaluator;
use KsrPay\SecurityManager;

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
(new SecurityManager())->sendCORSHeaders();

$reqMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($reqMethod === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (!in_array($reqMethod, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'GET or POST required.']);
    exit;
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

$input = $_GET;
if ($reqMethod === 'POST') {
    $rawBody = file_get_contents('php://input');
    $jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
    $input = array_merge($_GET, is_array($jsonBody) ? $jsonBody : $_POST);
}

$context = [];

// Optional order_id lookup (authoritative server-side order amount & pincode)
$orderId = (int)($input['order_id'] ?? 0);
if ($orderId > 0 && SecurityManager::canAccessOrder($pdo, $orderId)) {
    try {
        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
        $oStmt->execute([$orderId]);
        $orderRow = $oStmt->fetch(PDO::FETCH_ASSOC);
        if ($orderRow) {
            $rawAmt = (!empty($orderRow['net_amount']) && (float)$orderRow['net_amount'] > 0)
                ? (float)$orderRow['net_amount']
                : (float)($orderRow['total'] ?? 0);
            $context['amount_paise'] = AmountCalculator::toPaise($rawAmt);
            if (!empty($orderRow['pincode'])) {
                $context['pincode'] = (string)$orderRow['pincode'];
            }
            if (!empty($orderRow['order_type'])) {
                $context['service_type'] = (string)$orderRow['order_type'];
            }
        }
    } catch (\Throwable $e) {
        error_log('api/payment/methods order lookup error: ' . $e->getMessage());
    }
}

// Explicit context overrides (when order_id is not passed or for cart preview)
if (!isset($context['amount_paise'])) {
    if (isset($input['amount_paise']) && $input['amount_paise'] !== '') {
        $context['amount_paise'] = (int)$input['amount_paise'];
    } elseif (isset($input['amount']) && $input['amount'] !== '') {
        $context['amount'] = (float)$input['amount'];
    }
}

if (!empty($input['currency'])) {
    $context['currency'] = (string)$input['currency'];
}
if (!empty($input['pincode']) && empty($context['pincode'])) {
    $context['pincode'] = (string)$input['pincode'];
}
if (!empty($input['service_type'])) {
    $context['service_type'] = (string)$input['service_type'];
}
if (!empty($input['shipping_state'])) {
    $context['shipping_state'] = (string)$input['shipping_state'];
}
if (array_key_exists('cod_serviceable', $input) && $input['cod_serviceable'] !== '') {
    $context['cod_serviceable'] = in_array(strtolower((string)$input['cod_serviceable']), ['1', 'true', 'yes'], true);
}
if (array_key_exists('is_guest', $input) && $input['is_guest'] !== '') {
    $context['is_guest'] = in_array(strtolower((string)$input['is_guest']), ['1', 'true', 'yes'], true);
}

$onlyAvailable = in_array(strtolower((string)($input['only_available'] ?? '0')), ['1', 'true', 'yes'], true);

try {
    $evaluator = new PaymentMethodEvaluator($pdo);
    $result    = $evaluator->evaluateAll($context);

    $methods = $result['methods'];
    if ($onlyAvailable) {
        $methods = array_values(array_filter($methods, static fn(array $m): bool => !empty($m['available'])));
    }

    echo json_encode([
        'success' => true,
        'methods' => $methods,
        'context' => $result['context'],
        'health'  => $result['health'],
    ]);
} catch (\Throwable $e) {
    error_log('api/payment/methods error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to load payment methods.']);
}
