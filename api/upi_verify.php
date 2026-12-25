<?php
declare(strict_types=1);

/**
 * api/upi_verify.php (and root /upi_verify.php wrapper) — RETIRED LEGACY ENDPOINT (HTTP 410 Gone)
 * Replaced by /api/payment/submit-reference.php, /api/payment/verify.php, and /api/payment/status.php.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
http_response_code(410);

echo json_encode([
    'success' => false,
    'retired' => true,
    'error'   => 'This legacy UPI verification endpoint has been retired.',
    'use'     => [
        'submit_reference' => '/api/payment/submit-reference.php',
        'admin_verify'     => '/api/payment/verify.php',
        'status'           => '/api/payment/status.php',
    ],
]);
exit;
