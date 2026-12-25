<?php
declare(strict_types=1);

/**
 * api/payment.php — RETIRED LEGACY ENDPOINT (HTTP 410 Gone)
 * Replaced by hardened /api/payment/* and /payment-methods/* endpoints in payment-core/.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
http_response_code(410);

echo json_encode([
    'success'  => false,
    'retired'  => true,
    'error'    => 'This legacy payment endpoint has been retired.',
    'use'      => [
        'create'           => '/api/payment/create.php',
        'submit_reference' => '/api/payment/submit-reference.php',
        'status'           => '/api/payment/status.php',
    ],
]);
exit;
