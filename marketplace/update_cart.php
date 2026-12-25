<?php
// ============================================================================
// marketplace/update_cart.php
// Update cart quantities via POST (AJAX or form fallback)
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

// CSRF check
$postedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
$expected   = $_SESSION['mkt_csrf_token'] ?? '';
if (!hash_equals($expected, (string) $postedCsrf)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Invalid security token']);
    exit;
}

$keys   = $_POST['qty'] ?? [];
$remove = $_POST['remove'] ?? [];

if (!is_array($keys)) {
    $keys = [];
}
if (!is_array($remove)) {
    $remove = [];
}

$cart = $_SESSION['mkt_cart'] ?? [];
if (!is_array($cart)) {
    $cart = [];
}

// Validate and apply quantity updates
foreach ($keys as $key => $qty) {
    if (!isset($cart[$key])) {
        continue;
    }
    $qty = max(0, (int) $qty);
    if ($qty <= 0) {
        unset($cart[$key]);
        continue;
    }
    $product_id = (int) ($cart[$key]['product_id'] ?? 0);
    if ($product_id > 0) {
        $stock = $db->prepare("SELECT COALESCE(i.stock_qty, 0) FROM products p LEFT JOIN inventory i ON i.product_id = p.id WHERE p.id = ? AND p.is_active = 1");
        $stock->execute([$product_id]);
        $stock = (int) $stock->fetchColumn();
        if ($stock < 1) {
            unset($cart[$key]);
            continue;
        }
        if ($qty > $stock) {
            $qty = $stock;
        }
    }
    $cart[$key]['qty'] = $qty;
}

$_SESSION['mkt_cart'] = array_values($cart);

$cart_count = 0;
$subtotal   = 0.0;
foreach ($_SESSION['mkt_cart'] as $item) {
    $cart_count += (int) ($item['qty'] ?? 0);
}

header('Content-Type: application/json');
echo json_encode([
    'success'    => true,
    'cart_count' => $cart_count,
    'message'    => 'Cart updated',
]);
exit;
