<?php
// ============================================================================
// marketplace/seller/dashboard.php
// Seller dashboard — orders, stock, earnings
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/../init.php';

$db = marketplace_conn();

// Require seller role
$user = null;
if (!empty($_SESSION['mkt_user_id'])) {
    $stmt = $db->prepare("SELECT id, name, mobile, email, role, status FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['mkt_user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}
if ($user === false || $user === null || !in_array($user['role'], ['seller', 'admin'], true)) {
    header('Location: ../auth/login.php?redirect=seller/dashboard.php');
    exit;
}

// Seller record linked to this user
$stmt = $db->prepare("SELECT * FROM sellers WHERE user_id = ?");
$stmt->execute([$user['id']]);
$seller = $stmt->fetch(PDO::FETCH_ASSOC);

if ($seller === false) {
    require __DIR__ . '/../header.php';
    echo '<main class="container"><p>No seller profile found. <a href="../auth/seller-register.php">Register as a seller</a>.</p></main>';
    require __DIR__ . '/../footer.php';
    exit;
}

$seller_id = (int) $seller['id'];

// Summary stats
$total_orders = $db->prepare("SELECT COUNT(*) FROM orders WHERE seller_id = ?");
$total_orders->execute([$seller_id]);
$total_orders = (int) $total_orders->fetchColumn();

$pending_orders = $db->prepare("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND order_status = 'placed'");
$pending_orders->execute([$seller_id]);
$pending_orders = (int) $pending_orders->fetchColumn();

$earnings = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE seller_id = ? AND payment_status = 'paid'");
$earnings->execute([$seller_id]);
$earnings = (float) $earnings->fetchColumn();

$total_products = $db->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ?");
$total_products->execute([$seller_id]);
$total_products = (int) $total_products->fetchColumn();

// Recent orders for this seller
$recent = $db->prepare("
    SELECT o.id, o.customer_name, o.customer_mobile, o.grand_total, o.payment_status, o.order_status, o.created_at,
           COUNT(oi.id) AS item_count
    FROM orders o
    LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.seller_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 10
");
$recent->execute([$seller_id]);
$recent_orders = $recent->fetchAll(PDO::FETCH_ASSOC);

// Low stock products
$low_stock = $db->prepare("
    SELECT p.id, p.name, COALESCE(i.stock_qty, 0) AS stock_qty
    FROM products p
    LEFT JOIN inventory i ON i.product_id = p.id
    WHERE p.seller_id = ? AND p.is_active = 1 AND (COALESCE(i.stock_qty, 0) <= 5)
    ORDER BY stock_qty ASC
    LIMIT 10
");
$low_stock->execute([$seller_id]);
$low_stock_products = $low_stock->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../header.php';
?>
<main class="container seller-dashboard" role="main" aria-label="Seller dashboard">
    <h1>Seller dashboard</h1>
    <p>Welcome back, <?= htmlspecialchars($seller['owner_name']) ?> — <?= htmlspecialchars($seller['business_name']) ?>.</p>

    <div class="stat-cards">
        <div class="stat-card">
            <span class="stat-label">Total orders</span>
            <span class="stat-value"><?= $total_orders ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Pending orders</span>
            <span class="stat-value"><?= $pending_orders ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Earnings (paid)</span>
            <span class="stat-value">₹<?= number_format($earnings, 2) ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Products listed</span>
            <span class="stat-value"><?= $total_products ?></span>
        </div>
    </div>

    <section class="dashboard-section">
        <h2>Recent orders</h2>
        <?php if ($recent_orders): ?>
            <table>
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Mobile</th>
                        <th class="col-price">Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_orders as $o): ?>
                        <tr>
                            <td>#<?= (int) $o['id'] ?></td>
                            <td><?= htmlspecialchars($o['customer_name']) ?></td>
                            <td><?= htmlspecialchars($o['customer_mobile']) ?></td>
                            <td class="col-price">₹<?= number_format((float) $o['grand_total'], 2) ?></td>
                            <td><?= htmlspecialchars($o['payment_status']) ?></td>
                            <td><?= htmlspecialchars($o['order_status']) ?></td>
                            <td><?= htmlspecialchars($o['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="hint">No orders yet.</p>
        <?php endif; ?>
    </section>

    <section class="dashboard-section">
        <h2>Low stock alerts (≤ 5)</h2>
        <?php if ($low_stock_products): ?>
            <table>
                <thead>
                    <tr><th>Product</th><th class="col-qty">Stock</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($low_stock_products as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars($p['name']) ?></td>
                            <td class="col-qty"><?= (int) $p['stock_qty'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="hint">All products are well stocked.</p>
        <?php endif; ?>
    </section>

    <div class="actions">
        <a href="products.php" class="btn btn--primary">Manage products</a>
        <a href="orders.php" class="btn btn--outline">All orders</a>
        <a href="profile.php" class="btn btn--outline">Seller profile</a>
    </div>
</main>
<?php require __DIR__ . '/../footer.php'; ?>
