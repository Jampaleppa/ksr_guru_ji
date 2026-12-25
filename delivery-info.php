<?php
// ============================================================
// delivery-info.php – Delivery & Shipping Information
// Linked from the Free Delivery service icon on the home page.
// ============================================================

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/session.php';

ksrEnsureSessionStarted();

// Free-delivery threshold (consistent with app_constants.php)
$FREE_DELIVERY_ABOVE = defined('KSR_FREE_DELIVERY_ABOVE') ? KSR_FREE_DELIVERY_ABOVE : 500.00;
$freeAboveFormatted = '₹' . number_format($FREE_DELIVERY_ABOVE, 0);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery &amp; Shipping Information | KSR GURU JI</title>
    <link rel="stylesheet" href="index.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --color-primary: #0f7b3a;
            --color-primary-dark: #0d6a31;
            --color-accent: #1ea85a;
            --color-bg: #f7f9fb;
            --color-text: #1f2937;
            --color-muted: #6b7280;
            --color-border: #e5e7eb;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body { font-family: 'Inter', sans-serif; background: var(--color-bg); color: var(--color-text); line-height: 1.6; }
        a { text-decoration: none; color: inherit; }
        .container { width: 100%; max-width: 1000px; margin: 0 auto; padding: 0 20px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            gap: 8px; padding: 12px 24px; border-radius: 10px; font-weight: 600;
            font-size: 0.95rem; cursor: pointer; border: none; transition: all 0.2s;
        }
        .btn-primary { background: var(--color-primary); color: #fff; }
        .btn-primary:hover { background: var(--color-primary-dark); }

        /* Header */
        .main-header {
            background: linear-gradient(135deg, #0b1f2e, #1b3a4f);
            border-radius: 0 0 32px 32px;
            padding: 20px 0;
            box-shadow: 0 6px 18px rgba(11, 31, 46, 0.25);
            position: sticky; top: 0; z-index: 50;
        }
        .header-inner { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        .logo-brand { font-family: 'Poppins', sans-serif; font-size: 1.5rem; font-weight: 800; color: #ffffff; line-height: 1.1; }
        .logo-tagline { font-size: 0.75rem; color: rgba(255,255,255,0.85); font-weight: 500; line-height: 1.2; }
        .nav-links { display: flex; gap: 14px; flex-wrap: wrap; }
        .nav-links a { color: rgba(255,255,255,0.95); font-weight: 600; font-size: 0.9rem; padding: 8px 16px; border-radius: 20px; background: rgba(255,255,255,0.1); }
        .nav-links a:hover { background: rgba(255,255,255,0.2); }

        /* Page */
        main { padding: 32px 0 60px; }
        .page-header { margin-bottom: 32px; }
        .page-header h1 { font-family: 'Poppins', sans-serif; font-size: 2rem; font-weight: 800; color: var(--color-primary-dark); margin-bottom: 8px; }
        .page-header p { color: var(--color-muted); font-size: 1rem; }

        /* Free delivery hero */
        .delivery-hero {
            background: linear-gradient(135deg, var(--color-primary), var(--color-accent));
            color: #fff; border-radius: 24px; padding: 40px 32px;
            text-align: center; margin-bottom: 32px; box-shadow: 0 10px 30px rgba(15, 123, 58, 0.25);
        }
        .delivery-hero .badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 20px;
            font-weight: 700; font-size: 0.9rem; margin-bottom: 16px;
        }
        .delivery-hero h2 { font-size: 1.75rem; font-weight: 800; margin-bottom: 12px; }
        .delivery-hero p { font-size: 1.05rem; opacity: 0.95; }

        /* Info grid */
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 32px; }
        .info-card {
            background: #fff; border: 1px solid var(--color-border); border-radius: 16px;
            padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.04);
        }
        .info-card .icon { font-size: 2rem; margin-bottom: 12px; }
        .info-card h3 { font-size: 1.1rem; font-weight: 700; margin-bottom: 8px; color: var(--color-primary-dark); }
        .info-card p { font-size: 0.95rem; color: var(--color-muted); }

        /* Timeline / steps */
        .steps { margin-bottom: 32px; }
        .steps h2 { font-size: 1.3rem; font-weight: 800; color: var(--color-primary-dark); margin-bottom: 16px; }
        .step-list { display: flex; flex-direction: column; gap: 14px; }
        .step {
            display: flex; gap: 16px; align-items: flex-start;
            background: #fff; border: 1px solid var(--color-border); border-radius: 14px;
            padding: 16px 20px;
        }
        .step-num {
            width: 32px; height: 32px; border-radius: 50%; background: var(--color-primary);
            color: #fff; font-weight: 800; font-size: 0.95rem; display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .step-content h4 { font-size: 1.05rem; font-weight: 700; margin-bottom: 4px; color: var(--color-text); }
        .step-content p { font-size: 0.9rem; color: var(--color-muted); }

        /* FAQ */
        .faq { margin-bottom: 32px; }
        .faq h2 { font-size: 1.3rem; font-weight: 800; color: var(--color-primary-dark); margin-bottom: 16px; }
        .faq-item {
            background: #fff; border: 1px solid var(--color-border); border-radius: 12px;
            margin-bottom: 10px; overflow: hidden;
        }
        .faq-q {
            padding: 16px 20px; font-weight: 700; font-size: 0.98rem;
            color: var(--color-text); cursor: pointer; display: flex; justify-content: space-between; align-items: center;
            background: #f8fafc;
        }
        .faq-q:hover { background: #f1f5f9; }
        .faq-a { padding: 0 20px 16px; font-size: 0.95rem; color: var(--color-muted); display: none; }
        .faq-a.show { display: block; }

        /* Footer */
        .main-footer {
            background: linear-gradient(135deg, #0b1f2e, #1b3a4f);
            color: #fff; border-radius: 32px 32px 0 0;
            padding: 40px 0 24px; margin-top: 40px;
        }
        .footer-inner { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 30px; margin-bottom: 30px; }
        .footer-section h3 { font-size: 1.1rem; font-weight: 800; margin-bottom: 16px; color: #fff; }
        .footer-section ul { list-style: none; }
        .footer-section ul li { margin-bottom: 10px; }
        .footer-section ul li a { color: rgba(255,255,255,0.8); font-size: 0.95rem; transition: color 0.2s; }
        .footer-section ul li a:hover { color: #1ea85a; }
        .footer-bottom { border-top: 1px solid rgba(255,255,255,0.15); padding-top: 20px; text-align: center; color: rgba(255,255,255,0.6); font-size: 0.85rem; }

        @media (max-width: 640px) {
            .delivery-hero { padding: 28px 20px; }
            .delivery-hero h2 { font-size: 1.4rem; }
            .nav-links a { font-size: 0.85rem; padding: 6px 12px; }
        }
    </style>
</head>
<body>

<header class="main-header">
    <div class="container header-inner">
        <div class="logo-container" style="display: flex; align-items: center; gap: 10px;">
            <span class="logo-brand">KSR GURU JI</span>
            <span class="logo-tagline">Everything Your Family Needs</span>
        </div>
        <nav class="nav-links">
            <a href="index.php"><i class="fas fa-home"></i> Home</a>
            <a href="#free-delivery">Free Delivery</a>
            <a href="#delivery-steps">How It Works</a>
            <a href="#delivery-faq">FAQ</a>
        </nav>
    </div>
</header>

<main class="container">
    <div class="page-header">
        <h1>Delivery &amp; Shipping Information</h1>
        <p>Everything you need to know about getting your orders delivered — fast, reliable, and free above <?php echo htmlspecialchars($freeAboveFormatted); ?>.</p>
    </div>

    <!-- Free delivery hero -->
    <section class="delivery-hero" id="free-delivery">
        <div class="badge"><i class="fas fa-truck-fast"></i> Free Delivery</div>
        <h2>Free Delivery on all orders above <?php echo htmlspecialchars($freeAboveFormatted); ?></h2>
        <p>Shop groceries, medicines, and household essentials — we deliver to your doorstep at no extra cost when your order total exceeds <?php echo htmlspecialchars($freeAboveFormatted); ?>.</p>
        <a href="index.php" class="btn btn-primary"><i class="fas fa-shopping-cart"></i> Start Shopping</a>
    </section>

    <!-- Info grid -->
    <section class="info-grid">
        <div class="info-card" id="same-day">
            <div class="icon">🚚</div>
            <h3>Same-Day Delivery</h3>
            <p>Order before 2 PM and get your essentials delivered the same day.</p>
        </div>
        <div class="info-card" id="time-slot">
            <div class="icon">📅</div>
            <h3>Choose Time-Slot</h3>
            <p>Pick a delivery window that suits your schedule during checkout.</p>
        </div>
        <div class="info-card" id="live-tracking">
            <div class="icon">📱</div>
            <h3>Real-Time Tracking</h3>
            <p>Track your order live from the moment it leaves our warehouse.</p>
        </div>
        <div class="info-card" id="emergency">
            <div class="icon">🕒</div>
            <h3>24/7 Emergency Delivery</h3>
            <p>We deliver around the clock so you never run out of essentials.</p>
        </div>
    </section>

    <!-- Steps -->
    <section class="steps" id="delivery-steps">
        <h2>How Delivery Works</h2>
        <div class="step-list">
            <div class="step">
                <div class="step-num">1</div>
                <div class="step-content">
                    <h4>Place Your Order</h4>
                    <p>Add items to your cart and checkout — delivery is free above <?php echo htmlspecialchars($freeAboveFormatted); ?>.</p>
                </div>
            </div>
            <div class="step">
                <div class="step-num">2</div>
                <div class="step-content">
                    <h4>Order Confirmed</h4>
                    <p>We confirm your order and assign a delivery partner near you.</p>
                </div>
            </div>
            <div class="step">
                <div class="step-num">3</div>
                <div class="step-content">
                    <h4>Delivered to You</h4>
                    <p>Your order arrives at your doorstep — track it live the whole way.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section class="faq" id="delivery-faq">
        <h2>Frequently Asked Questions</h2>
        <div class="faq-item">
            <div class="faq-q">What is the minimum order for free delivery? <span class="arrow">+</span></div>
            <div class="faq-a">Orders above <?php echo htmlspecialchars($freeAboveFormatted); ?> qualify for free delivery. Below that, a small delivery charge applies based on your area.</div>
        </div>
        <div class="faq-item">
            <div class="faq-q">Can I track my order? <span class="arrow">+</span></div>
            <div class="faq-a">Yes. Once your order is dispatched, you'll receive a tracking link to follow it live.</div>
        </div>
        <div class="faq-item">
            <div class="faq-q">What areas do you deliver to? <span class="arrow">+</span></div>
            <div class="faq-a">We deliver across most pincodes in our service region. Enter your pincode on the cart page to check availability.</div>
        </div>
        <div class="faq-item">
            <div class="faq-q">Can I change my delivery address after ordering? <span class="arrow">+</span></div>
            <div class="faq-a">Contact support as soon as possible. Changes are only possible before the order is dispatched.</div>
        </div>
    </section>

    <!-- WhatsApp Notifications section -->
    <section class="info-grid" id="whatsapp">
        <div class="info-card">
            <div class="icon">💬</div>
            <h3>WhatsApp Notifications</h3>
            <p>Get order confirmations, dispatch updates, and delivery tracking links straight to your WhatsApp.</p>
            <a href="https://wa.me/918762474406" target="_blank" class="btn btn-primary" style="margin-top:12px;"><i class="fab fa-whatsapp"></i> Chat on WhatsApp</a>
        </div>
    </section>

    <!-- SMS Alerts section -->
    <section class="info-grid" id="sms-alerts">
        <div class="info-card">
            <div class="icon">📩</div>
            <h3>SMS Alerts</h3>
            <p>Receive SMS updates on order status, delivery time, and OTPs for secure checkout.</p>
        </div>
    </section>
</main>

<footer class="main-footer">
    <div class="container footer-inner">
        <div class="footer-section">
            <h3>KSR GURU JI</h3>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="support.php">Support</a></li>
                <li><a href="#free-delivery">Free Delivery</a></li>
            </ul>
        </div>
        <div class="footer-section">
            <h3>Help</h3>
            <ul>
                <li><a href="tel:8088584421">Call: 8088584421</a></li>
                <li><a href="#">In-app Chat 24/7</a></li>
                <li><a href="support.php">Returns & Refunds</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        &copy; <?php echo date('Y'); ?> KSR GURU JI. All rights reserved.
    </div>
</footer>

<script>
document.querySelectorAll('.faq-q').forEach(btn => {
    btn.addEventListener('click', () => {
        const answer = btn.nextElementSibling;
        const arrow = btn.querySelector('.arrow');
        const isOpen = answer.classList.contains('show');
        document.querySelectorAll('.faq-a.show').forEach(a => { a.classList.remove('show'); });
        document.querySelectorAll('.faq-q .arrow').forEach(ar => { ar.textContent = '+'; });
        if (!isOpen) {
            answer.classList.add('show');
            arrow.textContent = '−';
        }
    });
});
</script>
</body>
</html>
