<?php
/**
 * Stage 11 — AI Business Operations & Management
 * Static Preview Dashboard (/operations-dashboard)
 *
 * INFORMATIONAL PREVIEW ONLY
 * Does not connect to live KSR GURU JI database, order processing,
 * payments, dispatchers, or customer records.
 * All write actions and live APIs are disabled.
 */
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KSR GURU JI — Operations Dashboard (Stage 11 Preview)</title>
    <style>
        :root {
            --primary: #0f7b3a;
            --primary-dark: #0a5e2c;
            --accent: #e67e22;
            --bg: #f4f6f9;
            --card-bg: #ffffff;
            --text: #2c3e50;
            --text-muted: #7f8c8d;
            --border: #e2e8f0;
            --pending: #f39c12;
            --success: #27ae60;
            --danger: #e74c3c;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            padding: 20px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        header h1 { font-size: 1.8rem; margin-bottom: 6px; }
        header p { opacity: 0.9; font-size: 0.95rem; }
        .staging-badge {
            display: inline-block;
            background: #e74c3c;
            color: white;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            text-transform: uppercase;
            margin-bottom: 10px;
            letter-spacing: 0.5px;
        }
        .banner-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 14px 18px;
            border-radius: 6px;
            margin-bottom: 24px;
            font-size: 0.9rem;
            color: #856404;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--card-bg);
            padding: 18px;
            border-radius: 10px;
            border: 1px solid var(--border);
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .stat-card .label { font-size: 0.8rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; }
        .stat-card .value { font-size: 1.8rem; font-weight: 700; color: var(--primary-dark); margin-top: 6px; }
        .stat-card .subtext { font-size: 0.8rem; color: var(--text-muted); margin-top: 4px; }
        .section-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 14px;
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        @media (max-width: 768px) {
            .grid-2 { grid-template-columns: 1fr; }
        }
        .card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            border: 1px solid var(--border);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        th, td {
            text-align: left;
            padding: 10px 12px;
            border-bottom: 1px solid var(--border);
        }
        th { background: #f8fafc; font-weight: 600; color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; }
        .badge {
            display: inline-block;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 4px;
        }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-matched { background: #d1fae5; color: #065f46; }
        .badge-warning { background: #fee2e2; color: #991b1b; }
        .lang-switch {
            float: right;
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.4);
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.85rem;
        }
        footer {
            text-align: center;
            color: var(--text-muted);
            font-size: 0.8rem;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }
    </style>
</head>
<body>
<div class="container">
    <header>
        <span class="staging-badge">Stage 11 — Static Staging Preview</span>
        <button class="lang-switch" onclick="toggleLang()">ಕನ್ನಡ / English</button>
        <h1 id="title">Operations Dashboard &middot; ಕಾರ್ಯಾಚರಣೆಗಳ ಫಲಕ</h1>
        <p id="subtitle">Marketplace operations, inventory oversight, fulfilment & reconciliation visibility.</p>
    </header>

    <div class="banner-warning">
        <strong>STAGING PREVIEW ONLY:</strong> This dashboard is an informational design preview. It displays synthetic preview metrics and does not connect to live KSR GURU JI production databases, live orders, banking/UPI endpoints, or delivery riders. All Stage 11 feature flags default to <code>false</code>.
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="label">Pending Fulfilments</div>
            <div class="value">14</div>
            <div class="subtext">Awaiting seller acceptance / stock check</div>
        </div>
        <div class="stat-card">
            <div class="label">Active Deliveries</div>
            <div class="value">8</div>
            <div class="subtext">Dispatched with delivery reference</div>
        </div>
        <div class="stat-card">
            <div class="label">Low Stock Alerts</div>
            <div class="value">5</div>
            <div class="subtext">Reserved vs available discrepancy</div>
        </div>
        <div class="stat-card">
            <div class="label">Reconciliation Queue</div>
            <div class="value">23</div>
            <div class="subtext">Awaiting bank/COD confirmation</div>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="section-title">
                <span>Fulfilment Tasks &middot; ಪೂರೈಕೆ ಕಾರ್ಯಗಳು</span>
                <span class="badge badge-pending">Preview Mode</span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Order Hash</th>
                        <th>Seller Ref</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th>Exceptions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>ord_7a9f...</code></td>
                        <td><code>sel_gadag_01</code></td>
                        <td>3 items</td>
                        <td><span class="badge badge-matched">ready_pickup</span></td>
                        <td>None</td>
                    </tr>
                    <tr>
                        <td><code>ord_3c2d...</code></td>
                        <td><code>sel_betageri_04</code></td>
                        <td>1 item</td>
                        <td><span class="badge badge-pending">stock_reval</span></td>
                        <td>Reserved check</td>
                    </tr>
                    <tr>
                        <td><code>ord_9e11...</code></td>
                        <td><code>sel_gajendragad_02</code></td>
                        <td>5 items</td>
                        <td><span class="badge badge-matched">in_transit</span></td>
                        <td>Rider assigned</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="section-title">
                <span>Payment & Settlement &middot; ಮರುಹೊಂದಾಣಿಕೆ</span>
                <span class="badge badge-pending">Bank Reconciled Only</span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Transaction Hash</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Bank State</th>
                        <th>Maker-Checker</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>txn_88b1...</code></td>
                        <td>UPI_RECON</td>
                        <td>₹1,450.00</td>
                        <td><span class="badge badge-matched">matched</span></td>
                        <td>Approved</td>
                    </tr>
                    <tr>
                        <td><code>txn_41a9...</code></td>
                        <td>COD_HANDOVER</td>
                        <td>₹820.00</td>
                        <td><span class="badge badge-pending">pending_audit</span></td>
                        <td>Review required</td>
                    </tr>
                    <tr>
                        <td><code>txn_12d3...</code></td>
                        <td>BANK_TRANSFER</td>
                        <td>₹4,300.00</td>
                        <td><span class="badge badge-warning">disputed</span></td>
                        <td>UTR mismatch</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <div class="section-title">
            <span>Inventory Oversight & Reserved Snapshots &middot; ಸರಕು ಸಂಗ್ರಹ ಸ್ನ್ಯಾಪ್‌ಶಾಟ್‌ಗಳು</span>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Product / SKU</th>
                    <th>Seller Hash</th>
                    <th>Available</th>
                    <th>Reserved</th>
                    <th>Threshold</th>
                    <th>Alert Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Organic Jaggery 1kg</td>
                    <td><code>sel_gadag_01</code></td>
                    <td>42 units</td>
                    <td>12 units</td>
                    <td>15 units</td>
                    <td><span class="badge badge-matched">HEALTHY</span></td>
                </tr>
                <tr>
                    <td>Byadgi Chilli Powder 500g</td>
                    <td><code>sel_gadag_01</code></td>
                    <td>4 units</td>
                    <td>6 units</td>
                    <td>10 units</td>
                    <td><span class="badge badge-warning">LOW_STOCK</span></td>
                </tr>
                <tr>
                    <td>Cold Pressed Groundnut Oil 1L</td>
                    <td><code>sel_betageri_04</code></td>
                    <td>18 units</td>
                    <td>3 units</td>
                    <td>5 units</td>
                    <td><span class="badge badge-matched">HEALTHY</span></td>
                </tr>
            </tbody>
        </table>
    </div>

    <footer>
        <p>KSR GURU JI &middot; Stage 11 AI Business Operations Foundation (v0.11.0)</p>
        <p>Security Principle: Financial status must originate from trusted bank/acquirer confirmation or authorised reconciliation, never client assertion.</p>
    </footer>
</div>

<script>
let currentLang = 'en';
function toggleLang() {
    currentLang = currentLang === 'en' ? 'kn' : 'en';
    const title = document.getElementById('title');
    const subtitle = document.getElementById('subtitle');
    if (currentLang === 'kn') {
        title.textContent = 'ಕಾರ್ಯಾಚರಣೆಗಳ ಫಲಕ (Operations Dashboard)';
        subtitle.textContent = 'ಮಾರಾಟಗಾರರ ಕಾರ್ಯಾಚರಣೆ, ದಾಸ್ತಾನು ಪರಿಶೀಲನೆ ಮತ್ತು ಮರುಹೊಂದಾಣಿಕೆ ವೀಕ್ಷಣೆ.';
    } else {
        title.textContent = 'Operations Dashboard · ಕಾರ್ಯಾಚರಣೆಗಳ ಫಲಕ';
        subtitle.textContent = 'Marketplace operations, inventory oversight, fulfilment & reconciliation visibility.';
    }
}
</script>
</body>
</html>
