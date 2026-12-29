<?php
declare(strict_types=1);

$currentPage = 'essential-admin';
require_once __DIR__ . '/inc/auth_check.php';
require_once dirname(__DIR__) . '/config.php';

$csrf = admin_auth()->csrfToken();

$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'source_listed', 'official_source', 'verified', 'flagged', 'rejected'], true)) {
    $statusFilter = 'all';
}

$consentFilter = $_GET['consent'] ?? 'all';
if (!in_array($consentFilter, ['all', 'pending', 'granted', 'denied', 'expired'], true)) {
    $consentFilter = 'all';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Healthcare Essential Services — Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --clr-primary: #0f5132;
  --clr-primary-dark: #0a4028;
  --clr-bg: #f1f5f9;
  --clr-surface: #ffffff;
  --clr-border: #e2e8f0;
  --clr-text: #1e293b;
  --clr-text-muted: #64748b;
  --radius: 12px;
  --shadow: 0 20px 50px -10px rgba(0,0,0,0.1);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
  font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
  background: var(--clr-bg);
  color: var(--clr-text);
  line-height: 1.6;
}
.topbar {
  background: #fff; border-bottom: 1px solid var(--clr-border);
  padding: 16px 24px; display: flex; align-items: center; gap: 16px;
  position: sticky; top: 0; z-index: 100;
}
.topbar h1 { font-size: 1.1rem; font-weight: 800; color: var(--clr-primary); }
.container { max-width: 1200px; margin: 0 auto; padding: 24px; }
.toolbar {
  display: flex; gap: 12px; margin-bottom: 24px; flex-wrap: wrap;
  align-items: center;
}
select, input {
  padding: 10px 14px; border: 1px solid var(--clr-border); border-radius: 10px;
  font-size: 0.95rem; background: #fff;
}
.btn {
  padding: 10px 18px; border-radius: 10px; border: none; font-weight: 800;
  cursor: pointer; font-size: 0.95rem; transition: .2s;
}
.btn-primary { background: var(--clr-primary); color: #fff; }
.btn-primary:hover { background: var(--clr-primary-dark); }
.btn-ghost { background: transparent; color: var(--clr-text); border: 1px solid var(--clr-border); }
.btn-ghost:hover { background: #f8fafc; }
table { width: 100%; border-collapse: collapse; background: #fff; border-radius: var(--radius); overflow: hidden; border: 1px solid var(--clr-border); }
th { background: #f8fafc; text-align: left; padding: 14px 16px; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; color: var(--clr-text-muted); border-bottom: 1px solid var(--clr-border); }
td { padding: 14px 16px; border-bottom: 1px solid var(--clr-border); font-size: 0.95rem; vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover { background: #f8fafc; }
.badge {
  display: inline-block; font-size: 0.72rem; font-weight: 800; text-transform: uppercase;
  letter-spacing: 0.4px; padding: 4px 10px; border-radius: 20px;
}
.badge-source_listed { background: #e2e8f0; color: var(--clr-text); }
.badge-official_source { background: #dbeafe; color: #1d4ed8; }
.badge-verified { background: #d1fae5; color: #15803d; }
.badge-flagged { background: #fee2e2; color: #b91c1c; }
.badge-rejected { background: #f3f4f6; color: #6b7280; text-decoration: line-through; }
.badge-pending { background: #fef3c7; color: #92400e; }
.badge-granted { background: #d1fae5; color: #15803d; }
.badge-denied { background: #fee2e2; color: #b91c1c; }
.badge-expired { background: #e2e8f0; color: #64748b; }
.empty { text-align: center; padding: 60px 20px; color: var(--clr-text-muted); }
.empty i { font-size: 3rem; margin-bottom: 12px; color: #cbd5e1; }
.phone-link { color: var(--clr-primary); font-weight: 800; text-decoration: none; }
.source-link { color: var(--clr-primary); font-size: 0.85rem; text-decoration: none; word-break: break-all; }
.source-link:hover { text-decoration: underline; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.btn-approve { background: #15803d; color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-approve:hover { background: #166534; }
.btn-reject { background: #b91c1c; color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-reject:hover { background: #991b1b; }
.btn-review { background: var(--clr-primary); color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-review:hover { background: var(--clr-primary-dark); }
.toast { position: fixed; bottom: 24px; right: 24px; background: var(--clr-text); color: #fff; padding: 12px 18px; border-radius: 10px; display: none; font-size: 0.95rem; box-shadow: var(--shadow); }
.section-title { font-size: 1.1rem; font-weight: 800; margin: 30px 0 12px; color: var(--clr-text); }
</style>
</head>
<body>

<div class="topbar">
  <h1><i class="fa fa-hospital" style="margin-right:8px;color:var(--clr-primary);"></i>Healthcare Essential Services — Admin</h1>
</div>

<div class="container">
  <div class="toolbar">
    <button class="btn btn-ghost" onclick="location.href='directory-admin.php'">← Back to Directory</button>
    <span style="margin-left:auto; font-size:0.9rem; color:var(--clr-text-muted);">Staging only — healthcare listings</span>
  </div>

  <div class="section-title">Facilities</div>
  <div class="toolbar" style="margin-bottom:12px;">
    <select id="statusFilter">
      <option value="all">All statuses</option>
      <option value="source_listed">Source Listed</option>
      <option value="official_source">Official Source</option>
      <option value="verified">Verified</option>
      <option value="flagged">Flagged</option>
      <option value="rejected">Rejected</option>
    </select>
    <button class="btn btn-primary" id="refreshBtn"><i class="fa fa-refresh"></i> Refresh</button>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:220px;">Facility</th>
        <th style="width:120px;">Category</th>
        <th style="width:180px;">Location</th>
        <th style="width:140px;">Status</th>
        <th style="width:170px;">Phone</th>
        <th style="width:220px;">Source</th>
        <th style="width:150px;">Actions</th>
      </tr>
    </thead>
    <tbody id="itemsBody"></tbody>
  </table>
  <div class="empty" id="emptyState" style="display:none;">
    <i class="fa fa-inbox"></i>
    <p>No healthcare facilities to review.</p>
  </div>

  <div class="section-title">Appointment Consents</div>
  <div class="toolbar" style="margin-bottom:12px;">
    <select id="consentFilter">
      <option value="all">All consents</option>
      <option value="pending">Pending</option>
      <option value="granted">Granted</option>
      <option value="denied">Denied</option>
      <option value="expired">Expired</option>
    </select>
    <button class="btn btn-primary" id="refreshConsentBtn"><i class="fa fa-refresh"></i> Refresh</button>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:200px;">Patient</th>
        <th style="width:200px;">Facility</th>
        <th style="width:180px;">Appointment</th>
        <th style="width:140px;">Consent</th>
        <th style="width:160px;">Expires</th>
        <th style="width:140px;">Actions</th>
      </tr>
    </thead>
    <tbody id="consentsBody"></tbody>
  </table>
  <div class="empty" id="emptyConsentState" style="display:none;">
    <i class="fa fa-inbox"></i>
    <p>No appointment consents to review.</p>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
const API = '../ai-enterprise/api.php?action=';
const CSRF_TOKEN = <?= json_encode($csrf) ?>;
let currentStatus = <?= json_encode($statusFilter) ?>;
let currentConsent = <?= json_encode($consentFilter) ?>;

function adminCookie(){
  return document.cookie.match(/admin_session=([^;]+)/)?.[1] || '';
}

async function postForm(action, form){
  const res = await fetch(API + action, { method: 'POST', body: form });
  const json = await res.json();
  if (!json.success) throw new Error(json.error || 'Failed');
  return json;
}

async function loadItems() {
  const body = document.getElementById('itemsBody');
  const empty = document.getElementById('emptyState');
  body.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--clr-text-muted);"><i class="fa fa-circle-notch fa-spin" style="font-size:2rem;"></i> Loading...</td></tr>';
  empty.style.display = 'none';
  try {
    const form = new FormData();
    form.append('session_token', adminCookie());
    form.append('csrf_token', CSRF_TOKEN);
    if (currentStatus !== 'all') form.append('status', currentStatus);
    const res = await postForm('healthcare-admin-items', form);
    const items = res.data || [];
    body.innerHTML = '';
    if (items.length === 0) { empty.style.display = 'block'; return; }
    items.forEach(item => {
      const row = document.createElement('tr');
      row.innerHTML = `
        <td><strong>${escapeHtml(item.facility_name)}</strong></td>
        <td>${escapeHtml(item.category)}</td>
        <td>${escapeHtml(item.city || '—')}, ${escapeHtml(item.district || '—')}</td>
        <td><span class="badge badge-${item.status}">${escapeHtml(item.status)}</span></td>
        <td>${item.phone ? `<a href="tel:${item.phone}" class="phone-link">${escapeHtml(item.phone)}</a>` : '—'}</td>
        <td>${item.source_url ? `<a href="${escapeHtml(item.source_url)}" target="_blank" rel="noopener" class="source-link">${escapeHtml(item.source_title || 'source')}</a>` : '—'}</td>
        <td class="actions">
          ${item.status !== 'verified' ? `<button class="btn-approve" onclick="setItemStatus(${item.id}, 'verified')">Verify</button>` : ''}
          ${item.status !== 'rejected' ? `<button class="btn-reject" onclick="setItemStatus(${item.id}, 'rejected')">Reject</button>` : ''}
          <button class="btn-review" onclick="reviewItem(${item.id})">Review</button>
        </td>
      `;
      body.appendChild(row);
    });
  } catch (e) {
    body.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:#b91c1c;">${escapeHtml(e.message)}</td></tr>`;
  }
}

async function loadConsents() {
  const body = document.getElementById('consentsBody');
  const empty = document.getElementById('emptyConsentState');
  body.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;color:var(--clr-text-muted);"><i class="fa fa-circle-notch fa-spin" style="font-size:2rem;"></i> Loading...</td></tr>';
  empty.style.display = 'none';
  try {
    const form = new FormData();
    form.append('session_token', adminCookie());
    form.append('csrf_token', CSRF_TOKEN);
    if (currentConsent !== 'all') form.append('consent_status', currentConsent);
    const res = await postForm('healthcare-admin-consents', form);
    const items = res.data || [];
    body.innerHTML = '';
    if (items.length === 0) { empty.style.display = 'block'; return; }
    items.forEach(item => {
      const row = document.createElement('tr');
      row.innerHTML = `
        <td><strong>${escapeHtml(item.patient_name)}</strong></td>
        <td>${escapeHtml(item.facility_name)}</td>
        <td>${escapeHtml(item.appointment_slot)}</td>
        <td><span class="badge badge-${item.consent_status}">${escapeHtml(item.consent_status)}</span></td>
        <td>${escapeHtml(item.expires_at || '—')}</td>
        <td class="actions">
          ${item.consent_status !== 'granted' ? `<button class="btn-approve" onclick="setConsentStatus(${item.id}, 'granted')">Grant</button>` : ''}
          ${item.consent_status !== 'denied' ? `<button class="btn-reject" onclick="setConsentStatus(${item.id}, 'denied')">Deny</button>` : ''}
        </td>
      `;
      body.appendChild(row);
    });
  } catch (e) {
    body.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:30px;color:#b91c1c;">${escapeHtml(e.message)}</td></tr>`;
  }
}

async function setItemStatus(id, status) {
  try {
    const form = new FormData();
    form.append('session_token', adminCookie());
    form.append('csrf_token', CSRF_TOKEN);
    form.append('item_id', id);
    form.append('status', status);
    await postForm('healthcare-admin-set-status', form);
    showToast(`Item ${status}`);
    loadItems();
  } catch (e) {
    showToast('Error: ' + e.message);
  }
}

async function setConsentStatus(id, status) {
  try {
    const form = new FormData();
    form.append('session_token', adminCookie());
    form.append('csrf_token', CSRF_TOKEN);
    form.append('consent_id', id);
    form.append('consent_status', status);
    await postForm('healthcare-admin-set-consent', form);
    showToast(`Consent ${status}`);
    loadConsents();
  } catch (e) {
    showToast('Error: ' + e.message);
  }
}

function reviewItem(id) { showToast('Reviewing item ' + id); }

function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.style.display = 'block';
  setTimeout(() => t.style.display = 'none', 2500);
}
function escapeHtml(s){ return String(s??'').replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":"&#39;" }[m])); }

document.getElementById('statusFilter').addEventListener('change', e => {
  currentStatus = e.target.value;
  loadItems();
});
document.getElementById('refreshBtn').addEventListener('click', loadItems);
document.getElementById('consentFilter').addEventListener('change', e => {
  currentConsent = e.target.value;
  loadConsents();
});
document.getElementById('refreshConsentBtn').addEventListener('click', loadConsents);
loadItems();
loadConsents();
</script>
</body>
</html>
