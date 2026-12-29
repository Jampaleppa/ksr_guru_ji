<?php
// Stage 10 — Business & Employment Ecosystem (Staging Only)
require_once __DIR__ . '/inc/header.php';

// STAGING ONLY — business/employment pages are not production-ready.
// Do not link from production navigation or expose to production customers.
// All Stage 10 feature flags are disabled by default.
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Business & Employment — Gadag District</title>
<link rel="stylesheet" href="/css/main.css">
<style>
  .b10-hero{background:#f4f6f3;padding:24px;border-radius:12px;margin-bottom:16px}
  .b10-disclaimer{background:#fff3cd;border-left:4px solid #ffc107;padding:12px 16px;font-size:0.9rem;color:#856404;margin-bottom:16px}
  .b10-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px;margin-bottom:20px}
  .b10-card{background:#fff;border:1px solid #ddd;border-radius:10px;padding:14px;box-shadow:0 2px 5px rgba(0,0,0,.04)}
  .b10-card h3{margin:0 0 6px;font-size:1.05rem;color:#0f5132}
  .b10-card .cat{font-size:.8rem;color:#6c757d;text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px}
  .b10-card p{font-size:.9rem;margin:4px 0;color:#444}
  .b10-card .tel{color:#0d6efd;font-weight:600}
  .b10-card .muted{color:#6c757d;font-size:.82rem}
  .b10-btn{display:inline-block;background:#0d6efd;color:#fff;padding:8px 14px;border-radius:6px;text-decoration:none;font-size:.9rem}
  .b10-btn:hover{background:#0a58ca}
  .b10-disabled{background:#f8f9fa;border:2px dashed #adb5bd;border-radius:10px;padding:24px;text-align:center;margin-bottom:16px;color:#6c757d}
  .b10-emergency{background:#dc3545;color:#fff;padding:12px 16px;border-radius:8px;text-align:center;margin-bottom:16px;font-weight:700;font-size:1.05rem}
  .b10-emergency a{color:#fff;text-decoration:underline}
  .b10-actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}
</style>
</head>
<body>

<main class="container">
  <h1>Business & Employment — Gadag District</h1>

  <div class="b10-disabled">
    <strong>Staging only — disabled by default.</strong>
    This page provides information about business onboarding, shop verification,
    job opportunities, wholesale supplier enquiries and official MSME/employment
    resources. No seller accounts, jobs, campaigns or outbound messages are
    enabled here until authentication/authorisation, CSRF protection, rate
    limits, consent and audit controls are tested.
  </div>

  <div class="b10-emergency">
    🚨 Emergency (India-wide): <a href="tel:112">112</a> — Police, Fire, Ambulance. Works even without a SIM card.
  </div>

  <div class="b10-grid">
    <div class="b10-card">
      <div class="cat">seller onboarding</div>
      <h3>Seller Recruitment</h3>
      <p>Human-reviewed shop verification status model. Enquiries default to
      <code>pending_review</code> and require an authenticated human reviewer.</p>
    </div>
    <div class="b10-card">
      <div class="cat">job marketplace</div>
      <h3>Employer Job Listings</h3>
      <p>Moderated job marketplace foundation. Job posts must be screened for
      fraud and discriminatory or misleading content.</p>
    </div>
    <div class="b10-card">
      <div class="cat">job applications</div>
      <h3>Job Application Intake</h3>
      <p>Schema with consent and pseudonymous applicant reference hash. No
      Aadhaar/PAN, bank details, OTPs or passwords collected.</p>
    </div>
    <div class="b10-card">
      <div class="cat">wholesale / partnership</div>
      <h3>Supplier &amp; Franchise Enquiries</h3>
      <p>Wholesale supplier discovery, partnership and franchise enquiry
      categories pending review.</p>
    </div>
    <div class="b10-card">
      <div class="cat">official resources</div>
      <h3>MSME / Employment Links</h3>
      <p><a href="https://udyamregistration.gov.in/">Udyam Registration</a> ·
      <a href="https://msme.gov.in/">Ministry of MSME</a> ·
      <a href="https://www.ncs.gov.in/">National Career Service</a> ·
      <a href="https://www.myscheme.gov.in/">myScheme</a></p>
    </div>
    <div class="b10-card">
      <div class="cat">campaign briefs</div>
      <h3>Advertising Campaign Briefs</h3>
      <p>Draft only — no publishing or spend enabled.</p>
    </div>
  </div>

  <div class="b10-actions">
    <a class="b10-btn" href="essential-admin.php">Admin review (login required)</a>
  </div>

</main>
</body>
</html>
