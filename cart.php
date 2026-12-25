<?php
// ============================================================
// cart.php - Shopping Cart Page (KSR GURU JI - Premium UI)
// ============================================================
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/pricing.php';
require_once __DIR__ . '/includes/coupons.php';
require_once __DIR__ . '/includes/cart_service.php';

ksrEnsureSessionStarted();
$cartPdo = null;
try {
    $cartPdo = getDBConnection();
} catch (Throwable $e) {
    $cartPdo = null;
}

// Initialize & normalize cart
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
$_SESSION['cart'] = ksrNormalizeSessionCartLines($_SESSION['cart']);

// User info
$isLoggedIn = isset($_SESSION['user_id']);
$userName = $isLoggedIn ? ($_SESSION['user_name'] ?? 'User') : '';
$csrfToken = ksrCsrfToken();

// Handle POST actions (form submissions for fallback when JS is off)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? '';
    $postedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if ($postedCsrf !== null && $postedCsrf !== '' && !ksrVerifyCsrfToken((string)$postedCsrf)) {
        setFlash('cart_error', 'Security token expired. Please try again.');
        header('Location: /cart.php');
        exit;
    }

    if ($action === 'update_qty' && isset($_POST['id'], $_POST['qty'])) {
        $id = trim((string)$_POST['id']);
        $qty = (int)$_POST['qty'];
        if ($cartPdo) {
            $upd = ksrCartUpdateItem($cartPdo, $qty <= 0 ? 'remove' : 'update', $id, $qty);
            if (empty($upd['success']) && !empty($upd['error'])) {
                setFlash('cart_error', (string)$upd['error']);
            }
        }
        header('Location: /cart.php');
        exit;
    }

    if ($action === 'remove' && isset($_POST['id'])) {
        $id = trim((string)$_POST['id']);
        if ($cartPdo) {
            ksrCartUpdateItem($cartPdo, 'remove', $id, 0);
        }
        header('Location: /cart.php');
        exit;
    }

    if ($action === 'clear') {
        if ($cartPdo) {
            ksrCartUpdateItem($cartPdo, 'clear', '', 0);
        } else {
            $_SESSION['cart'] = [];
        }
        header('Location: /cart.php');
        exit;
    }

    // ── Coupon: apply ──────────────────────────────────────────
    if ($action === 'apply_coupon' && isset($_POST['coupon_code'])) {
        $code = strtoupper(trim((string)$_POST['coupon_code']));
        try {
            $couponPdo = $cartPdo ?: getDBConnection();
            $cartSubtotal = (float)array_sum(array_map(
                fn($item) => (float)($item['price'] ?? 0) * (int)($item['qty'] ?? 1),
                $_SESSION['cart']
            ));
            $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $res = ksrValidateCoupon($couponPdo, $code, $cartSubtotal, $uid);
            if (!$res['valid'] || !$res['coupon']) {
                $_SESSION['coupon_error'] = $res['error'] ?: 'Invalid or expired coupon code.';
                unset($_SESSION['applied_coupon']);
            } else {
                $_SESSION['applied_coupon'] = [
                    'id'       => $res['coupon']['id'],
                    'code'     => $res['coupon']['code'],
                    'discount' => $res['discount'],
                    'type'     => $res['coupon']['discount_type'],
                    'value'    => $res['coupon']['discount_value'],
                ];
                $_SESSION['coupon_error'] = '';
            }
        } catch (Throwable $e) {
            $_SESSION['coupon_error'] = 'Could not apply coupon. Please try again.';
        }
        header('Location: /cart.php');
        exit;
    }

    // ── Coupon: remove ─────────────────────────────────────────
    if ($action === 'remove_coupon') {
        unset($_SESSION['applied_coupon']);
        $_SESSION['coupon_error'] = '';
        header('Location: /cart.php');
        exit;
    }
}

$cartErrorMsg = (string)getFlash('cart_error', '');

// Calculate authoritative totals via cart_service
$cartState = ksrCartGetState($cartPdo);
$cartItems = $cartState['cart'];
$cartCount = (int)$cartState['cartCount'];
$cartTotal = (float)$cartState['cartTotal'];
$deliveryFee = (float)$cartState['deliveryCharge'];
$couponDiscount = (float)$cartState['discount'];
$grandTotal = (float)$cartState['grandTotal'];
$stockWarnings = $cartState['stock_warnings'] ?? [];

$appliedCoupon = $_SESSION['applied_coupon'] ?? null;
$couponError = $_SESSION['coupon_error'] ?? ($cartState['coupon_error'] ?? '');
unset($_SESSION['coupon_error']); // show once

// Build WhatsApp text for direct order (shop + delivery)
$waText = "Namaste KSR GURU JI! I would like to order the following items from my cart:%0A";
foreach ($cartItems as $ci) {
    $variantPart = !empty($ci['variant']) ? " (" . $ci['variant'] . ")" : "";
    $itemSubtotal = (float)($ci['price'] ?? 0) * (int)($ci['qty'] ?? 1);
    $waText .= "• " . urlencode($ci['name'] . $variantPart) . " x " . $ci['qty'] . " (₹" . number_format($itemSubtotal, 2) . ")%0A";
}
$waText .= "%0AItems Subtotal: ₹" . number_format($cartTotal, 2);
$waText .= "%0ADelivery Charge: ₹" . number_format($deliveryFee, 2);
$waText .= "%0AGrand Total: ₹" . number_format($grandTotal, 2);
$waText .= "%0APayment Method: Cash on Delivery / UPI";
$waText .= "%0A%0A⚠️ Note: Price will be change customer will be support.";
$waText .= "%0AKindly confirm and dispatch to Delivery Boy: 8088584421 (Primary) / 8762474406 (Backup)";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5, user-scalable=yes" />
    <title>Your Cart (<?php echo $cartCount; ?>) · KSR GURU JI</title>
    <meta name="description" content="Review your KSR GURU JI cart, update quantities, and check out — B2C retail and B2B wholesale." />
    <!-- PWA / WebToNative -->
    <link rel="manifest" href="/manifest.json" />
    <meta name="theme-color" content="#0f7b3a" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="KSR Guru Ji" />
        <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="icon" type="image/x-icon" href="/favicon.ico" />
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon.png" />
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png" />
    <link rel="apple-touch-icon" href="/icon-192.png" />
    <link rel="apple-touch-icon" sizes="180x180" href="/icon-180.jpg" />
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <!-- Google Fonts: Inter + Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/index.css?v=1.5" />
    <link rel="stylesheet" href="/cart-checkout.css?v=1.2" />
    <link rel="stylesheet" href="/mobile-app.css?v=3.0" />

    <style>
        :root {
            --ksr-primary: #0f7b3a;
            --ksr-primary-light: #1ea85a;
            --ksr-accent: #f59e0b;
            --ksr-bg: #f8fafc;
            --ksr-card-bg: #ffffff;
            --ksr-border: #e2e8f0;
            --ksr-text-main: #0f172a;
            --ksr-text-muted: #64748b;
        }

        [data-theme="dark"] {
            --ksr-bg: #0b1322;
            --ksr-card-bg: #142036;
            --ksr-border: #1e293b;
            --ksr-text-main: #f8fafc;
            --ksr-text-muted: #94a3b8;
        }

        .cart-checkout-stepper {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 20px 0 28px;
            gap: 12px;
        }

        .stepper-step {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--ksr-text-muted);
        }

        .stepper-step.active {
            color: var(--ksr-primary);
        }

        .stepper-num {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--ksr-border);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--ksr-text-main);
        }

        .stepper-step.active .stepper-num {
            background: linear-gradient(135deg, var(--ksr-primary), var(--ksr-primary-light));
            color: #ffffff;
            box-shadow: 0 4px 10px rgba(15, 123, 58, 0.25);
        }

        .stepper-divider {
            width: 36px;
            height: 2px;
            background: var(--ksr-border);
        }

        .free-delivery-meter {
            background: linear-gradient(135deg, rgba(15, 123, 58, 0.08), rgba(30, 168, 90, 0.12));
            border: 1px solid rgba(15, 123, 58, 0.25);
            border-radius: 12px;
            padding: 14px 18px;
            margin-bottom: 24px;
        }

        .meter-text {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-weight: 600;
            font-size: 0.92rem;
            color: var(--ksr-text-main);
            margin-bottom: 8px;
        }

        .meter-bar-track {
            width: 100%;
            height: 8px;
            background: rgba(0, 0, 0, 0.08);
            border-radius: 6px;
            overflow: hidden;
        }

        .meter-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981, #059669);
            border-radius: 6px;
            transition: width 0.4s ease;
        }

        .cart-grid-layout {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 28px;
            align-items: start;
        }

        @media (max-width: 992px) {
            .cart-grid-layout {
                grid-template-columns: 1fr;
            }
        }

        .cart-items-card {
            background: var(--ksr-card-bg);
            border: 1px solid var(--ksr-border);
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
        }

        .cart-order-summary-card {
            background: var(--ksr-card-bg);
            border: 1px solid var(--ksr-border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
            position: sticky;
            top: 90px;
        }

        .summary-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--ksr-border);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            font-size: 0.95rem;
            color: var(--ksr-text-muted);
        }

        .summary-row strong,
        .summary-row.total {
            color: var(--ksr-text-main);
            font-weight: 700;
        }

        .summary-row.total {
            font-size: 1.3rem;
            border-top: 2px dashed var(--ksr-border);
            padding-top: 14px;
            margin-top: 14px;
        }

        .checkout-main-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #0f7b3a, #1ea85a);
            color: #ffffff;
            font-size: 1.05rem;
            font-weight: 700;
            border-radius: 12px;
            text-decoration: none;
            box-shadow: 0 6px 18px rgba(15, 123, 58, 0.3);
            transition: all 0.25s ease;
            border: none;
            cursor: pointer;
            margin-top: 16px;
        }

        .checkout-main-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(15, 123, 58, 0.4);
            color: #ffffff;
        }

        .whatsapp-order-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 12px;
            background: #25d366;
            color: #ffffff;
            font-size: 0.95rem;
            font-weight: 600;
            border-radius: 12px;
            text-decoration: none;
            margin-top: 10px;
            transition: background 0.2s ease;
        }

        .whatsapp-order-btn:hover {
            background: #1eb956;
            color: #ffffff;
        }

        .trust-badge-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 20px;
            padding-top: 18px;
            border-top: 1px solid var(--ksr-border);
        }

        .trust-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.78rem;
            color: var(--ksr-text-muted);
            line-height: 1.3;
        }

        .trust-item i {
            color: var(--ksr-primary);
            font-size: 1rem;
        }

        .cart-item-row {
            display: grid;
            grid-template-columns: 80px 1fr auto;
            gap: 16px;
            padding: 16px 0;
            border-bottom: 1px solid var(--ksr-border);
            align-items: center;
        }

        .cart-item-row:last-child {
            border-bottom: none;
        }

        .cart-item-thumb {
            width: 80px;
            height: 80px;
            border-radius: 12px;
            background: var(--ksr-bg);
            border: 1px solid var(--ksr-border);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .cart-item-thumb img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 4px;
        }

        .qty-stepper {
            display: inline-flex;
            align-items: center;
            background: var(--ksr-bg);
            border: 1px solid var(--ksr-border);
            border-radius: 8px;
            overflow: hidden;
        }

        .qty-stepper button {
            width: 32px;
            height: 32px;
            border: none;
            background: transparent;
            font-size: 1rem;
            cursor: pointer;
            color: var(--ksr-text-main);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }

        .qty-stepper button:hover {
            background: rgba(0, 0, 0, 0.05);
        }

        .qty-stepper span {
            min-width: 32px;
            text-align: center;
            font-weight: 700;
            font-size: 0.95rem;
            color: var(--ksr-text-main);
        }

        .cart-actions-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--ksr-border);
        }

        .quick-category-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 28px;
        }

        .quick-cat-card {
            background: var(--ksr-card-bg);
            border: 1px solid var(--ksr-border);
            border-radius: 14px;
            padding: 18px;
            text-align: center;
            text-decoration: none;
            color: var(--ksr-text-main);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
            transition: transform 0.2s ease, border-color 0.2s ease;
        }

        .quick-cat-card:hover {
            transform: translateY(-3px);
            border-color: var(--ksr-primary);
        }

        .quick-cat-icon {
            font-size: 2rem;
            margin-bottom: 8px;
            display: inline-block;
        }

        .quick-cat-title {
            font-weight: 700;
            font-size: 0.95rem;
            margin-bottom: 4px;
        }

        .quick-cat-sub {
            font-size: 0.78rem;
            color: var(--ksr-text-muted);
        }

        /* ── Cart mobile responsive ── */
        @media (max-width: 640px) {
            .cart-item-row {
                grid-template-columns: 64px 1fr;
                grid-template-rows: auto auto;
                gap: 10px;
            }
            .cart-item-thumb {
                width: 64px;
                height: 64px;
                border-radius: 10px;
            }
            .cart-item-actions {
                grid-column: 1 / -1;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
        }

        @media (max-width: 480px) {
            html, body { overflow-x: hidden; }
            .trust-badge-row { grid-template-columns: 1fr; }
            .cart-checkout-stepper { gap: 4px; font-size: 0.75rem; }
            .stepper-divider { min-width: 20px; }
            .qty-stepper button { width: 32px; height: 32px; font-size: 0.95rem; }
            .quick-cat-grid { grid-template-columns: 1fr 1fr; }
        }

        @media (max-width: 360px) {
            .cart-item-row { gap: 8px; }
            .cart-item-thumb { width: 54px; height: 54px; }
            .quick-cat-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>

<body>

    <!-- ===== HEADER ===== -->
    <header class="header">
        <div class="container">
            <nav class="navbar">
                <div class="logo-container" onclick="window.location.href='/index.php'" style="cursor: pointer; display: flex; align-items: center; gap: 12px;">
                    <div class="logo-image" style="width: 42px; height: 42px; background: linear-gradient(135deg, #0f7b3a, #1ea85a); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 8px rgba(15, 123, 58, 0.15); flex-shrink: 0; border: 1.5px solid rgba(255, 255, 255, 0.8);">
                        <img src="/company_logo.jpg" alt="KSR GURU JI Logo" style="max-width: 85%; max-height: 85%; object-fit: contain; border-radius: 50%;" onerror="this.style.display='none';this.parentElement.innerHTML='🛒';" />
                    </div>
                    <div class="logo-text">
                        <span class="logo-brand" style="font-family: 'Poppins', sans-serif; font-size: 1.25rem; font-weight: 800; background: linear-gradient(135deg, #0f7b3a, #1ea85a); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; display: block; line-height: 1.1;">KSR GURU JI</span>
                        <span class="logo-tagline" style="font-family: 'Inter', sans-serif; font-size: 0.72rem; color: var(--text-muted); font-weight: 600; display: block; line-height: 1.2;">Your Cart · ನಿಮ್ಮ ಬುಟ್ಟಿ</span>
                    </div>
                </div>

                <div class="nav-links" id="navLinks">
                    <a href="/index.php" class="nav-link"><i class="fas fa-home"></i> Home</a>
                    <a href="/WhatsApp/telehealth/medicine/tablet.php" class="nav-link"><i class="fa-solid fa-pills"></i> Tablets (3,689+)</a>
                    <a href="/WhatsApp/telehealth/index.php" class="nav-link"><i class="fa-solid fa-stethoscope"></i> Telehealth</a>
                    <div class="user-dropdown">
                        <button class="user-btn" aria-label="Account menu"><i class="fas fa-user"></i></button>
                        <div class="dropdown-content">
                            <?php if ($isLoggedIn): ?>
                                <a href="/profile.php"><i class="fas fa-user-circle"></i> My Profile</a>
                                <a href="/logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                            <?php else: ?>
                                <a href="/login.php"><i class="fas fa-sign-in-alt"></i> Login</a>
                                <a href="/register.php"><i class="fas fa-user-plus"></i> Register</a>
                            <?php endif; ?>
                            <a href="/admin/index.php"><i class="fas fa-user-cog"></i> Admin</a>
                            <a href="/delivery/index.php"><i class="fas fa-truck"></i> Delivery</a>
                        </div>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 8px;">
                    <button class="theme-toggle" id="themeToggle" aria-label="Toggle theme">
                        <span id="themeIcon">🌙</span>
                    </button>
                    <div class="mobile-menu-btn" id="mobileMenuBtn"><i class="fas fa-bars"></i></div>
                </div>
            </nav>
        </div>
    </header>

    <h1 class="visually-heading" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);border:0;">Your Cart · KSR GURU JI</h1>

    <div class="container" style="max-width: 1200px; margin: 0 auto; padding: 0 16px 60px;">

        <!-- Checkout Stepper -->
        <div class="cart-checkout-stepper">
            <div class="stepper-step active">
                <span class="stepper-num"><i class="fas fa-check" style="font-size: 0.75rem;"></i></span>
                <span>Cart (ನಿಮ್ಮ ಬುಟ್ಟಿ)</span>
            </div>
            <div class="stepper-divider"></div>
            <div class="stepper-step">
                <span class="stepper-num">2</span>
                <span>Address</span>
            </div>
            <div class="stepper-divider"></div>
            <div class="stepper-step">
                <span class="stepper-num">3</span>
                <span>Payment</span>
            </div>
        </div>

        <?php if ($cartErrorMsg !== ''): ?>
            <div style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;border-radius:12px;padding:12px 16px;margin-bottom:16px;font-weight:600;">
                ⚠️ <?= htmlspecialchars($cartErrorMsg) ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($stockWarnings)): ?>
            <div style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;border-radius:12px;padding:12px 16px;margin-bottom:16px;font-size:.92rem;">
                <?php foreach ($stockWarnings as $sw): ?>
                    <div>⚠️ <?= htmlspecialchars((string)$sw) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>
            <!-- Empty Cart View -->
            <div class="cart-empty" style="max-width: 650px; margin: 30px auto; text-align: center; background: var(--ksr-card-bg); border: 1px solid var(--ksr-border); border-radius: 20px; padding: 48px 24px;">
                <div style="width: 80px; height: 80px; margin: 0 auto 20px; border-radius: 50%; background: rgba(15, 123, 58, 0.1); display: flex; align-items: center; justify-content: center; font-size: 2.5rem; color: var(--ksr-primary);">
                    🛒
                </div>
                <h2 style="font-size: 1.6rem; font-weight: 800; margin-bottom: 8px; color: var(--ksr-text-main);">Your Cart is Empty</h2>
                <p style="color: var(--ksr-text-muted); font-size: 0.95rem; margin-bottom: 24px;">ನಿಮ್ಮ ಬುಟ್ಟಿ ಖಾಲಿಯಾಗಿದೆ. Add fresh groceries or medicines to get started.</p>
                <a href="/index.php" class="btn-primary" style="display: inline-flex; align-items: center; gap: 8px; padding: 12px 28px; border-radius: 12px; background: linear-gradient(135deg, #0f7b3a, #1ea85a); color: #fff; text-decoration: none; font-weight: 700;">
                    <i class="fas fa-arrow-left"></i> Start Shopping
                </a>

                <div style="margin-top: 36px; text-align: left;">
                    <h3 style="font-size: 1rem; font-weight: 700; color: var(--ksr-text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 14px;">Popular Departments</h3>
                    <div class="quick-category-grid">
                        <a href="/WhatsApp/telehealth/medicine/tablet.php" class="quick-cat-card">
                            <span class="quick-cat-icon">💊</span>
                            <div class="quick-cat-title">Medicines & Tablets</div>
                            <div class="quick-cat-sub">3,689+ Ayurvedic & Health items</div>
                        </a>
                        <a href="/categories/vegetables-fruits.php" class="quick-cat-card">
                            <span class="quick-cat-icon">🥦</span>
                            <div class="quick-cat-title">Fruits & Vegetables</div>
                            <div class="quick-cat-sub">Fresh from local farms</div>
                        </a>
                        <a href="/categories/grains.php" class="quick-cat-card">
                            <span class="quick-cat-icon">🌾</span>
                            <div class="quick-cat-title">Grains & Staples</div>
                            <div class="quick-cat-sub">Rice, Atta, Dals & Pulses</div>
                        </a>
                        <a href="/categories/personal-care.php" class="quick-cat-card">
                            <span class="quick-cat-icon">🧴</span>
                            <div class="quick-cat-title">Personal Care</div>
                            <div class="quick-cat-sub">Soaps, oils & wellness</div>
                        </a>
                    </div>
                </div>
            </div>

        <?php else: ?>

            <!-- Express Delivery Banner -->
            <div class="free-delivery-meter" id="deliveryBanner" style="background: linear-gradient(135deg, rgba(15, 123, 58, 0.08), rgba(30, 168, 90, 0.12)); border: 1px solid rgba(15, 123, 58, 0.25); border-radius: 12px; padding: 14px 18px; margin-bottom: 24px;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <span style="font-size: 1.4rem;">⚡</span>
                        <div>
                            <div style="font-weight: 700; font-size: 0.95rem; color: var(--ksr-text-main);">Superfast Express Delivery (Within 45 Mins)</div>
                            <div style="font-size: 0.8rem; color: var(--ksr-text-muted);">Fresh from store to your doorstep across Karavalli &amp; Bangalore</div>
                        </div>
                    </div>
                    <span style="background: var(--ksr-primary); color: #ffffff; padding: 4px 12px; border-radius: 20px; font-size: 0.82rem; font-weight: 700;">
                        ₹<?php echo number_format($deliveryFee, 2); ?> Flat Fee
                    </span>
                </div>
            </div>

            <!-- Two-Column Cart Layout -->
            <div class="cart-grid-layout" id="cartContainer">

                <!-- Left Column: Cart Items -->
                <div class="cart-items-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; padding-bottom: 12px; border-bottom: 1px solid var(--ksr-border);">
                        <h2 style="font-size: 1.25rem; font-weight: 800; margin: 0; color: var(--ksr-text-main);">
                            Shopping Bag (<span id="cartCountHeader"><?php echo $cartCount; ?></span> items)
                        </h2>
                        <button class="btn-clear" id="clearCartBtn" style="background: none; border: none; color: #ef4444; font-size: 0.88rem; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                            <i class="fas fa-trash-alt"></i> Clear All
                        </button>
                    </div>

                    <div class="cart-items-container">
                        <?php foreach ($cartItems as $item): ?>
                            <?php
                            $itemPrice = (float)$item['price'];
                            $itemQty = (int)$item['qty'];
                            $itemSubtotal = $itemPrice * $itemQty;
                            $nameStr = $item['name'];
                            $knStr = $item['kn'] ?? '';
                            $showKn = !empty($knStr) && strcasecmp(trim($nameStr), trim($knStr)) !== 0;
                            ?>
                            <div class="cart-item-row" data-id="<?php echo htmlspecialchars($item['id']); ?>" data-price="<?php echo $itemPrice; ?>">
                                <!-- Thumbnail -->
                                <div class="cart-item-thumb">
                                    <?php if (!empty($item['image'])): ?>
                                        <img src="<?php echo htmlspecialchars(normalizeImagePath($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" onerror="this.style.display='none';this.parentElement.innerHTML='🛒';" />
                                    <?php else: ?>
                                        <span style="font-size: 2rem;">🛒</span>
                                    <?php endif; ?>
                                </div>

                                <!-- Details -->
                                <div class="cart-item-info">
                                    <h4 style="font-size: 1rem; font-weight: 700; margin: 0 0 4px; color: var(--ksr-text-main); line-height: 1.3;">
                                        <?php echo htmlspecialchars($item['name']); ?>
                                    </h4>
                                    <?php if ($showKn): ?>
                                        <div style="font-size: 0.82rem; color: #059669; font-weight: 600; margin-bottom: 4px;">
                                            <?php echo htmlspecialchars($item['kn']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($item['variant'])): ?>
                                        <span style="display: inline-block; background: rgba(15, 123, 58, 0.08); color: var(--ksr-primary); font-size: 0.75rem; font-weight: 600; padding: 2px 8px; border-radius: 4px; margin-bottom: 6px;">
                                            <?php echo htmlspecialchars($item['variant']); ?>
                                        </span>
                                    <?php endif; ?>
                                    <div style="font-weight: 700; font-size: 0.95rem; color: var(--ksr-text-main);">
                                        ₹<?php echo number_format($itemPrice, 2); ?>
                                    </div>
                                </div>

                                <!-- Qty & Total -->
                                <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 8px;">
                                    <div style="font-weight: 800; font-size: 1.1rem; color: var(--ksr-primary);" id="total-<?php echo htmlspecialchars($item['id']); ?>">
                                        ₹<?php echo number_format($itemSubtotal, 2); ?>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <div class="qty-stepper">
                                            <button type="button" data-action="decr" data-id="<?php echo htmlspecialchars($item['id']); ?>" aria-label="Decrease quantity">−</button>
                                            <span id="qty-<?php echo htmlspecialchars($item['id']); ?>"><?php echo $itemQty; ?></span>
                                            <button type="button" data-action="incr" data-id="<?php echo htmlspecialchars($item['id']); ?>" aria-label="Increase quantity">+</button>
                                        </div>
                                        <button type="button" class="remove-btn" data-action="remove" data-id="<?php echo htmlspecialchars($item['id']); ?>" aria-label="Remove item" style="background: none; border: none; color: #94a3b8; font-size: 0.95rem; cursor: pointer; padding: 6px;">
                                            <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="cart-actions-bar">
                        <a href="/index.php" style="display: inline-flex; align-items: center; gap: 8px; color: var(--ksr-primary); text-decoration: none; font-weight: 700; font-size: 0.92rem;">
                            <i class="fas fa-arrow-left"></i> Continue Shopping
                        </a>
                        <span style="font-size: 0.85rem; color: var(--ksr-text-muted);">
                            <i class="fas fa-truck" style="color: var(--ksr-primary);"></i> Flat Express Delivery: ₹15.00
                        </span>
                    </div>
                </div>

                <!-- Right Column: Order Summary -->
                <div class="cart-order-summary-card">
                    <div class="summary-title">
                        <i class="fas fa-file-invoice-dollar" style="color: var(--ksr-primary);"></i> Order Summary
                    </div>

                    <div class="summary-row">
                        <span>Items Subtotal (<span id="summaryCount"><?php echo $cartCount; ?></span> items)</span>
                        <span id="summarySubtotal" style="font-weight: 600;">₹<?php echo number_format($cartTotal, 2); ?></span>
                    </div>

                    <div class="summary-row">
                        <span>Delivery Charges (Flat Fee)</span>
                        <span id="summaryDelivery" style="font-weight: 600; color: var(--ksr-text-main);">
                            ₹<?php echo number_format($deliveryFee, 2); ?>
                        </span>
                    </div>

                    <div class="summary-row">
                        <span>GST / Estimated Taxes</span>
                        <span style="color: #10b981; font-weight: 600;">Included</span>
                    </div>

                    <!-- ── Coupon Code ─────────────────────────── -->
                    <?php if (!empty($couponError)): ?>
                    <div style="background:#fff0f0;color:#c0392b;border-radius:8px;padding:8px 12px;font-size:.85rem;margin-bottom:10px;">
                        ❌ <?= htmlspecialchars($couponError) ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($appliedCoupon): ?>
                    <div style="background:#e8f5ee;border-radius:8px;padding:8px 12px;font-size:.9rem;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;">
                        <span>🎟️ <strong><?= htmlspecialchars($appliedCoupon['code']) ?></strong> applied</span>
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="action" value="remove_coupon">
                            <button style="background:none;border:none;color:#c0392b;cursor:pointer;font-size:.85rem;" type="submit">✕ Remove</button>
                        </form>
                    </div>
                    <div class="summary-row" style="color:#0f7b3a;">
                        <span>Coupon Discount</span>
                        <span id="summaryDiscount" style="font-weight:700;">– ₹<?= number_format($couponDiscount, 2) ?></span>
                    </div>
                    <?php else: ?>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;font-size:.82rem;">
                        <span style="color:#64748b;font-weight:600;">Have a promo code?</span>
                        <a href="/offers.php" style="color:#0f7b3a;font-weight:700;text-decoration:none;">View Offers →</a>
                    </div>
                    <form method="POST" style="display:flex;gap:8px;margin-bottom:14px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="apply_coupon">
                        <input type="text" name="coupon_code" placeholder="Enter coupon code"
                               style="flex:1;padding:9px 12px;border:1.5px solid #ddd;border-radius:9px;font-size:.9rem;text-transform:uppercase;">
                        <button type="submit"
                                style="padding:9px 16px;background:#0f7b3a;color:#fff;border:none;border-radius:9px;font-weight:700;cursor:pointer;white-space:nowrap;">
                            Apply
                        </button>
                    </form>
                    <?php endif; ?>
                    <!-- ─────────────────────────────────────────── -->

                    <div class="summary-row total">
                        <span>Grand Total</span>
                        <span id="summaryGrandTotal" style="color: var(--ksr-primary); font-size: 1.4rem;">
                            ₹<?php echo number_format($grandTotal, 2); ?>
                        </span>
                    </div>

                    <!-- Checkout Button -->
                    <a href="checkout.php" class="checkout-main-btn" id="checkoutBtn">
                        <i class="fas fa-lock"></i> Proceed to Checkout
                    </a>

                    <!-- Direct WhatsApp Order -->
                    <a href="https://wa.me/918088584421?text=<?php echo $waText; ?>" target="_blank" class="whatsapp-order-btn" title="Order directly on WhatsApp">
                        <i class="fab fa-whatsapp" style="font-size: 1.15rem;"></i> Order via WhatsApp
                    </a>

                    <!-- Trust Signals -->
                    <div class="trust-badge-row">
                        <div class="trust-item">
                            <i class="fas fa-shield-alt"></i>
                            <span>100% Genuine Ayurvedic & Groceries</span>
                        </div>
                        <div class="trust-item">
                            <i class="fas fa-truck-fast"></i>
                            <span>Fast Doorstep Delivery</span>
                        </div>
                        <div class="trust-item">
                            <i class="fas fa-money-bill-wave"></i>
                            <span>Cash on Delivery Available</span>
                        </div>
                        <div class="trust-item">
                            <i class="fas fa-headset"></i>
                            <span>Support via Call & WhatsApp</span>
                        </div>
                    </div>
                </div>

            </div>

        <?php endif; ?>

    </div>

    <!-- ===== FOOTER ===== -->
    <footer class="footer">
        <div class="container">
            <p>&copy; 2026 KSR GURU JI. All rights reserved.</p>
            <div class="footer-links">
                <a href="/support.php">KSR GURU JI: TrustCenter</a>
                <a href="/WhatsApp/telehealth/medicine/tablet.php">Pharmacy Tablets</a>
                <a href="/WhatsApp/telehealth/index.php">Telehealth Consultation</a>
            </div>
        </div>
    </footer>

    <!-- ============================================================ -->
    <!-- ===== JAVASCRIPT: Robust AJAX cart operations ===== -->
    <!-- ============================================================ -->
    <script>
        (function() {
            const cartContainer = document.getElementById('cartContainer');
            const clearCartBtn = document.getElementById('clearCartBtn');
            const DELIVERY_CHARGE = <?php echo json_encode((float)KSR_DELIVERY_CHARGE); ?>;
            let csrfToken = <?php echo json_encode($csrfToken); ?>;
            let mutationInFlight = false;
            const LOCAL_CART_KEYS = [
                'ksr_air_freshener_cart', 'karavalliCartWeightExtended', 'glowCartNew',
                'breakfastCart', 'dryfruits_cart_variants', 'graincompactCart', 'grainCompactCart',
                'cleanHomeCart', 'coldHomeCart', 'suggestionCart', 'dishwashCart', 'healthCart',
                'hairCart', 'homeCareCart', 'frozenCart', 'spicesCartWeight', 'stationeryCart',
                'petCart', 'snacksCart', 'poojaCart', 'picklesCart', 'plasticsCart',
                'pulsesCart', 'pureOilsCart', 'freshdairy_cart2', 'kitchenwareCart'
            ];

            function pruneLocalStorageItem(removedId, removedName, clearAll) {
                if (typeof localStorage === 'undefined') return;
                LOCAL_CART_KEYS.forEach(function(key) {
                    try {
                        if (clearAll) {
                            localStorage.removeItem(key);
                            return;
                        }
                        const raw = localStorage.getItem(key);
                        if (!raw) return;
                        const parsed = JSON.parse(raw);
                        if (!Array.isArray(parsed)) return;
                        const baseRemoved = String(removedId || '').split(':')[0];
                        const filtered = parsed.filter(function(entry) {
                            if (!entry || typeof entry !== 'object') return false;
                            const eid = String(entry.id || entry.product_id || '');
                            const eBase = eid.split(':')[0];
                            if (eid === String(removedId) || (baseRemoved && eBase === baseRemoved)) return false;
                            if (removedName && entry.name && String(entry.name).toLowerCase() === String(removedName).toLowerCase()) return false;
                            return true;
                        });
                        if (filtered.length !== parsed.length) {
                            localStorage.setItem(key, JSON.stringify(filtered));
                        }
                    } catch (e) {}
                });
            }

            // Toast helper
            function showToast(message, type = 'success') {
                const existing = document.querySelector('.cart-toast');
                if (existing) existing.remove();

                const toast = document.createElement('div');
                toast.className = 'cart-toast';
                toast.style.cssText = `
                    position: fixed;
                    bottom: 24px;
                    left: 50%;
                    transform: translateX(-50%);
                    background: ${type === 'success' ? '#0f7b3a' : (type === 'error' ? '#ef4444' : '#1e293b')};
                    color: #ffffff;
                    padding: 12px 24px;
                    border-radius: 50px;
                    font-weight: 600;
                    font-size: 0.92rem;
                    z-index: 9999;
                    box-shadow: 0 10px 25px rgba(0,0,0,0.25);
                    transition: opacity 0.3s ease;
                `;
                toast.innerText = message;
                document.body.appendChild(toast);
                setTimeout(() => {
                    toast.style.opacity = '0';
                    setTimeout(() => toast.remove(), 300);
                }, 2200);
            }

            // Safe parser for JSON responses
            function parseJsonSafely(text) {
                try {
                    const idx = text.indexOf('{');
                    if (idx !== -1) {
                        return JSON.parse(text.substring(idx));
                    }
                } catch (e) {
                    console.warn('JSON parsing error:', e, text);
                }
                return null;
            }

            // Update UI elements based on authoritative server response
            function updateCartUIFromServer(data) {
                const cart = Array.isArray(data.cart) ? data.cart : [];
                const totalQty = typeof data.cartCount === 'number'
                    ? data.cartCount
                    : cart.reduce((sum, i) => sum + (parseInt(i.qty, 10) || 0), 0);
                const subtotal = typeof data.cartTotal === 'number'
                    ? data.cartTotal
                    : cart.reduce((sum, i) => sum + (parseFloat(i.price || 0) * (parseInt(i.qty, 10) || 0)), 0);
                const deliveryFee = typeof data.deliveryCharge === 'number'
                    ? data.deliveryCharge
                    : (subtotal > 0 ? DELIVERY_CHARGE : 0.00);
                const discount = typeof data.discount === 'number' ? data.discount : 0.00;
                const grandTotal = typeof data.grandTotal === 'number'
                    ? data.grandTotal
                    : Math.max(0, subtotal + deliveryFee - discount);

                if (data.csrf_token) csrfToken = data.csrf_token;

                const headerCount = document.getElementById('cartCountHeader');
                if (headerCount) headerCount.innerText = totalQty;
                const summaryCount = document.getElementById('summaryCount');
                if (summaryCount) summaryCount.innerText = totalQty;

                const summarySubtotal = document.getElementById('summarySubtotal');
                if (summarySubtotal) summarySubtotal.innerText = '₹' + subtotal.toFixed(2);

                const summaryDelivery = document.getElementById('summaryDelivery');
                if (summaryDelivery) summaryDelivery.innerText = '₹' + deliveryFee.toFixed(2);

                const summaryDiscount = document.getElementById('summaryDiscount');
                if (summaryDiscount) summaryDiscount.innerText = '– ₹' + discount.toFixed(2);

                const summaryGrandTotal = document.getElementById('summaryGrandTotal');
                if (summaryGrandTotal) summaryGrandTotal.innerText = '₹' + grandTotal.toFixed(2);

                if (cart.length === 0 || totalQty === 0) {
                    window.location.reload();
                }
            }

            // Update item quantity
            function updateCartQty(id, qty) {
                if (mutationInFlight) return;
                mutationInFlight = true;
                const formData = new FormData();
                formData.append('action', qty <= 0 ? 'remove' : 'update');
                formData.append('id', id);
                formData.append('qty', qty);
                if (csrfToken) formData.append('csrf_token', csrfToken);

                fetch('/update_cart.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
                    }
                })
                .then(res => res.text())
                .then(text => {
                    const data = parseJsonSafely(text);
                    if (data && data.csrf_token) csrfToken = data.csrf_token;
                    if (data && data.success) {
                        const qtySpan = document.getElementById('qty-' + id);
                        if (qtySpan) qtySpan.innerText = qty;

                        const itemRow = document.querySelector(`.cart-item-row[data-id="${CSS.escape ? CSS.escape(id) : id}"]`);
                        const itemTitle = itemRow ? (itemRow.querySelector('h4')?.innerText || '') : '';
                        if (itemRow) {
                            const price = parseFloat(itemRow.getAttribute('data-price') || 0);
                            const rowTotal = document.getElementById('total-' + id);
                            if (rowTotal) rowTotal.innerText = '₹' + (price * qty).toFixed(2);

                            if (qty <= 0) {
                                itemRow.remove();
                                pruneLocalStorageItem(id, itemTitle, false);
                            }
                        }

                        updateCartUIFromServer(data);
                        showToast(qty <= 0 ? 'Item removed' : 'Cart updated');
                    } else if (data && data.error) {
                        showToast(data.error, 'error');
                    } else {
                        window.location.reload();
                    }
                })
                .catch(err => {
                    console.error('Update cart error:', err);
                    window.location.reload();
                })
                .finally(() => {
                    mutationInFlight = false;
                });
            }

            // Remove cart item
            function removeCartItem(id) {
                if (mutationInFlight) return;
                mutationInFlight = true;
                const itemRow = document.querySelector(`.cart-item-row[data-id="${CSS.escape ? CSS.escape(id) : id}"]`);
                const itemTitle = itemRow ? (itemRow.querySelector('h4')?.innerText || '') : '';
                const formData = new FormData();
                formData.append('action', 'remove');
                formData.append('id', id);
                if (csrfToken) formData.append('csrf_token', csrfToken);

                fetch('/update_cart.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
                    }
                })
                .then(res => res.text())
                .then(text => {
                    const data = parseJsonSafely(text);
                    if (data && data.csrf_token) csrfToken = data.csrf_token;
                    if (data && data.success) {
                        if (itemRow) itemRow.remove();
                        pruneLocalStorageItem(id, itemTitle, false);
                        updateCartUIFromServer(data);
                        showToast('Item removed from cart');
                    } else if (data && data.error) {
                        showToast(data.error, 'error');
                    } else {
                        window.location.reload();
                    }
                })
                .catch(err => {
                    console.error('Remove cart error:', err);
                    window.location.reload();
                })
                .finally(() => {
                    mutationInFlight = false;
                });
            }

            // Clear entire cart
            function clearCart() {
                if (mutationInFlight) return;
                if (!confirm('Are you sure you want to empty your entire cart?')) return;
                mutationInFlight = true;
                const formData = new FormData();
                formData.append('action', 'clear');
                if (csrfToken) formData.append('csrf_token', csrfToken);

                fetch('/update_cart.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
                    }
                })
                .then(res => res.text())
                .then(text => {
                    const data = parseJsonSafely(text);
                    if (data && data.success) {
                        pruneLocalStorageItem('', '', true);
                    }
                    window.location.reload();
                })
                .catch(err => {
                    console.error('Clear cart error:', err);
                    window.location.reload();
                })
                .finally(() => {
                    mutationInFlight = false;
                });
            }

            // Event Delegation
            if (cartContainer) {
                cartContainer.addEventListener('click', function(e) {
                    const btn = e.target.closest('button');
                    if (!btn) return;

                    const id = btn.dataset.id;
                    const action = btn.dataset.action;
                    if (!id || !action) return;

                    if (action === 'incr' || action === 'decr') {
                        const qtySpan = document.getElementById('qty-' + id);
                        if (!qtySpan) return;
                        const current = parseInt(qtySpan.innerText) || 1;
                        const newQty = action === 'incr' ? current + 1 : Math.max(0, current - 1);
                        updateCartQty(id, newQty);
                    } else if (action === 'remove') {
                        removeCartItem(id);
                    }
                });
            }

            if (clearCartBtn) {
                clearCartBtn.addEventListener('click', clearCart);
            }

            // Theme toggle
            const themeToggle = document.getElementById('themeToggle');
            const themeIcon = document.getElementById('themeIcon');
            const htmlTag = document.documentElement;

            const savedTheme = localStorage.getItem('theme') || 'light';
            htmlTag.setAttribute('data-theme', savedTheme);
            if (themeIcon) {
                themeIcon.innerText = savedTheme === 'dark' ? '☀️' : '🌙';
            }

            if (themeToggle) {
                themeToggle.addEventListener('click', function() {
                    const currentTheme = htmlTag.getAttribute('data-theme');
                    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                    htmlTag.setAttribute('data-theme', newTheme);
                    localStorage.setItem('theme', newTheme);
                    if (themeIcon) {
                        themeIcon.innerText = newTheme === 'dark' ? '☀️' : '🌙';
                    }
                });
            }

            // Mobile menu toggle
            const mobileBtn = document.getElementById('mobileMenuBtn');
            const navLinks = document.getElementById('navLinks');
            if (mobileBtn && navLinks) {
                mobileBtn.addEventListener('click', function() {
                    navLinks.classList.toggle('show');
                });
            }
        })();
    </script>

    <!-- ═══ Mobile Bottom Navigation ═══ -->
    <?php require_once __DIR__ . '/mobile-bottom-nav.php'; ?>
    <script src="/assets/js/mobile-app.js?v=3.0" defer></script>
</body>

</html>