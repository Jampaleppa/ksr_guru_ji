<?php
// ============================================================================
// marketplace/remove_from_cart.php
// Remove a single cart line via POST (AJAX or form fallback)
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

session_start();

$db = marketplace_conn();
$postedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
$expected   = $_SESSION['mkt_csrf_token'] ?? '';
if (!hash_equals($expected, (string) $postedCsrf)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Invalid security token']);
    exit;
}

$key = $_POST['remove_key'] ?? null;
if ($key === null || !is_string($key)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Missing cart key']);
    exit;
}

$cart = $_SESSION['mkt_cart'] ?? [];
if (!is_array($cart)) {
    $cart = [];
}

unset($cart[$key]);
$_SESSION['mkt_cart'] = array_values($cart);

$cart_count = 0;
foreach ($_SESSION['mkt_cart'] as $item) {
    $cart_count += (int) ($item['qty'] ?? 0);
}

header('Content-Type: application/json');
echo json_encode([
    'success'    => true,
    'removed'    => true,
    'cart_count' => $cart_count,
]);
exit;
