<?php
/**
 * Stage 14 — Customer Growth & Marketing Centre
 * Static Preview Dashboard (/growth-marketing)
 *
 * INFORMATIONAL PREVIEW ONLY
 * Customer acquisition, bilingual campaign planning, referral & loyalty foundations.
 * Does not send live messages, create promotions, or mutate customer records.
 * All feature flags default to false.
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
    <title>KSR GURU JI — Customer Growth &amp; Marketing Centre (Stage 14 Preview)</title>
    <style>
        :root {
            --primary: #059669;
            --primary-dark: #064e3b;
            --accent: #d97706;
            --bg: #f0fdf4;
            --card-bg: #ffffff;
            --text: #064e3b;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --border: #d1fae5;
            --warning: #f59e0b;
            --info: #0284c7;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Kannada", sans-serif;
            background: var(--bg);
            color: var(--text-dark);
            line-height: 1.5;
            padding: 24px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);
        }
        .badge-staging {
            display: inline-block;
            background: #b91c1c;
            color: white;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 10px;
        }
        .lang-btn {
            float: right;
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.4);
            color: white;
            padding: 6px 14px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.85rem;
        }
        .banner {
            background: #fef3c7;
            border-left: 4px solid var(--warning);
            padding: 14px 18px;
            border-radius: 6px;
            margin-bottom: 24px;
            font-size: 0.88rem;
            color: #92400e;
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
        }
        .stat-card .label { font-size: 0.78rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; }
        .stat-card .value { font-size: 1.8rem; font-weight: 700; color: var(--primary-dark); margin-top: 6px; }
        .stat-card .subtext { font-size: 0.8rem; color: var(--text-muted); margin-top: 4px; }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        @media (max-width: 768px) { .grid-2 { grid-template-columns: 1fr; } }
        .card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            border: 1px solid var(--border);
        }
        .card h3 { font-size: 1.1rem; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--border); }
        th { color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; }
        .badge {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 4px;
        }
        .badge-draft { background: #e5e7eb; color: #374151; }
        .badge-approved { background: #d1fae5; color: #065f46; }
        .badge-active { background: #dbeafe; color: #1e40af; }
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
        <button class="lang-btn" onclick="toggleLang()">ಕನ್ನಡ / English</button>
        <span class="badge-staging">Stage 14 — Growth &amp; Marketing Preview</span>
        <h1 id="hdr-title">Growth &amp; Marketing Centre &middot; ಮಾರುಕಟ್ಟೆ ಮತ್ತು ಬೆಳವಣಿಗೆ ಕೇಂದ್ರ</h1>
        <p id="hdr-sub" style="opacity: 0.9; margin-top: 4px;">Audience consent tracking, bilingual campaigns, referral codes &amp; append-only loyalty ledger.</p>
    </header>

    <div class="banner">
        <strong>CONSENT &amp; COMPLIANCE POLICY:</strong> Marketing requires explicit, recorded opt-in and an immediate opt-out path. Service-notification consent is never treated as marketing consent. WhatsApp dispatch is prohibited without independently verified template and opt-in state. All feature flags default to <code>false</code>.
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="label">Consent-Verified Audiences</div>
            <div class="value">1,420</div>
            <div class="subtext">Explicit marketing opt-in recorded</div>
        </div>
        <div class="stat-card">
            <div class="label">Active Referral Codes</div>
            <div class="value">38</div>
            <div class="subtext">Hashed, entropy-verified codes</div>
        </div>
        <div class="stat-card">
            <div class="label">Loyalty Ledger Balance</div>
            <div class="value">₹12,450</div>
            <div class="subtext">Append-only, settled order credits</div>
        </div>
        <div class="stat-card">
            <div class="label">Quiet Hours Enforcement</div>
            <div class="value">9 PM - 9 AM</div>
            <div class="subtext">Zero promotional dispatches in window</div>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h3>Bilingual Campaigns &middot; ಪ್ರಚಾರ ಅಭಿಯಾನಗಳು <span class="badge badge-draft">Draft Queue</span></h3>
            <table>
                <thead>
                    <tr><th>Campaign Name</th><th>Channel</th><th>Language</th><th>Approval State</th><th>Audience Size</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Gadag Harvest Festival Special</td>
                        <td>WhatsApp (Template)</td>
                        <td>Kannada (ಕನ್ನಡ)</td>
                        <td><span class="badge badge-draft">Awaiting Human Approval</span></td>
                        <td>420 verified</td>
                    </tr>
                    <tr>
                        <td>Organic Spices Repeat Reminder</td>
                        <td>WhatsApp (Template)</td>
                        <td>English</td>
                        <td><span class="badge badge-approved">Approved</span></td>
                        <td>180 opted-in</td>
                    </tr>
                    <tr>
                        <td>Local Merchant Spotlight: Betageri</td>
                        <td>In-App Banner</td>
                        <td>Bilingual (KN+EN)</td>
                        <td><span class="badge badge-active">Live (Preview)</span></td>
                        <td>All visitors</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3>Referral &amp; Loyalty Ledger &middot; ನಿಷ್ಠೆ ಲೆಡ್ಜರ್ <span class="badge badge-approved">Append-Only</span></h3>
            <table>
                <thead>
                    <tr><th>Entry Hash</th><th>Type</th><th>Customer Ref</th><th>Points / Value</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>ledg_01a...</code></td>
                        <td>EARNED_ORDER_COMPLETED</td>
                        <td><code>cust_hash_8f9...</code></td>
                        <td>+50 pts (₹50)</td>
                        <td><span class="badge badge-approved">CONFIRMED</span></td>
                    </tr>
                    <tr>
                        <td><code>ledg_02b...</code></td>
                        <td>REFERRAL_QUALIFIED</td>
                        <td><code>cust_hash_1c2...</code></td>
                        <td>+100 pts (₹100)</td>
                        <td><span class="badge badge-approved">CONFIRMED</span></td>
                    </tr>
                    <tr>
                        <td><code>ledg_03c...</code></td>
                        <td>REVERSAL_REFUNDED_ORDER</td>
                        <td><code>cust_hash_8f9...</code></td>
                        <td>-50 pts (₹50)</td>
                        <td><span class="badge badge-draft">REVERSED</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <h3>AI Enterprise Platform &middot; ಎಐ ಎಂಟರ್‌ಪ್ರೈಸ್ ಪ್ಲಾಟ್‌ಫಾರ್ಮ <span class="badge badge-approved">Integrated</span></h3>
        <p>Multimodal Gemini AI for customer growth, marketing analytics, and bilingual support. Kannada + English. Chat, smart search, and analytics.</p>
        <a href="/ai-enterprise/public/index.php" target="_blank" rel="noopener noreferrer" style="display:inline-block;margin-top:12px;padding:10px 20px;background:var(--primary);color:#fff;border-radius:6px;text-decoration:none;font-weight:600;">Open AI Enterprise Platform</a>
    </div>
    <div class="card" style="margin-bottom: 24px;">
        <h3>Campaign Funnel Analytics &middot; ಅಭಿಯಾನ ವಿಶ್ಲೇಷಣೆ (Funnel Tracking)</h3>
        <table>
            <thead>
                <tr>
                    <th>Stage</th>
                    <th>Count</th>
                    <th>Integrity Verification</th>
                    <th>Attribution Rule</th>
                </tr>
            </thead>
            <tbody>
                <tr><td><code>eligible</code></td><td>1,420</td><td>Current consent recorded + quiet hours checked</td><td>Pre-filter</td></tr>
                <tr><td><code>queued</code></td><td>420</td><td>Payload schema validated + idempotency key set</td><td>Outbox hold</td></tr>
                <tr><td><code>sent</code></td><td>418</td><td>Dispatched via certified provider outbox</td><td>Provider ACK</td></tr>
                <tr><td><code>delivered</code></td><td>412</td><td>Provider delivery receipt received (DLR)</td><td>DLR match</td></tr>
                <tr><td><code>clicked</code></td><td>86</td><td>Hashed click redirect verified</td><td>Direct touch</td></tr>
                <tr><td><code>converted</code></td><td>24</td><td>Completed, paid &amp; reconciled order match</td><td>Verified order match</td></tr>
                <tr><td><code>unsubscribed</code></td><td>2</td><td>Opt-out recorded instantly across channels</td><td>Immediate suppression</td></tr>
            </tbody>
        </table>
    </div>

    <footer>
        <p>KSR GURU JI &middot; Stage 14 Customer Growth &amp; Marketing Foundation (v0.14.0)</p>
        <p>Guiding Rule: Store opaque customer references—never raw phone numbers or email addresses—in growth tables.</p>
    </footer>
</div>

<script>
let lang = 'en';
function toggleLang() {
    lang = lang === 'en' ? 'kn' : 'en';
    const title = document.getElementById('hdr-title');
    const sub = document.getElementById('hdr-sub');
    if (lang === 'kn') {
        title.textContent = 'ಮಾರುಕಟ್ಟೆ ಮತ್ತು ಬೆಳವಣಿಗೆ ಕೇಂದ್ರ (Growth Centre)';
        sub.textContent = 'ಅಭಿಯಾನ ಯೋಜನೆ, ಒಪ್ಪಿಗೆ ಟ್ರ್ಯಾಕಿಂಗ್ ಮತ್ತು ನಿಷ್ಠೆ ಲೆಡ್ಜರ್.';
    } else {
        title.textContent = 'Growth & Marketing Centre · ಮಾರುಕಟ್ಟೆ ಮತ್ತು ಬೆಳವಣಿಗೆ ಕೇಂದ್ರ';
        sub.textContent = 'Audience consent tracking, bilingual campaigns, referral codes & append-only loyalty ledger.';
    }
}
</script>
</body>
</html>
