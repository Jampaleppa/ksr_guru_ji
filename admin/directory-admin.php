<?php
declare(strict_types=1);

$currentPage = 'directory-admin';
require_once __DIR__ . '/inc/auth_check.php';
require_once dirname(__DIR__) . '/config.php';

$csrf = admin_auth()->csrfToken();

$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'source_listed', 'official_source', 'verified', 'flagged', 'rejected'], true)) {
    $statusFilter = 'all';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Directory Items Review — Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --clr-primary: #2563EB;
  --clr-primary-dark: #1D4ED8;
  --clr-bg: #F1F5F9;
  --clr-surface: #FFFFFF;
  --clr-border: #E2E8F0;
  --clr-text: #1E293B;
  --clr-text-muted: #64748B;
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
.topbar h1 { font-size: 1.1rem; font-weight: 800; }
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
.btn-ghost:hover { background: #F8FAFC; }
table { width: 100%; border-collapse: collapse; background: #fff; border-radius: var(--radius); overflow: hidden; border: 1px solid var(--clr-border); }
th { background: #F8FAFC; text-align: left; padding: 14px 16px; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; color: var(--clr-text-muted); border-bottom: 1px solid var(--clr-border); }
td { padding: 14px 16px; border-bottom: 1px solid var(--clr-border); font-size: 0.95rem; vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover { background: #F8FAFC; }
.badge {
  display: inline-block; font-size: 0.72rem; font-weight: 800; text-transform: uppercase;
  letter-spacing: 0.4px; padding: 4px 10px; border-radius: 20px;
}
.badge-source_listed { background: #E2E8F0; color: var(--clr-text); }
.badge-official_source { background: #DBEAFE; color: #1D4ED8; }
.badge-verified { background: #D1FAE5; color: #15803D; }
.badge-flagged { background: #FEE2E2; color: #B91C1C; }
.badge-rejected { background: #F3F4F6; color: #6B7280; text-decoration: line-through; }
.empty { text-align: center; padding: 60px 20px; color: var(--clr-text-muted); }
.empty i { font-size: 3rem; margin-bottom: 12px; color: #CBD5E1; }
.phone-link { color: var(--clr-primary); font-weight: 800; text-decoration: none; }
.source-link { color: var(--clr-primary); font-size: 0.85rem; text-decoration: none; word-break: break-all; }
.source-link:hover { text-decoration: underline; }
.actions { display: flex; gap: 8px; }
.btn-approve { background: #15803D; color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-approve:hover { background: #166534; }
.btn-reject { background: #B91C1C; color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-reject:hover { background: #991B1B; }
.btn-review { background: var(--clr-primary); color: #fff; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; border: none; cursor: pointer; }
.btn-review:hover { background: var(--clr-primary-dark); }
.toast { position: fixed; bottom: 24px; right: 24px; background: var(--clr-text); color: #fff; padding: 12px 18px; border-radius: 10px; display: none; font-size: 0.95rem; box-shadow: var(--shadow); }
</style>
</head>
<body>

<div class="topbar">
  <h1><i class="fa fa-building-columns" style="margin-right:8px;color:var(--clr-primary);"></i>Directory Items Review</h1>
</div>

<div class="container">
  <div class="toolbar">
    <select id="statusFilter">
      <option value="all">All statuses</option>
      <option value="source_listed">Source Listed</option>
      <option value="official_source">Official Source</option>
      <option value="verified">Verified</option>
      <option value="flagged">Flagged</option>
      <option value="rejected">Rejected</option>
    </select>
    <button class="btn btn-primary" id="refreshBtn"><i class="fa fa-refresh"></i> Refresh</button>
    <span style="margin-left:auto; font-size:0.9rem; color:var(--clr-text-muted);">Directory items pending review</span>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:220px;">Title</th>
        <th style="width:120px;">Category</th>
        <th style="width:160px;">Location</th>
        <th style="width:140px;">Status</th>
        <th style="width:180px;">Phone</th>
        <th style="width:220px;">Source</th>
        <th style="width:150px;">Actions</th>
      </tr>
    </thead>
    <tbody id="itemsBody"></tbody>
  </table>
  <div class="empty" id="emptyState" style="display:none;">
    <i class="fa fa-inbox"></i>
    <p>No directory items to review.</p>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
const API = 'ai-enterprise/api.php?action=';
const CSRF_TOKEN = <?= json_encode($csrf) ?>;
let currentStatus = <?= json_encode($statusFilter) ?>;

async function loadItems() {
  const body = document.getElementById('itemsBody');
  const empty = document.getElementById('emptyState');
  body.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--clr-text-muted);"><i class="fa fa-circle-notch fa-spin" style="font-size:2rem;"></i> Loading...</td></tr>';
  empty.style.display = 'none';
  try {
    const form = new FormData();
    form.append('session_token', document.cookie.match(/admin_session=([^;]+)/)?.[1] || '');
    form.append('csrf_token', CSRF_TOKEN);
    if (currentStatus !== 'all') form.append('status', currentStatus);
    const res = await fetch(API + 'admin-directory-items', { method: 'POST', body: form });
    const json = await res.json();
    if (!json.success) throw new Error(json.error || 'Failed to load');
    const items = json.data || [];
    body.innerHTML = '';
    if (items.length === 0) { empty.style.display = 'block'; return; }
    items.forEach(item => {
      const row = document.createElement('tr');
      row.innerHTML = `
        <td><strong>${escapeHtml(item.title)}</strong></td>
        <td>${escapeHtml(item.category)}</td>
        <td>${escapeHtml(item.location || '—')}</td>
        <td><span class="badge badge-${item.status}">${escapeHtml(item.status)}</span></td>
        <td>${item.phone ? `<a href="tel:${item.phone}" class="phone-link">${escapeHtml(item.phone)}</a>` : '—'}</td>
        <td>${item.source_url ? `<a href="${escapeHtml(item.source_url)}" target="_blank" rel="noopener" class="source-link">${escapeHtml(item.source_title || 'source')}</a>` : '—'}</td>
        <td class="actions">
          ${item.status !== 'verified' ? `<button class="btn-approve" onclick="setStatus(${item.id}, 'verified')">Verify</button>` : ''}
          ${item.status !== 'rejected' ? `<button class="btn-reject" onclick="setStatus(${item.id}, 'rejected')">Reject</button>` : ''}
          <button class="btn-review" onclick="reviewItem(${item.id})">Review</button>
        </td>
      `;
      body.appendChild(row);
    });
  } catch (e) {
    body.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:#B91C1C;">${escapeHtml(e.message)}</td></tr>`;
  }
}

async function setStatus(id, status) {
  try {
    const form = new FormData();
    form.append('session_token', document.cookie.match(/admin_session=([^;]+)/)?.[1] || '');
    form.append('csrf_token', CSRF_TOKEN);
    form.append('item_id', id);
    form.append('status', status);
    const res = await fetch(API + 'admin-directory-set-status', { method: 'POST', body: form });
    const json = await res.json();
    if (!json.success) throw new Error(json.error || 'Failed');
    showToast(`Item ${status}`);
    loadItems();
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
loadItems();
</script>
</body>
</html>
