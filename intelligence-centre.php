<?php
/**
 * Stage 13 — Intelligence & Automation Centre
 * Static Preview Dashboard (/intelligence-centre)
 *
 * INFORMATIONAL PREVIEW ONLY
 * Central event intake model, agent task queue foundation,
 * and Kannada/English complaint triage concepts.
 * Automation flags default off; human approval is required.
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
    <title>KSR GURU JI — Intelligence &amp; Automation Centre (Stage 13 Preview)</title>
    <style>
        :root {
            --primary: #4338ca;
            --primary-dark: #312e81;
            --bg: #f8fafc;
            --card-bg: #ffffff;
            --text: #1e293b;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --warning: #f59e0b;
            --success: #10b981;
            --info: #0284c7;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Kannada", sans-serif;
            background: var(--bg);
            color: var(--text);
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
            box-shadow: 0 4px 12px rgba(67, 56, 202, 0.15);
        }
        .badge-staging {
            display: inline-block;
            background: #e11d48;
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
            background: #eef2ff;
            border-left: 4px solid var(--primary);
            padding: 14px 18px;
            border-radius: 6px;
            margin-bottom: 24px;
            font-size: 0.88rem;
            color: #312e81;
        }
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
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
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
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-approved { background: #d1fae5; color: #065f46; }
        .badge-advisory { background: #e0f2fe; color: #0369a1; }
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
        <span class="badge-staging">Stage 13 — Intelligence &amp; Automation Preview</span>
        <h1 id="hdr-title">Intelligence Centre &middot; ಬುದ್ಧಿವಂತಿಕೆ ಮತ್ತು ಯಾಂತ್ರೀಕರಣ ಕೇಂದ್ರ</h1>
        <p id="hdr-sub" style="opacity: 0.9; margin-top: 4px;">Controlled automation, event routing, human approval gates, and complaint triage.</p>
    </header>

    <div class="banner">
        <strong>POLICY &amp; SAFETY FOUNDATION:</strong> AI suggestions are purely advisory. High-impact workflows (order mutations, payments, inventory adjustments, and customer notifications) require recorded human approval. All Stage 13 automation flags default to <code>false</code>.
    </div>

    <div class="grid-2">
        <div class="card">
            <h3>Queued Automation Tasks &middot; ಸಾಲಿನಲ್ಲಿರುವ ಕಾರ್ಯಗಳು <span class="badge badge-advisory">Approval Required</span></h3>
            <table>
                <thead>
                    <tr><th>Task ID</th><th>Event Source</th><th>Priority</th><th>Action Proposed</th><th>Gate</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>tsk_01e1</code></td>
                        <td>Stock Alert (Gadag)</td>
                        <td><span class="badge badge-pending">HIGH</span></td>
                        <td>Notify seller to restock Byadgi Chilli</td>
                        <td><span class="badge badge-pending">Human Review</span></td>
                    </tr>
                    <tr>
                        <td><code>tsk_01e2</code></td>
                        <td>Late Delivery Flag</td>
                        <td>NORMAL</td>
                        <td>Check rider telemetry token</td>
                        <td><span class="badge badge-approved">Approved</span></td>
                    </tr>
                    <tr>
                        <td><code>tsk_01e3</code></td>
                        <td>Complaint Intake</td>
                        <td><span class="badge badge-pending">HIGH</span></td>
                        <td>Triage to Support Supervisor</td>
                        <td><span class="badge badge-pending">Pending Triage</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3>Complaint &amp; Escalation Triage &middot; ದೂರು ವಿಲೇವಾರಿ <span class="badge badge-advisory">Bilingual (KN/EN)</span></h3>
            <table>
                <thead>
                    <tr><th>Ticket Ref</th><th>Category</th><th>Language</th><th>AI Triage Assessment</th><th>Assigned Team</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>tkt_k09a</code></td>
                        <td>Order Delay</td>
                        <td>Kannada (ಕನ್ನಡ)</td>
                        <td>Weather delay near Gadag; non-critical</td>
                        <td>Support Ops</td>
                    </tr>
                    <tr>
                        <td><code>tkt_k12b</code></td>
                        <td>UPI Receipt Q</td>
                        <td>English</td>
                        <td>Awaiting bank settlement recon</td>
                        <td>Finance Desk</td>
                    </tr>
                    <tr>
                        <td><code>tkt_k15c</code></td>
                        <td>Damaged Item</td>
                        <td>Kannada (ಕನ್ನಡ)</td>
                        <td>Request seller verification photos</td>
                        <td>Seller Desk</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <h3>Operational Metric Snapshots &middot; ಕಾರ್ಯಕ್ಷಮತೆ ಅಳತೆಗೋಲುಗಳು</h3>
        <table>
            <thead>
                <tr>
                    <th>Metric Key</th>
                    <th>Reporting Window</th>
                    <th>Recorded Value</th>
                    <th>Threshold</th>
                    <th>Anomaly Flag</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>order_fulfilment_latency_p95</code></td>
                    <td>Today (24h)</td>
                    <td>42 mins</td>
                    <td>60 mins</td>
                    <td><span class="badge badge-approved">NORMAL</span></td>
                </tr>
                <tr>
                    <td><code>upi_reconciliation_lag_p95</code></td>
                    <td>Today (24h)</td>
                    <td>14 mins</td>
                    <td>30 mins</td>
                    <td><span class="badge badge-approved">NORMAL</span></td>
                </tr>
                <tr>
                    <td><code>cod_variance_rate</code></td>
                    <td>Last 7 days</td>
                    <td>0.00%</td>
                    <td>0.50%</td>
                    <td><span class="badge badge-approved">ZERO_VARIANCE</span></td>
                </tr>
            </tbody>
        </table>
    </div>

    <footer>
        <p>KSR GURU JI &middot; Stage 13 Intelligence &amp; Automation Centre Foundation (v0.13.0)</p>
        <p>Design Rule: Store only minimal operational metadata. Do not store health data, payment credentials, or message transcripts in event payloads.</p>
    </footer>
</div>

<script>
let lang = 'en';
function toggleLang() {
    lang = lang === 'en' ? 'kn' : 'en';
    const title = document.getElementById('hdr-title');
    const sub = document.getElementById('hdr-sub');
    if (lang === 'kn') {
        title.textContent = 'ಬುದ್ಧಿವಂತಿಕೆ ಮತ್ತು ಯಾಂತ್ರೀಕರಣ ಕೇಂದ್ರ (Intelligence Centre)';
        sub.textContent = 'ನಿಯಂತ್ರಿತ ಯಾಂತ್ರೀಕರಣ, ಕಾರ್ಯ ನಿರ್ವಹಣೆ ಮತ್ತು ದೂರು ವಿಲೇವಾರಿ.';
    } else {
        title.textContent = 'Intelligence Centre · ಬುದ್ಧಿವಂತಿಕೆ ಮತ್ತು ಯಾಂತ್ರೀಕರಣ ಕೇಂದ್ರ';
        sub.textContent = 'Controlled automation, event routing, human approval gates, and complaint triage.';
    }
}
</script>
</body>
</html>
