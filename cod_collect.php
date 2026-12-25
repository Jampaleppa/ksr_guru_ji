<?php
declare(strict_types=1);

/**
 * cod_collect.php — RETIRED LEGACY ENDPOINT (HTTP 410 Gone)
 * Replaced by OTP-verified /payment-methods/cod/confirm_collection.php and CodManager.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
http_response_code(410);

echo json_encode([
    'success' => false,
    'retired' => true,
    'error'   => 'This legacy COD collection endpoint has been retired. Use /payment-methods/cod/confirm_collection.php with customer OTP.',
]);
exit;
