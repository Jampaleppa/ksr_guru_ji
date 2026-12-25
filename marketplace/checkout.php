<?php
// ============================================================================
// marketplace/checkout.php
// Order placement — address, payment mode, stock check, order creation
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

$user = null;
if (!empty($_SESSION['mkt_user_id'])) {
    $stmt = $db->prepare("SELECT id, name, mobile, email, address, city, pincode, role, status FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['mkt_user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}
if ($user === false || $user === null) {
    header('Location: auth/login.php?redirect=checkout.php');
    exit;
}
if ($user['status'] !== 'active') {
    http_response_code(403);
    require __DIR__ . '/header.php';
    echo '<main class="container"><p>Your account is not active.</p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

$cart = $_SESSION['mkt_cart'] ?? [];
if (!is_array($cart) || count($cart) === 0) {
    header('Location: cart.php');
    exit;
}

// Build line items, check stock, compute total
$items     = [];
$subtotal  = 0.0;
$stock_ok  = true;

foreach ($cart as $line) {
    $product_id = (int) ($line['product_id'] ?? 0);
    $qty        = max(1, (int) ($line['qty'] ?? 1));

    $stmt = $db->prepare("
        SELECT p.id, p.slug, p.name, p.selling_price, p.mrp,
               COALESCE(i.stock_qty, 0) AS stock_qty,
               p.seller_id, p.shop_id
        FROM products p
        LEFT JOIN inventory i ON i.product_id = p.id
        WHERE p.id = ? AND p.is_active = 1 AND p.approval_status = 'approved'
    ");
    $stmt->execute([$product_id]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($p === false) {
        $stock_ok = false;
        continue;
    }

    if ((int) $p['stock_qty'] < $qty) {
        $stock_ok = false;
    }

    $line_total = (float) $p['selling_price'] * $qty;
    $subtotal  += $line_total;

    $items[] = [
        'product_id' => $p['id'],
        'slug'       => $p['slug'],
        'name'       => $p['name'],
        'sku'        => $p['sku'] ?? null,
        'price'      => (float) $p['selling_price'],
        'mrp'        => (float) $p['mrp'],
        'qty'        => $qty,
        'line_total' => $line_total,
        'seller_id'  => (int) $p['seller_id'],
        'shop_id'    => (int) $p['shop_id'],
    ];
}

$tax     = round($subtotal * 0.05, 2);   // 5% GST placeholder
$shipping = $subtotal >= 499 ? 0.00 : 40.00;
$grand   = round($subtotal + $tax + $shipping, 2);

$errors = [];

// Defaults for the form (GET) — fall back to user profile
$name     = $user['name']     ?? '';
$mobile   = $user['mobile']   ?? '';
$email    = $user['email']    ?? '';
$address  = $user['address']  ?? '';
$city     = $user['city']     ?? '';
$pincode  = $user['pincode']  ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf     = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['mkt_csrf_token'] ?? '';
    if (!hash_equals($expected, (string) $csrf)) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    }

    $name     = trim($_POST['customer_name'] ?? $user['name'] ?? '');
    $mobile   = trim($_POST['mobile'] ?? $user['mobile'] ?? '');
    $email    = trim($_POST['email'] ?? $user['email'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $city     = trim($_POST['city'] ?? '');
    $pincode  = trim($_POST['pincode'] ?? '');
    $payment  = trim($_POST['payment_mode'] ?? 'upi');

    if ($name === '')     $errors[] = 'Name is required.';
    if ($mobile === '')   $errors[] = 'Mobile is required.';
    if ($address === '')  $errors[] = 'Address is required.';
    if ($city === '')     $errors[] = 'City is required.';
    if ($pincode === '')  $errors[] = 'Pincode is required.';
    if (!$stock_ok)       $errors[] = 'Some items in your cart are out of stock. Please update quantities.';
    if (count($items) === 0) $errors[] = 'Your cart is empty.';
    if (!in_array($payment, ['upi', 'razorpay', 'cod'], true)) $payment = 'cod';

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Create order
            $orderStmt = $db->prepare("
                INSERT INTO orders (user_id, customer_name, customer_mobile, customer_email,
                                    customer_address, customer_city, customer_pincode,
                                    subtotal, tax, shipping, grand_total, payment_mode,
                                    payment_status, order_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'placed', datetime('now'))
            ");
            $orderStmt->execute([
                $user['id'], $name, $mobile, $email,
                $address, $city, $pincode,
                $subtotal, $tax, $shipping, $grand, $payment,
                $payment === 'cod' ? 'paid' : 'pending',
            ]);
            $order_id = (int) $db->lastInsertId();

            // Order items + decrement stock
            foreach ($items as $item) {
                $db->prepare("
                    INSERT INTO order_items (order_id, product_id, product_name, product_sku, qty, unit_price, line_total)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $order_id, $item['product_id'], $item['name'], $item['sku'],
                    $item['qty'], $item['price'], $item['line_total'],
                ]);

                $db->prepare("
                    UPDATE inventory i
                    JOIN products p ON p.id = i.product_id
                    SET i.stock_qty = i.stock_qty - ?
                    WHERE p.id = ? AND i.stock_qty >= ?
                ")->execute([$item['qty'], $item['product_id'], $item['qty']]);
            }

            // Clear cart
            $_SESSION['mkt_cart'] = [];

            $db->commit();

            header('Location: order_success.php?id=' . $order_id);
            exit;
        } catch (Throwable $e) {
            $db->rollBack();
            $errors[] = 'Could not place order. Please try again.';
            error_log('Checkout order failed: ' . $e->getMessage());
        }
    }
}

require __DIR__ . '/header.php';
?>
<main class="container checkout-page" role="main" aria-label="Checkout">
    <h1>Place your order</h1>

    <?php if ($errors): ?>
        <div class="flash flash--error">
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="checkout.php" method="post" class="checkout-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['mkt_csrf_token'] ?? '') ?>">

        <fieldset>
            <legend>Delivery details</legend>
            <div class="form-grid">
                <div class="field">
                    <label for="customer_name">Full name</label>
                    <input type="text" id="customer_name" name="customer_name" value="<?= htmlspecialchars($name ?? $user['name'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label for="mobile">Mobile</label>
                    <input type="tel" id="mobile" name="mobile" value="<?= htmlspecialchars($mobile ?? $user['mobile'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($email ?? $user['email'] ?? '') ?>">
                </div>
                <div class="field full">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address" value="<?= htmlspecialchars($address ?? $user['address'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" value="<?= htmlspecialchars($city ?? $user['city'] ?? 'Gajendragad') ?>" required>
                </div>
                <div class="field">
                    <label for="pincode">Pincode</label>
                    <input type="text" id="pincode" name="pincode" value="<?= htmlspecialchars($pincode ?? $user['pincode'] ?? '') ?>" required>
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>Payment</legend>
            <div class="field">
                <label>
                    <input type="radio" name="payment_mode" value="cod" checked>
                    Cash on delivery
                </label>
                <label>
                    <input type="radio" name="payment_mode" value="upi">
                    UPI / QR
                </label>
            </div>
        </fieldset>

        <div class="order-summary">
            <h3>Order summary</h3>
            <table class="summary-table">
                <thead><tr><th>Item</th><th class="col-qty">Qty</th><th class="col-price">Price</th></tr></thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['name']) ?></td>
                            <td class="col-qty"><?= $item['qty'] ?></td>
                            <td class="col-price">₹<?= number_format($item['line_total'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="summary-row"><span>Subtotal</span><span>₹<?= number_format($subtotal, 2) ?></span></div>
            <div class="summary-row"><span>Tax (5%)</span><span>₹<?= number_format($tax, 2) ?></span></div>
            <div class="summary-row"><span>Shipping</span><span><?= $shipping === 0 ? 'Free' : '₹' . number_format($shipping, 2) ?></span></div>
            <div class="summary-row summary-row--total"><span>Total</span><span>₹<?= number_format($grand, 2) ?></span></div>
        </div>

        <button type="submit" class="btn btn--primary btn--block" <?= !$stock_ok ? 'disabled' : '' ?>>
            Place order
        </button>
        <a href="cart.php" class="btn btn--outline btn--block">Back to cart</a>
    </form>
</main>
<?php require __DIR__ . '/footer.php'; ?>
