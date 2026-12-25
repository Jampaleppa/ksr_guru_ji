<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../pricing.php';
$pdo = getDBConnection();
$sessionId = 'ksrcartfix' . bin2hex(random_bytes(4));
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
session_id($sessionId);
session_start();
$cat = (int)$pdo->query('SELECT id FROM categories LIMIT 1')->fetchColumn();
$name = '__CART_FIX_' . bin2hex(random_bytes(4)) . '__';
$slug = strtolower(trim($name, '_'));
$insert = $pdo->prepare('INSERT INTO products (name, kn_name, slug, category_id, price, stock, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
$insert->execute([$name, 'Test', $slug, $cat, 77.0, 9, 1]);
$pid = (int)$pdo->lastInsertId();
try {
    $product = getProductById($pid);
    if (!$product || (int)$product['id'] !== $pid) throw new RuntimeException('getProductById rejected active product');

    $_SESSION['cart'] = [['id' => $pid, 'product_id' => $pid, 'name' => $name, 'price' => 77.0, 'qty' => 1]];
    $ok = ksrCalculateCartTotal($_SESSION['cart']);
    if (!$ok['validated'] || ($ok['line_items'][0]['product_id'] ?? null) != $pid) throw new RuntimeException('active cart did not validate to authoritative product row');

    $pdo->prepare('UPDATE products SET price = 79 WHERE id = ?')->execute([$pid]);
    $changed = ksrCalculateCartTotal($_SESSION['cart']);
    if (($changed['unavailable_items'][0]['reason_code'] ?? '') !== 'price_changed') throw new RuntimeException('price update not reported');

    $_SESSION['cart'] = [['id' => $pid, 'product_id' => $pid, 'name' => $name, 'price' => 79.0, 'qty' => 1]];
    $pdo->prepare('UPDATE products SET status = 0 WHERE id = ?')->execute([$pid]);
    $inactive = ksrCalculateCartTotal($_SESSION['cart']);
    if (($inactive['unavailable_items'][0]['reason_code'] ?? '') !== 'disabled') throw new RuntimeException('disabled product not reported');

    $pdo->prepare('UPDATE products SET status = 1 WHERE id = ?')->execute([$pid]);
    $pdo->prepare('UPDATE products SET stock = 0 WHERE id = ?')->execute([$pid]);
    $_SESSION['cart'] = [['id' => $pid, 'product_id' => $pid, 'name' => $name, 'price' => 79., 'qty' => 1]];
    $outOfStock = ksrCalculateCartTotal($_SESSION['cart']);
    if (($outOfStock['unavailable_items'][0]['reason_code'] ?? '') !== 'quantity_exceeds_stock') throw new RuntimeException('out-of-stock availability was not reported');

    $pdo->prepare('UPDATE products SET stock = 9 WHERE id = ?')->execute([$pid]);
    $_SESSION['cart'] = [['id' => 'fallback_' . $pid, 'product_id' => 'fallback_' . $pid, 'name' => $name, 'price' => 79.0, 'qty' => 1, 'store' => 'session']];
    $staleAlias = ksrCalculateCartTotal($_SESSION['cart']);
    if (($staleAlias['unavailable_items'][0]['reason_code'] ?? '') !== 'not_listed') throw new RuntimeException('stale alias ID incorrectly mapped by matching name');

    $missingId = $pid + 50000000;
    $_SESSION['cart'] = [['id' => $missingId, 'product_id' => $missingId, 'name' => $name, 'price' => 900.0, 'qty' => 1]];
    $missing = ksrCalculateCartTotal($_SESSION['cart']);
    if (($missing['unavailable_items'][0]['reason_code'] ?? '') !== 'not_listed') throw new RuntimeException('deleted/stale product ID incorrectly matched by name');

    $_SESSION['cart'] = [['id' => 999, 'product_id' => 999, 'name' => 'Unknown client item', 'price' => 900.0, 'qty' => 1]];
    $unknown = ksrCalculateCartTotal($_SESSION['cart']);
    if ($unknown['validated'] || empty($unknown['unavailable_items'])) throw new RuntimeException('unknown client product was accepted');

    echo "PASS active DB product, updated-price detail, inactive status, and unknown ID rejection\n";
} finally {
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
    $_SESSION = [];
    session_destroy();
}
