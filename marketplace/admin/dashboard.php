<?php
// ============================================================================
// marketplace/admin/dashboard.php
// Admin dashboard — users, sellers, orders, low stock
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/../init.php';

$db = marketplace_conn();

// Require admin role
$user = null;
if (!empty($_SESSION['mkt_user_id'])) {
    $stmt = $db->prepare("SELECT id, name, mobile, email, role, status FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['mkt_user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}
if ($user === false || $user === null || $user['role'] !== 'admin') {
    header('Location: ../auth/login.php?redirect=admin/dashboard.php');
    exit;
}

// Summary stats
$total_users   = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_sellers = (int) $db->query("SELECT COUNT(*) FROM sellers")->fetchColumn();
$pending_sellers = $db->prepare("SELECT COUNT(*) FROM sellers WHERE approval_status = 'pending'");
$pending_sellers->execute();
$pending_sellers = (int) $pending_sellers->fetchColumn();

$total_orders   = (int) $db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$pending_orders = $db->prepare("SELECT COUNT(*) FROM orders WHERE order_status = 'placed'");
$pending_orders->execute();
$pending_orders = (int) $pending_orders->fetchColumn();

$total_products = (int) $db->query("SELECT COUNT(*) FROM products")->fetchColumn();

// Recent orders
$recent = $db->query("
    SELECT o.id, o.customer_name, o.customer_mobile, o.grand_total,
           o.payment_status, o.order_status, o.created_at, s.business_name AS seller_name
    FROM orders o
    LEFT JOIN sellers s ON s.id = o.seller_id
    ORDER BY o.created_at DESC
    LIMIT 10
");
$recent_orders = $recent->fetchAll(PDO::FETCH_ASSOC);

// Pending seller approvals
$pendingSellers = $db->query("
    SELECT s.id, s.business_name, s.owner_name, s.mobile, s.email, s.gst_number, s.pan_number,
           u.name AS user_name, s.created_at
    FROM sellers s
    JOIN users u ON u.id = s.user_id
    WHERE s.approval_status = 'pending'
    ORDER BY s.created_at ASC
");
$pending_sellers_rows = $pendingSellers->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../header.php';
?>
<main class="container admin-dashboard" role="main" aria-label="Admin dashboard">
    <h1>Admin dashboard</h1>
    <p>Welcome, <?= htmlspecialchars($user['name']) ?>.</p>

    <div class="stat-cards">
        <div class="stat-card">
            <span class="stat-label">Users</span>
            <span class="stat-value"><?= $total_users ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Sellers</span>
            <span class="stat-value"><?= $total_sellers ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Pending seller approvals</span>
            <span class="stat-value"><?= $pending_sellers ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Orders</span>
            <span class="stat-value"><?= $total_orders ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Pending orders</span>
            <span class="stat-value"><?= $pending_orders ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Products</span>
            <span class="stat-value"><?= $total_products ?></span>
        </div>
    </div>

    <section class="dashboard-section">
        <h2>Pending seller approvals</h2>
        <?php if ($pending_sellers_rows): ?>
            <table>
                <thead>
                    <tr>
                        <th>Business</th>
                        <th>Owner</th>
                        <th>Mobile</th>
                        <th>GST</th>
                        <th>PAN</th>
                        <th class="col-date">Applied</th>
                        <th class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending_sellers_rows as $s): ?>
                        <tr>
                            <td><?= htmlspecialchars($s['business_name']) ?></td>
                            <td><?= htmlspecialchars($s['owner_name']) ?></td>
                            <td><?= htmlspecialchars($s['mobile']) ?></td>
                            <td><?= htmlspecialchars($s['gst_number'] ?? '–') ?></td>
                            <td><?= htmlspecialchars($s['pan_number'] ?? '–') ?></td>
                            <td class="col-date"><?= htmlspecialchars($s['created_at']) ?></td>
                            <td class="col-actions">
                                <a href="approve-seller.php?id=<?= (int) $s['id'] ?>" class="btn btn--small btn--primary">Approve</a>
                                <a href="reject-seller.php?id=<?= (int) $s['id'] ?>" class="btn btn--small btn--outline">Reject</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="hint">No pending seller approvals.</p>
        <?php endif; ?>
    </section>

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
                        <th class="col-date">Date</th>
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
                            <td class="col-date"><?= htmlspecialchars($o['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="hint">No orders yet.</p>
        <?php endif; ?>
    </section>

    <div class="actions">
        <a href="users.php" class="btn btn--primary">Manage users</a>
        <a href="sellers.php" class="btn btn--outline">Manage sellers</a>
        <a href="products.php" class="btn btn--outline">Manage products</a>
        <a href="orders.php" class="btn btn--outline">All orders</a>
    </div>
</main>
<?php require __DIR__ . '/../footer.php'; ?>
