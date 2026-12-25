<?php
// ============================================================================
// marketplace/cart.php
// Shopping cart — view, update quantities, remove items, proceed to checkout
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

$cart = $_SESSION['mkt_cart'] ?? [];
if (!is_array($cart)) {
    $cart = [];
    $_SESSION['mkt_cart'] = [];
}

// Cart line items with product details
$items   = [];
$subtotal = 0.0;

foreach ($cart as $key => $line) {
    $product_id = (int) ($line['product_id'] ?? 0);
    $qty        = max(1, (int) ($line['qty'] ?? 1));

    if ($product_id <= 0) {
        continue;
    }

    $stmt = $db->prepare("
        SELECT p.id, p.slug, p.name, p.name_kn, p.sku, p.selling_price, p.mrp,
               COALESCE(pi.image_path, '') AS thumbnail_path,
               COALESCE(i.stock_qty, 0) AS stock_qty
        FROM products p
        LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
        LEFT JOIN inventory i ON i.product_id = p.id
        WHERE p.id = ? AND p.is_active = 1 AND p.approval_status = 'approved'
    ");
    $stmt->execute([$product_id]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($p === false) {
        // Product no longer available — drop from cart
        unset($_SESSION['mkt_cart'][$key]);
        continue;
    }

    $line_total = (float) $p['selling_price'] * $qty;
    $subtotal  += $line_total;

    $items[] = [
        'key'          => $key,
        'product_id'   => $p['id'],
        'slug'         => $p['slug'],
        'name'         => $p['name'],
        'name_kn'      => $p['name_kn'],
        'sku'          => $p['sku'],
        'price'        => (float) $p['selling_price'],
        'mrp'          => (float) $p['mrp'],
        'qty'          => $qty,
        'line_total'   => $line_total,
        'image'        => $p['thumbnail_path'],
        'stock_qty'    => (int) $p['stock_qty'],
    ];
}

$_SESSION['mkt_cart'] = array_values($_SESSION['mkt_cart'] ?? []);

$cart_count = 0;
foreach ($_SESSION['mkt_cart'] as $item) {
    $cart_count += (int) $item['qty'];
}

$is_logged_in = !empty($_SESSION['mkt_user_id']);

require __DIR__ . '/header.php';
?>
<main class="container cart-page" role="main" aria-label="Shopping cart">
    <h1>Your cart</h1>

    <?php if (empty($items)): ?>
        <div class="empty-state">
            <p>Your cart is empty.</p>
            <a href="store.php" class="btn">Browse products</a>
        </div>
    <?php else: ?>
        <form action="update_cart.php" method="post" class="cart-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['mkt_csrf_token'] ?? '') ?>">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="col-price">Price</th>
                        <th class="col-qty">Qty</th>
                        <th class="col-total">Total</th>
                        <th class="col-action">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <a href="product.php?id=<?= (int) $item['product_id'] ?>">
                                    <?php if ($item['image']): ?>
                                        <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="cart-item__img" loading="lazy">
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($item['name']) ?></span>
                                </a>
                                <?php if ($item['stock_qty'] <= 0): ?>
                                    <span class="stock-badge stock--out">Out of stock</span>
                                <?php elseif ($item['stock_qty'] < $item['qty']): ?>
                                    <span class="stock-badge stock--low">Only <?= $item['stock_qty'] ?> left</span>
                                <?php endif; ?>
                            </td>
                            <td class="col-price">₹<?= number_format($item['price'], 2) ?></td>
                            <td class="col-qty">
                                <input type="number" name="qty[<?= htmlspecialchars($item['key']) ?>]" value="<?= (int) $item['qty'] ?>" min="1" max="<?= max(1, $item['stock_qty']) ?>" class="input input--qty">
                            </td>
                            <td class="col-total">₹<?= number_format($item['line_total'], 2) ?></td>
                            <td class="col-action">
                                <button type="button" class="btn btn--outline btn--small" onclick="removeFromCart(<?= json_encode($item['key']) ?>)">Remove</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="cart-summary">
                <div class="summary-row">
                    <span>Subtotal</span>
                    <span>₹<?= number_format($subtotal, 2) ?></span>
                </div>
                <div class="summary-row summary-row--total">
                    <span>Total</span>
                    <span>₹<?= number_format($subtotal, 2) ?></span>
                </div>
            </div>

            <div class="cart-actions">
                <?php if ($is_logged_in): ?>
                    <a href="checkout.php" class="btn btn--primary">Proceed to checkout</a>
                <?php else: ?>
                    <p>Please <a href="auth/login.php">sign in</a> or <a href="auth/register.php">register</a> to checkout.</p>
                <?php endif; ?>
                <a href="store.php" class="btn btn--outline">Continue shopping</a>
            </div>
        </form>

        <script>
        function removeFromCart(key) {
            if (!confirm('Remove this item from your cart?')) {
                return;
            }
            const form = document.querySelector('.cart-form');
            const fd = new FormData(form);
            fd.append('remove_key', key);
            fetch('remove_from_cart.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            }).then(async (r) => {
                if (!r.ok) throw new Error('Remove failed');
                location.reload();
            }).catch((e) => {
                alert('Could not remove item. Please try again.');
                console.error(e);
            });
        }
        </script>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
