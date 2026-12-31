<?php
/**
 * KSR GURU JI - Unified System Admin Dashboard
 * Centralized management for categories, products, orders, delivery, payments
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/Models/Category.php';
require_once __DIR__ . '/../includes/Models/Product.php';
require_once __DIR__ . '/../includes/Models/Order.php';
require_once __DIR__ . '/../includes/Models/Payment.php';
require_once __DIR__ . '/../includes/Models/Delivery.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check admin authentication
function isAdminLoggedIn(): bool {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

function requireAdminAuth(): void {
    if (!isAdminLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

// Handle login
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Simple admin credentials (in production, use proper auth with hashed passwords)
    $adminUsers = [
        'admin' => 'ksrguruji@2024',
        'manager' => 'manager@2024',
        'superadmin' => 'super@2024'
    ];
    
    if (isset($adminUsers[$username]) && $adminUsers[$username] === $password) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $username;
        header('Location: index.php');
        exit;
    } else {
        $error = 'Invalid credentials';
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// If not logged in, show login page
if (!isAdminLoggedIn()) {
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KSR GURU JI - Admin Login</title>
    <link rel="stylesheet" href="../assets/css/unified.css">
    <style>
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .login-box {
            background: white;
            padding: 3rem;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 400px;
        }
        .login-logo {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-logo img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
        }
        .login-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-top: 1rem;
        }
        .login-subtitle {
            color: var(--muted);
            margin-top: 0.5rem;
        }
        .form-group {
            margin-bottom: 1.5rem;
        }
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        .form-group input {
            width: 100%;
            padding: 0.875rem 1rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s;
        }
        .form-group input:focus {
            outline: none;
            border-color: var(--primary);
        }
        .btn-login {
            width: 100%;
            padding: 1rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-login:hover {
            background: var(--primary-dark);
        }
        .error-message {
            background: #fee;
            color: #c00;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            text-align: center;
        }
        .demo-credentials {
            margin-top: 1.5rem;
            padding: 1rem;
            background: #f5f5f5;
            border-radius: 8px;
            font-size: 0.875rem;
        }
        .demo-credentials strong {
            display: block;
            margin-bottom: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <div class="login-logo">
                <img src="../assets/logo.png" alt="KSR GURU JI" onerror="this.src='https://ui-avatars.com/api/?name=KSR+GURU+JI&background=667eea&color=fff&size=80'">
                <div class="login-title">KSR GURU JI</div>
                <div class="login-subtitle">Unified Admin Dashboard</div>
            </div>
            
            <?php if ($error): ?>
                <div class="error-message"><?= e($error) ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="action" value="login">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required autocomplete="username">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn-login">Sign In</button>
            </form>
            
            <div class="demo-credentials">
                <strong>Demo Credentials:</strong>
                admin / ksrguruji@2024<br>
                manager / manager@2024<br>
                superadmin / super@2024
            </div>
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}

requireAdminAuth();

// Get stats for dashboard
$db = Database::getInstance();
$categoryModel = new Category($db);
$productModel = new Product($db);
$orderModel = new Order($db);
$paymentModel = new Payment($db);
$deliveryModel = new Delivery($db);

$stats = [
    'categories' => $categoryModel->getCount(),
    'products' => $productModel->getCount(),
    'orders_today' => $orderModel->getCount(['date_from' => date('Y-m-d')]),
    'orders_pending' => $orderModel->getCount(['status' => 'pending']),
    'revenue_today' => $paymentModel->getRevenue(['date_from' => date('Y-m-d')]),
    'revenue_month' => $paymentModel->getRevenue(['date_from' => date('Y-m-01')]),
    'deliveries_pending' => $deliveryModel->getCount(['status' => 'assigned']),
    'deliveries_today' => $deliveryModel->getCount(['date_from' => date('Y-m-d')]),
];

// Recent orders
$recentOrders = $orderModel->getAll(['limit' => 10, 'sort' => 'created_at', 'order' => 'DESC']);

// Low stock products
$lowStock = $productModel->getLowStock(10);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KSR GURU JI - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/unified.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .admin-layout {
            display: grid;
            grid-template-columns: 260px 1fr;
            min-height: 100vh;
        }
        .sidebar {
            background: var(--surface);
            border-right: 1px solid var(--border);
            padding: 1.5rem 1rem;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }
        .sidebar-header {
            padding: 0 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
            margin-bottom: 1rem;
        }
        .sidebar-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .sidebar-title i {
            font-size: 1.5rem;
        }
        .sidebar-nav {
            list-style: none;
        }
        .sidebar-nav li {
            margin-bottom: 0.25rem;
        }
        .sidebar-nav a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--muted);
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.2s;
        }
        .sidebar-nav a:hover,
        .sidebar-nav a.active {
            background: var(--primary-light);
            color: var(--primary);
        }
        .sidebar-nav i {
            width: 20px;
            text-align: center;
        }
        .sidebar-footer {
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border);
        }
        .main-content {
            padding: 2rem;
            background: var(--bg);
        }
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        .page-title {
            font-size: 1.5rem;
            font-weight: 700;
        }
        .user-menu {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .user-info {
            text-align: right;
        }
        .user-name {
            font-weight: 600;
        }
        .user-role {
            font-size: 0.75rem;
            color: var(--muted);
            text-transform: uppercase;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        .stat-icon.blue { background: linear-gradient(135deg, #3b82f6, #1d4ed8); }
        .stat-icon.green { background: linear-gradient(135deg, #22c55e, #16a34a); }
        .stat-icon.orange { background: linear-gradient(135deg, #f97316, #ea580c); }
        .stat-icon.purple { background: linear-gradient(135deg, #a855f7, #9333ea); }
        .stat-icon.red { background: linear-gradient(135deg, #ef4444, #dc2626); }
        .stat-icon.teal { background: linear-gradient(135deg, #14b8a6, #0d9488); }
        .stat-icon.indigo { background: linear-gradient(135deg, #6366f1, #4f46e5); }
        .stat-icon.pink { background: linear-gradient(135deg, #ec4899, #db2777); }
        .stat-content {
            flex: 1;
        }
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text);
        }
        .stat-label {
            font-size: 0.875rem;
            color: var(--muted);
            margin-top: 0.25rem;
        }
        .section {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }
        .section-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .section-title {
            font-size: 1.125rem;
            font-weight: 600;
        }
        .section-body {
            padding: 0;
        }
        .table-responsive {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 1rem 1.5rem;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }
        th {
            background: var(--bg);
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        tr:last-child td {
            border-bottom: none;
        }
        tr:hover td {
            background: var(--bg);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-confirmed { background: #dbeafe; color: #1e40af; }
        .badge-processing { background: #e0e7ff; color: #3730a3; }
        .badge-shipped { background: #fce7f3; color: #9d174d; }
        .badge-delivered { background: #dcfce7; color: #166534; }
        .badge-cancelled { background: #fee2e2; color: #991b1b; }
        .badge-assigned { background: #dbeafe; color: #1e40af; }
        .badge-picked_up { background: #e0e7ff; color: #3730a3; }
        .badge-in_transit { background: #fef3c7; color: #92400e; }
        .badge-completed { background: #dcfce7; color: #166534; }
        .badge-failed { background: #fee2e2; color: #991b1b; }
        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.8125rem;
        }
        .action-btns {
            display: flex;
            gap: 0.5rem;
        }
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--muted);
        }
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            .sidebar {
                position: fixed;
                left: -260px;
                z-index: 100;
                transition: left 0.3s;
                box-shadow: 0 0 0 100vw rgba(0,0,0,0.5);
            }
            .sidebar.open {
                left: 0;
            }
            .sidebar-overlay {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,0.5);
                z-index: 99;
            }
            .sidebar-overlay.open {
                display: block;
            }
            .mobile-menu-btn {
                display: flex;
            }
        }
        .mobile-menu-btn {
            display: none;
            padding: 0.5rem;
            background: none;
            border: none;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <button class="mobile-menu-btn" id="menuToggle" aria-label="Toggle menu">
        <i class="fas fa-bars"></i>
    </button>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <div class="admin-layout">
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-title">
                    <i class="fas fa-crown"></i>
                    KSR GURU JI Admin
                </div>
            </div>
            <nav>
                <ul class="sidebar-nav">
                    <li><a href="index.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="categories.php"><i class="fas fa-tags"></i> Categories</a></li>
                    <li><a href="products.php"><i class="fas fa-box"></i> Products</a></li>
                    <li><a href="orders.php"><i class="fas fa-shopping-cart"></i> Orders</a></li>
                    <li><a href="deliveries.php"><i class="fas fa-truck"></i> Deliveries</a></li>
                    <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payments</a></li>
                    <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                    <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                </ul>
            </nav>
            <div class="sidebar-footer">
                <a href="?logout=1" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 1rem; color: var(--muted); text-decoration: none; border-radius: 8px; transition: all 0.2s;" onmouseover="this.style.background='var(--primary-light)'; this.style.color='var(--primary)'" onmouseout="this.style.background=''; this.style.color='var(--muted)'">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </aside>
        
        <main class="main-content">
            <header class="page-header">
                <h1 class="page-title">Dashboard</h1>
                <div class="user-menu">
                    <div class="user-info">
                        <div class="user-name"><?= e($_SESSION['admin_username'] ?? 'Admin') ?></div>
                        <div class="user-role">Administrator</div>
                    </div>
                </div>
            </header>
            
            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-tags"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['categories']) ?></div>
                        <div class="stat-label">Categories</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-box"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['products']) ?></div>
                        <div class="stat-label">Products</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="fas fa-shopping-cart"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['orders_today']) ?></div>
                        <div class="stat-label">Orders Today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fas fa-clock"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['orders_pending']) ?></div>
                        <div class="stat-label">Pending Orders</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon teal"><i class="fas fa-rupee-sign"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= money($stats['revenue_today']) ?></div>
                        <div class="stat-label">Revenue Today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon indigo"><i class="fas fa-rupee-sign"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= money($stats['revenue_month']) ?></div>
                        <div class="stat-label">Revenue This Month</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon red"><i class="fas fa-truck"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['deliveries_pending']) ?></div>
                        <div class="stat-label">Pending Deliveries</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon pink"><i class="fas fa-truck"></i></div>
                    <div class="stat-content">
                        <div class="stat-value"><?= number_format($stats['deliveries_today']) ?></div>
                        <div class="stat-label">Deliveries Today</div>
                    </div>
                </div>
            </div>
            
            <!-- Recent Orders -->
            <section class="section">
                <div class="section-header">
                    <h2 class="section-title">Recent Orders</h2>
                    <a href="orders.php" class="btn btn-sm">View All</a>
                </div>
                <div class="section-body">
                    <?php if (empty($recentOrders)): ?>
                        <div class="empty-state">
                            <i class="fas fa-shopping-cart"></i>
                            <p>No orders yet</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Items</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentOrders as $order): ?>
                                    <tr>
                                        <td>#<?= e($order['order_number']) ?></td>
                                        <td>
                                            <div style="font-weight: 500;"><?= e($order['customer_name']) ?></div>
                                            <div style="font-size: 0.8125rem; color: var(--muted);"><?= e($order['customer_phone']) ?></div>
                                        </td>
                                        <td><?= e($order['item_count']) ?> items</td>
                                        <td style="font-weight: 600;"><?= money($order['total_amount']) ?></td>
                                        <td><span class="badge badge-<?= e($order['status']) ?>"><?= ucfirst(str_replace('_', ' ', $order['status'])) ?></span></td>
                                        <td>
                                            <span class="badge badge-<?= e($order['payment_status']) ?>">
                                                <?= ucfirst(str_replace('_', ' ', $order['payment_status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= date('M d, Y H:i', strtotime($order['created_at'])) ?></td>
                                        <td>
                                            <div class="action-btns">
                                                <a href="order_detail.php?id=<?= $order['id'] ?>" class="btn btn-sm btn-outline" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="orders.php?action=update_status&id=<?= $order['id'] ?>&status=confirmed" class="btn btn-sm" title="Confirm" onclick="return confirm('Confirm this order?')">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            
            <!-- Low Stock Alert -->
            <?php if (!empty($lowStock)): ?>
            <section class="section">
                <div class="section-header">
                    <h2 class="section-title"><i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i> Low Stock Alert</h2>
                    <a href="products.php?filter=low_stock" class="btn btn-sm">View All</a>
                </div>
                <div class="section-body">
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Current Stock</th>
                                    <th>Min Stock</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lowStock as $product): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 500;"><?= e($product['name']) ?></div>
                                        <?php if (!empty($product['variant'])): ?>
                                            <div style="font-size: 0.8125rem; color: var(--muted);"><?= e($product['variant']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($product['category_name'] ?? 'Uncategorized') ?></td>
                                    <td><span style="color: var(--danger); font-weight: 600;"><?= $product['stock_quantity'] ?></span></td>
                                    <td><?= $product['min_stock_level'] ?></td>
                                    <td>
                                        <a href="products.php?action=edit&id=<?= $product['id'] ?>" class="btn btn-sm btn-outline">
                                            <i class="fas fa-edit"></i> Restock
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <?php endif; ?>
            
        </main>
    </div>
    
    <script>
        // Mobile menu toggle
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        
        menuToggle?.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('open');
        });
        
        overlay?.addEventListener('click', () => {
            sidebar.classList.remove('open');
            overlay.classList.remove('open');
        });
        
        // Close sidebar on link click (mobile)
        document.querySelectorAll('.sidebar-nav a').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 1024) {
                    sidebar.classList.remove('open');
                    overlay.classList.remove('open');
                }
            });
        });
    </script>
</body>
</html>