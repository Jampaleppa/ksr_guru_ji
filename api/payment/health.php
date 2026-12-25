<?php
declare(strict_types=1);
// api/payment/health.php — Public real-time payment & gateway health-check endpoint

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$root = dirname(__DIR__, 2);
$status = [
    'ok'      => true,
    'service' => 'KSR GURU JI PAY',
    'ts'      => date('c'),
    'checks'  => [],
];

// DB + payment-core bootstrap check
try {
    require_once $root . '/payment-core/bootstrap.php';
    $pdo->query('SELECT 1');
    $status['checks']['db'] = 'ok';
} catch (Throwable $e) {
    $status['ok'] = false;
    $status['checks']['db'] = 'error';
}

// payment_state functions
$status['checks']['payment_state'] = function_exists('ksrNormalizePaymentStatus') ? 'ok' : 'missing';

// Real-time gateway readiness summary
if (isset($pdo) && class_exists('\KsrPay\PaymentMethodEvaluator')) {
    try {
        $eval = (new \KsrPay\PaymentMethodEvaluator($pdo))->evaluateAll();
        $gateways = [];
        foreach ($eval['methods'] as $m) {
            $gateways[$m['code']] = [
                'enabled'        => $m['is_enabled'],
                'available'      => $m['available'],
                'gateway_ready'  => $m['gateway_ready'],
                'gateway_status' => $m['gateway_status'],
                'gateway_mode'   => $m['gateway_mode'],
                'reason_code'    => $m['reason_code'],
            ];
        }
        $status['checks']['gateways']         = $gateways;
        $status['checks']['maintenance_mode'] = $eval['health']['maintenance_mode'];
        $status['checks']['available_count']  = $eval['health']['available_count'];
    } catch (Throwable $e) {
        $status['checks']['gateways'] = 'error';
    }
}

http_response_code($status['ok'] ? 200 : 503);
echo json_encode($status, JSON_PRETTY_PRINT);
