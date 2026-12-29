<?php
// Stage 8 — Healthcare Essential Services Directory (Staging Only)
require_once __DIR__ . '/inc/header.php';

// STAGING ONLY — healthcare directory is not production-ready.
// Do not link from production navigation or expose to production customers.

$csrf = bin2hex(random_bytes(16));
$_SESSION['healthcare_csrf'] = $csrf;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Healthcare Essential Services — Gadag</title>
<link rel="stylesheet" href="/css/main.css">
<style>
  .h8-hero{background:#e8f5f2;padding:24px;border-radius:12px;margin-bottom:16px}
  .h8-disclaimer{background:#fff3cd;border-left:4px solid #ffc107;padding:12px 16px;font-size:0.9rem;color:#856404;margin-bottom:16px}
  .h8-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px;margin-bottom:20px}
  .h8-card{background:#fff;border:1px solid #ddd;border-radius:10px;padding:14px;box-shadow:0 2px 5px rgba(0,0,0,.04)}
  .h8-card h3{margin:0 0 6px;font-size:1.05rem;color:#0f5132}
  .h8-card .cat{font-size:.8rem;color:#6c757d;text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px}
  .h8-card p{font-size:.9rem;margin:4px 0;color:#444}
  .h8-card .tel{color:#0d6efd;font-weight:600}
  .h8-card .muted{color:#6c757d;font-size:.82rem}
  .h8-btn{display:inline-block;background:#0d6efd;color:#fff;padding:8px 14px;border-radius:6px;text-decoration:none;font-size:.9rem}
  .h8-btn:hover{background:#0a58ca}
  .h8-emergency{background:#dc3545;color:#fff;padding:12px 16px;border-radius:8px;text-align:center;margin-bottom:16px;font-weight:700;font-size:1.05rem}
  .h8-emergency a{color:#fff;text-decoration:underline}
  .h8-actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}
</style>
</head>
<body>

<main class="container">
  <h1>Healthcare Essential Services — Gadag</h1>

  <div class="h8-disclaimer">
    <strong>Staging only.</strong> KSR GURU JI is not a medical provider or emergency
    dispatcher. Listings are sourced from public portals (Arogya Karnataka, NHM, ERSS)
    and may be incomplete. Phone numbers are shown only after independent verification.
    Always confirm appointments directly with the facility. For emergencies call <strong>112</strong>.
  </div>

  <div class="h8-emergency">
    🚨 Emergency (India-wide): <a href="tel:112">112</a> — Police, Fire, Ambulance. Works even without a SIM card.
  </div>

  <div class="h8-actions">
    <a class="h8-btn" href="javascript:void(0)" id="emergencyBtn">Emergency contacts</a>
    <a class="h8-btn" href="essential-admin.php?csrf=<?= htmlspecialchars($csrf) ?>">Admin review (login required)</a>
  </div>

  <div class="h8-grid" id="results">
    <!-- results injected by JS -->
  </div>

  <template id="cardTpl">
    <div class="h8-card">
      <div class="cat" data-cat></div>
      <h3 data-name></h3>
      <p><strong>Address:</strong> <span data-address></span></p>
      <p><strong>City:</strong> <span data-city>, <span data-district></span> <span data-pincode></span></p>
      <p><strong>Type:</strong> <span data-type></span> · <strong>Source:</strong> <span data-source></span></p>
      <p class="tel" data-phone style="display:none"><a data-phone-link>Call</a></p>
      <p class="muted" data-status></p>
      <p class="muted" data-services style="display:none"><strong>Services:</strong> <span data-servicelist></span></p>
    </div>
  </template>

</main>

<script>
const tpl = document.getElementById('cardTpl');
const grid = document.getElementById('results');
const emergencyBtn = document.getElementById('emergencyBtn');

function render(rows){
  grid.innerHTML = '';
  if(!rows.length){
    grid.innerHTML = '<p class="muted">No facilities found.</p>';
    return;
  }
  rows.forEach(r=>{
    const n = tpl.content.cloneNode(true);
    n.querySelector('[data-name]').textContent = r.facility_name || 'Facility';
    n.querySelector('[data-cat]').textContent = (r.category||'clinic').toUpperCase();
    n.querySelector('[data-address]').textContent = r.address || '—';
    n.querySelector('[data-city]').textContent = r.city || '—';
    n.querySelector('[data-district]').textContent = r.district || '—';
    n.querySelector('[data-pincode]').textContent = r.pincode || '—';
    n.querySelector('[data-type]').textContent = r.facility_type || '—';
    n.querySelector('[data-source]').textContent = r.source_title || '—';
    n.querySelector('[data-status]').textContent = 'Status: '+(r.status||'—');

    const phoneEl = n.querySelector('[data-phone]');
    const phoneLink = n.querySelector('[data-phone-link]');
    if(r.phone && r.phone_link){
      phoneEl.style.display='';
      phoneEl.querySelector('a').href = r.phone_link;
      phoneLink.textContent = 'Call ' + r.phone;
    } else {
      phoneEl.style.display='none';
    }

    const svcEl = n.querySelector('[data-services]');
    const svcList = n.querySelector('[data-servicelist]');
    if(r.services && r.services.length){
      svcEl.style.display='';
      svcList.textContent = r.services.join(', ');
    } else {
      svcEl.style.display='none';
    }
    grid.appendChild(n);
  });
}

async function load(q='', category='', city=''){
  const url = new URL('/ai-enterprise/api.php', location.origin);
  url.searchParams.set('action','healthcare-directory-search');
  if(q) url.searchParams.set('q',q);
  if(category) url.searchParams.set('category',category);
  if(city) url.searchParams.set('city',city);
  const res = await fetch(url);
  const json = await res.json();
  render(json.data || []);
}

emergencyBtn.addEventListener('click', async ()=>{
  const url = new URL('/ai-enterprise/api.php', location.origin);
  url.searchParams.set('action','healthcare-emergency-contacts');
  const res = await fetch(url);
  const json = await res.json();
  render(json.data || []);
});

load();
</script>
</body>
</html>
