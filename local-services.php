<?php
// Stage 9 — Local Business, Agriculture & Community Services Directory (Staging Only)
require_once __DIR__ . '/inc/header.php';

// STAGING ONLY — local services directory is not production-ready.
// Do not link from production navigation or expose to production customers.
// Feature flag must be LOCAL_SERVICES_ENABLED=true before enabling.
$csrf = bin2hex(random_bytes(16));
$_SESSION['local_services_csrf'] = $csrf;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Local Services — Gadag District</title>
<link rel="stylesheet" href="/css/main.css">
<style>
  .l9-hero{background:#f4f6f3;padding:24px;border-radius:12px;margin-bottom:16px}
  .l9-disclaimer{background:#fff3cd;border-left:4px solid #ffc107;padding:12px 16px;font-size:0.9rem;color:#856404;margin-bottom:16px}
  .l9-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px;margin-bottom:20px}
  .l9-card{background:#fff;border:1px solid #ddd;border-radius:10px;padding:14px;box-shadow:0 2px 5px rgba(0,0,0,.04)}
  .l9-card h3{margin:0 0 6px;font-size:1.05rem;color:#0f5132}
  .l9-card .cat{font-size:.8rem;color:#6c757d;text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px}
  .l9-card p{font-size:.9rem;margin:4px 0;color:#444}
  .l9-card .tel{color:#0d6efd;font-weight:600}
  .l9-card .muted{color:#6c757d;font-size:.82rem}
  .l9-btn{display:inline-block;background:#0d6efd;color:#fff;padding:8px 14px;border-radius:6px;text-decoration:none;font-size:.9rem}
  .l9-btn:hover{background:#0a58ca}
  .l9-disabled{background:#f8f9fa;border:2px dashed #adb5bd;border-radius:10px;padding:24px;text-align:center;margin-bottom:16px;color:#6c757d}
  .l9-emergency{background:#dc3545;color:#fff;padding:12px 16px;border-radius:8px;text-align:center;margin-bottom:16px;font-weight:700;font-size:1.05rem}
  .l9-emergency a{color:#fff;text-decoration:underline}
  .l9-actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}
</style>
</head>
<body>

<main class="container">
  <h1>Local Services — Gadag District</h1>

  <div class="l9-disabled">
    <strong>Staging only — disabled by default.</strong>
    This page shows a local business, agriculture and community service directory.
    Search and service requests are disabled until administrators review providers,
    signed customer identity/consent, rate limits and provider verification are
    implemented and tested. <code>LOCAL_SERVICES_ENABLED</code> and
    <code>LOCAL_SERVICE_REQUESTS_ENABLED</code> are currently <strong>false</strong>.
  </div>

  <div class="l9-emergency">
    🚨 Emergency (India-wide): <a href="tel:112">112</a> — Police, Fire, Ambulance. Works even without a SIM card.
  </div>

  <div class="l9-grid">
    <div class="l9-card">
      <div class="cat">agriculture</div>
      <h3>Karnataka Raitha Mitra</h3>
      <p>Official agriculture portal — scheme links and application guidance.</p>
      <p class="muted">Source: raitamitra.karnataka.gov.in</p>
    </div>
    <div class="l9-card">
      <div class="cat">veterinary</div>
      <h3>Animal Care</h3>
      <p>Official veterinary offices and general animal-care information.</p>
      <p class="muted">No diagnosis or medicine advice provided.</p>
    </div>
    <div class="l9-card">
      <div class="cat">community</div>
      <h3>Blood Donation</h3>
      <p>Authorised blood-bank contacts only, published after verification.</p>
      <p class="muted">No public donor contact list.</p>
    </div>
    <div class="l9-card">
      <div class="cat">electrician / plumber / mechanic</div>
      <h3>Local Repair Services</h3>
      <p>Provider listings pending admin review and verification.</p>
      <p class="muted">Availability not implied from listing.</p>
    </div>
    <div class="l9-card">
      <div class="cat">employment</div>
      <h3>National Career Service</h3>
      <p>Official employment and job-matching portal.</p>
      <p class="muted">Source: ncs.gov.in</p>
    </div>
    <div class="l9-card">
      <div class="cat">blood donation</div>
      <h3>Emergency Response Support System</h3>
      <p><a href="https://112.gov.in/" target="_blank" rel="noopener">112.gov.in</a> — official emergency portal.</p>
    </div>
  </div>

  <div class="l9-actions">
    <a class="l9-btn" href="essential-admin.php?csrf=<?= htmlspecialchars($csrf) ?>">Admin review (login required)</a>
  </div>

</main>
</body>
</html>
