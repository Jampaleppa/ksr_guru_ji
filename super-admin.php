<?php
/**
 * Stage 12 — Super Admin & Control Centre
 * Static Preview Dashboard (/super-admin)
 *
 * INFORMATIONAL PREVIEW ONLY
 * Role templates, governance concepts, agent registry, and audit visibility.
 * Does not provide live logins, privileged mutation, message sending,
 * or production database connection.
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
    <title>KSR GURU JI — Super Admin &amp; Control Centre (Stage 12 Preview)</title>
    <style>
        :root {
            --primary: #1e293b;
            --primary-accent: #3b82f6;
            --bg: #0f172a;
            --card-bg: #1e293b;
            --text: #f8fafc;
            --text-muted: #94a3b8;
            --border: #334155;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            padding: 24px;
        }
        .container { max-width: 1300px; margin: 0 auto; }
        header {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            border: 1px solid var(--border);
            color: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 24px;
        }
        .badge-staging {
            display: inline-block;
            background: var(--danger);
            color: white;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 10px;
        }
        .banner {
            background: rgba(245, 158, 11, 0.15);
            border-left: 4px solid var(--warning);
            padding: 14px 18px;
            border-radius: 6px;
            margin-bottom: 24px;
            font-size: 0.88rem;
            color: #fde68a;
        }
        .grid-3 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }
        .card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            border: 1px solid var(--border);
        }
        .card h3 { font-size: 1.1rem; margin-bottom: 12px; color: #e2e8f0; display: flex; justify-content: space-between; align-items: center; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }
        th, td {
            text-align: left;
            padding: 10px 12px;
            border-bottom: 1px solid var(--border);
        }
        th { color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .pill {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 4px;
        }
        .pill-active { background: rgba(16, 185, 129, 0.2); color: #34d399; }
        .pill-review { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .pill-restricted { background: rgba(239, 68, 68, 0.2); color: #f87171; }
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
        <span class="badge-staging">Stage 12 — Super Admin &amp; Governance Preview</span>
        <h1>Control Centre &middot; ಕೇಂದ್ರೀಯ ಆಡಳಿತ ಕೇಂದ್ರ</h1>
        <p style="color: var(--text-muted); margin-top: 4px;">Platform governance, agent status, dual-approval queues, and immutable audit visibility.</p>
    </header>

    <div class="banner">
        <strong>SAFETY NOTICE:</strong> This screen is an informational architecture preview for staging evaluation. It does not provide active administrative logins, role management mutations, payment execution, or direct customer access. Privileged change controls require maker-checker dual approval.
    </div>

    <div class="grid-3">
        <div class="card">
            <h3>Registered AI Agents <span class="pill pill-active">3 Active</span></h3>
            <table>
                <thead>
                    <tr><th>Agent Key</th><th>Role</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <tr><td><code>support_agent</code></td><td>Customer Triage</td><td><span class="pill pill-active">HEALTHY</span></td></tr>
                    <tr><td><code>commerce_agent</code></td><td>Catalogue &amp; Cart</td><td><span class="pill pill-active">HEALTHY</span></td></tr>
                    <tr><td><code>emergency_agent</code></td><td>Directory / 112</td><td><span class="pill pill-active">ALWAYS_ON</span></td></tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3>Role Templates (RBAC) <span class="pill pill-review">6 Roles</span></h3>
            <table>
                <thead>
                    <tr><th>Role</th><th>Scope</th><th>Privilege</th></tr>
                </thead>
                <tbody>
                    <tr><td><code>super_admin</code></td><td>Platform Governance</td><td><span class="pill pill-restricted">CRITICAL</span></td></tr>
                    <tr><td><code>operations_manager</code></td><td>Dispatch &amp; Stock</td><td>Standard</td></tr>
                    <tr><td><code>finance_reviewer</code></td><td>Settlement Review</td><td>Dual-Auth</td></tr>
                    <tr><td><code>security_auditor</code></td><td>Audit Log Read</td><td>Read-Only</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3>Dual-Approval Queue <span class="pill pill-review">2 Pending</span></h3>
            <table>
                <thead>
                    <tr><th>Change Ref</th><th>Target</th><th>State</th></tr>
                </thead>
                <tbody>
                    <tr><td><code>chg_99a1</code></td><td>Settlement Batch #12</td><td><span class="pill pill-review">Awaiting Maker-Checker</span></td></tr>
                    <tr><td><code>chg_44b2</code></td><td>Seller Commission Rule</td><td><span class="pill pill-review">Finance Review</span></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <h3>Recent Immutable Audit Events <span class="pill pill-active">Append-Only</span></h3>
        <table>
            <thead>
                <tr>
                    <th>Event ID</th>
                    <th>Actor Ref (Opaque)</th>
                    <th>Action</th>
                    <th>Resource Target</th>
                    <th>IP / Session Context</th>
                    <th>Result</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>aud_01jk...</code></td>
                    <td><code>sub_admin_ops01</code></td>
                    <td>VIEW_RECONCILIATION_REPORT</td>
                    <td><code>recon_batch_20261229</code></td>
                    <td>Hash tokenised</td>
                    <td><span class="pill pill-active">SUCCESS</span></td>
                </tr>
                <tr>
                    <td><code>aud_01jk...</code></td>
                    <td><code>sub_sec_audit02</code></td>
                    <td>CHECK_AGENT_REGISTRY</td>
                    <td><code>agent_registry</code></td>
                    <td>Hash tokenised</td>
                    <td><span class="pill pill-active">SUCCESS</span></td>
                </tr>
                <tr>
                    <td><code>aud_01jk...</code></td>
                    <td><code>sub_anon_external</code></td>
                    <td>ATTEMPTED_MUTATION_REJECTED</td>
                    <td><code>/operations-dashboard</code></td>
                    <td>Rate-limited</td>
                    <td><span class="pill pill-restricted">FORBIDDEN_403</span></td>
                </tr>
            </tbody>
        </table>
    </div>

    <footer>
        <p>KSR GURU JI &middot; Stage 12 Central Administration &amp; Governance Foundation (v0.12.0)</p>
        <p>Guiding Rule: Require a second authorised reviewer for sensitive actions. A requester must never approve their own change.</p>
    </footer>
</div>
</body>
</html>
