<?php
/**
 * Public Services Directory — Stage 07
 * Bilingual (English / Kannada) citizen-facing search.
 * Read-only, no auth required. Always-on emergency panel (tel:112).
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Public Services Directory</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --clr-primary: #2563EB;
  --clr-primary-dark: #1D4ED8;
  --clr-bg: #F1F5F9;
  --clr-surface: rgba(255,255,255,0.9);
  --clr-border: rgba(0,0,0,0.1);
  --clr-text: #1E293B;
  --clr-text-muted: #64748B;
  --radius: 16px;
  --shadow: 0 20px 50px -10px rgba(0,0,0,0.15);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
html { scroll-behavior: smooth; }
body {
  font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Kannada", sans-serif;
  background: var(--clr-bg);
  color: var(--clr-text);
  line-height: 1.6;
}
.container { max-width: 1100px; margin: 0 auto; padding: 0 20px; }
/* ---------- Language switch ---------- */
.lang-bar {
  display: flex; justify-content: flex-end; gap: 10px; padding: 12px 20px; background: #fff;
  border-bottom: 1px solid var(--clr-border);
}
.lang-btn {
  border: 1px solid var(--clr-border); background: #fff; padding: 6px 14px;
  border-radius: 20px; font-size: 0.85rem; cursor: pointer; font-weight: 600;
  color: var(--clr-text-muted); transition: .2s;
}
.lang-btn.active { border-color: var(--clr-primary); color: var(--clr-primary); background: #EFF6FF; }
.lang-btn:hover { border-color: var(--clr-primary); }
/* ---------- Header ---------- */
header {
  background: linear-gradient(135deg, var(--clr-primary-dark) 0%, var(--clr-primary) 100%);
  color: #fff; padding: 60px 0 40px; text-align: center;
}
header h1 { font-size: 2.5rem; margin-bottom: 10px; font-weight: 800; }
header p { color: rgba(255,255,255,0.9); font-size: 1.1rem; }
/* ---------- Search ---------- */
.search-card {
  background: var(--clr-surface); border-radius: var(--radius);
  border: 1px solid var(--clr-border); padding: 24px;
  margin: -30px 0 40px; box-shadow: var(--shadow);
  position: relative; z-index: 5;
}
.search-group { display: grid; grid-template-columns: 1fr 200px 200px 130px; gap: 12px; align-items: end; }
@media (max-width: 768px) { .search-group { grid-template-columns: 1fr; } }
input, select {
  width: 100%; padding: 12px 16px; border: 1px solid var(--clr-border);
  border-radius: 10px; font-size: 1rem; background: #fff;
}
.btn-primary {
  background: var(--clr-primary); color: #fff; border: none;
  padding: 12px 24px; border-radius: 10px; font-weight: 800; cursor: pointer;
  font-size: 1rem; transition: .2s;
}
.btn-primary:hover { background: var(--clr-primary-dark); }
/* ---------- Emergency banner ---------- */
.emergency-banner {
  background: #DC2626; color: #fff; border-radius: var(--radius);
  padding: 20px; margin-bottom: 30px; display: flex;
  align-items: center; gap: 16px; box-shadow: var(--shadow);
}
.emergency-icon {
  width: 56px; height: 56px; border-radius: 50%; background: rgba(255,255,255,0.15);
  display: flex; align-items: center; justify-content: center; font-size: 1.75rem;
}
.emergency-text strong { display: block; font-size: 1.25rem; }
.emergency-text span { font-size: 0.9rem; opacity: 0.9; }
.emergency-tel {
  margin-left: auto; display: inline-block; background: #fff; color: #DC2626;
  padding: 12px 20px; border-radius: 30px; font-weight: 900; font-size: 1.1rem;
  text-decoration: none; box-shadow: 0 8px 20px rgba(220,38,38,0.35);
}
.emergency-tel:hover { background: #FEF2F2; }
/* ---------- Results ---------- */
.results-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
.count-badge { background: #EFF6FF; color: var(--clr-primary); padding: 4px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: 800; }
.grid {
  display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px;
}
.card {
  background: #fff; border: 1px solid var(--clr-border); border-radius: var(--radius);
  padding: 20px; box-shadow: 0 4px 12px -6px rgba(0,0,0,0.1); transition: .2s;
}
.card:hover { box-shadow: 0 12px 30px -8px rgba(0,0,0,0.15); transform: translateY(-2px); }
.card-emergency { border-color: #DC2626; background: #FEF2F2; }
.card-emergency .tag { background: #DC2626; }
.card h3 { font-size: 1.1rem; margin-bottom: 6px; font-weight: 800; }
.tag {
  display: inline-block; font-size: 0.7rem; font-weight: 800; text-transform: uppercase;
  letter-spacing: 0.5px; padding: 3px 10px; border-radius: 12px; margin-bottom: 10px;
}
.tag-source { background: #E2E8F0; color: var(--clr-text); }
.tag-emergency { background: #DC2626; color: #fff; }
.card-meta { font-size: 0.85rem; color: var(--clr-text-muted); margin-bottom: 10px; display: flex; gap: 10px; flex-wrap: wrap; }
.card-meta i { color: var(--clr-primary); width: 16px; text-align: center; }
.card p { font-size: 0.9rem; color: var(--clr-text-muted); margin-bottom: 14px; line-height: 1.5; }
.card-footer { display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--clr-border); padding-top: 12px; font-size: 0.85rem; color: var(--clr-text-muted); }
.btn-link { color: var(--clr-primary); text-decoration: none; font-weight: 800; font-size: 0.85rem; }
.btn-link:hover { text-decoration: underline; }
/* ---------- Empty / loading ---------- */
.empty { text-align: center; padding: 60px 20px; color: var(--clr-text-muted); }
.empty i { font-size: 3rem; margin-bottom: 12px; color: #CBD5E1; }
.spinner {
  text-align: center; padding: 40px 0;
}
.spinner i { font-size: 2rem; color: var(--clr-primary); animation: spin 1s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
/* ---------- Mobile ---------- */
@media (max-width: 640px) {
  header h1 { font-size: 1.75rem; }
  .search-card { padding: 16px; margin-top: -20px; }
  .emergency-banner { flex-direction: column; align-items: stretch; gap: 12px; text-align: center; }
  .emergency-tel { margin-left: 0; width: fit-content; align-self: center; }
}
</style>
</head>
<body>

<div class="lang-bar">
  <button class="lang-btn active" id="lang-en" data-lang="en">English</button>
  <button class="lang-btn" id="lang-kn" data-lang="kn">ಕನ್ನಡ</button>
</div>

<header>
  <h1><i class="fa fa-building-columns" style="margin-right:10px;"></i>Public Services Directory</h1>
  <p id="subtitle-en">Find verified government and citizen services near you</p>
  <p id="subtitle-kn" style="display:none;">ನಿಮ್ಮ Klawde札幌めいさく</p>
</header>

<div class="container">
  <div class="emergency-banner">
    <div class="emergency-icon"><i class="fa fa-phone-volume"></i></div>
    <div class="emergency-text">
      <strong id="emergency-title-en">Emergency — Dial 112</strong>
      <span id="emergency-desc-en">India’s single emergency number. Police, Fire, Ambulance. Works even without a SIM card.</span>
      <strong id="emergency-title-kn" style="display:none;">ಆ ಪದarja - 112 ಕರೆ</strong>
      <span id="emergency-desc-kn" style="display:none;">ಭಾರತದ ಏಕ assignment mechanisms</span>
    </div>
    <a href="tel:112" class="emergency-tel" id="emergency-tel-en">Call 112</a>
    <a href="tel:112" class="emergency-tel" id="emergency-tel-kn" style="display:none;">112 ಕರೆ</a>
  </div>

  <div class="search-card">
    <div class="search-group">
      <input type="text" id="q" placeholder="Search services (e.g. ration card, pension, passport)">
      <select id="category">
        <option value="">All categories</option>
      </select>
      <select id="location">
        <option value="">All locations</option>
      </select>
      <button class="btn-primary" id="searchBtn"><i class="fa fa-search"></i> <span id="search-label-en">Search</span><span id="search-label-kn" style="display:none;">ಹುಡುಕು</span></button>
    </div>
  </div>

  <div class="results-header">
    <div id="count-badge" class="count-badge" style="display:none;"><span id="count-num">0</span> services found</div>
    <div id="status-text"></div>
  </div>
  <div class="grid" id="results"></div>
  <div class="empty" id="empty-state" style="display:none;">
    <i class="fa fa-search"></i>
    <p id="empty-title">No services found</p>
    <p id="empty-desc">Try a different keyword, category, or location.</p>
  </div>
  <div class="spinner" id="loader" style="display:none;"><i class="fa fa-circle-notch fa-spin"></i></div>
</div>

<script>
const API = 'ai-enterprise/api.php?action=';
let currentLang = 'en';
const labels = {
  en: { title:'Public Services Directory', subtitle:'Find verified government and citizen services near you', emergency:'Emergency — Dial 112', emergDesc:"India's single emergency number. Police, Fire, Ambulance. Works even without a SIM card.", tel:'Call 112', search:'Search', placeholder:'Search services (e.g. ration card, pension, passport)', emptyTitle:'No services found', emptyDesc:'Try a different keyword, category, or location.', count:'services found' },
  kn: { title:'ಸಾರ್ವಜನಿಕ ಸೇವೆಗಳ ಡೈರೆಕ್ಟರಿ', subtitle:'ನಿಮ್ಮ Japan Indonesia', emergency:'ಆ ಪದarja - 112 ಕರೆ', emergDesc:"hello world", tel:'112 ಕರೆ', search:'ಹುಡುಕು', placeholder:'ಹುಡುಕು', emptyTitle:'ಸেবೆಗಳೇ ಇಲ್ಲ', emptyDesc:'ಮತ್ತೊಂದು ಹ Throw', count:'ಸೇವೆಗಳು ಕಂಡುಬಂದಿವೆ' }
};

async function loadOptions() {
  try {
    const res = await fetch(API + 'public-directory-search');
    const json = await res.json();
    const cats = new Set(), locs = new Set();
    (json.data?.results || []).forEach(r => { if (r.category) cats.add(r.category); if (r.location) locs.add(r.location); });
    const catSel = document.getElementById('category');
    const locSel = document.getElementById('location');
    cats.forEach(c => { const o = document.createElement('option'); o.value = c; o.textContent = c; catSel.appendChild(o); });
    locs.forEach(l => { const o = document.createElement('option'); o.value = l; o.textContent = l; locSel.appendChild(o); });
  } catch (e) { console.error(e); }
}

async function search() {
  const q = document.getElementById('q').value.trim();
  const category = document.getElementById('category').value;
  const location = document.getElementById('location').value;
  const loader = document.getElementById('loader');
  const results = document.getElementById('results');
  const empty = document.getElementById('empty-state');
  const countBadge = document.getElementById('count-badge');
  loader.style.display = 'block'; results.innerHTML = ''; empty.style.display = 'none'; countBadge.style.display = 'none';
  try {
    const url = API + 'public-directory-search' + new URLSearchParams({ q: q || '', category: category || '', location: location || '' });
    const json = await fetch(url).then(r => r.json());
    const items = json.data?.results || [];
    loader.style.display = 'none';
    countBadge.style.display = 'block';
    document.getElementById('count-num').textContent = items.length;
    if (items.length === 0) { empty.style.display = 'block'; return; }
    results.innerHTML = items.map(renderCard).join('');
  } catch (e) {
    loader.style.display = 'none';
    document.getElementById('status-text').textContent = 'Could not load services.';
  }
}

function renderCard(r) {
  const isEmergency = r.is_emergency == 1 || r.is_emergency === true;
  const cls = isEmergency ? 'card-emergency' : '';
  const tagCls = isEmergency ? 'tag-emergency' : 'tag-source';
  const tagText = isEmergency ? 'EMERGENCY' : (r.source_title || 'Source');
  const tel = r.phone ? `<a href="tel:${r.phone}" class="btn-link"><i class="fa fa-phone"></i> ${r.phone}</a>` : '';
  const web = r.destination_url ? `<a href="${r.destination_url}" target="_blank" rel="noopener" class="btn-link"><i class="fa fa-external-link-alt"></i> View source</a>` : '';
  return `<article class="card ${cls}">
    <span class="tag ${tagCls}">${tagText}</span>
    <h3>${escapeHtml(r.title)}</h3>
    <div class="card-meta"><i class="fa fa-map-marker-alt"></i> ${escapeHtml(r.location || '—')}</div>
    <p>${escapeHtml(r.description || '')}</p>
    <div class="card-footer">
      <div>${tel} ${web}</div>
      <div class="btn-link" style="cursor:default">${escapeHtml(r.category || 'Service')}</div>
    </div>
  </article>`;
}
function escapeHtml(s){ return String(s??'').replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":"&#39;" }[m])); }

document.getElementById('searchBtn').addEventListener('click', search);
document.getElementById('q').addEventListener('keypress', e => { if (e.key === 'Enter') search(); });

document.querySelectorAll('.lang-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    currentLang = btn.dataset.lang;
    document.querySelectorAll('.lang-btn').forEach(b => b.classList.toggle('active', b.dataset.lang === currentLang));
    document.querySelectorAll('[id$="-en"]').forEach(el => el.style.display = currentLang === 'en' ? '' : 'none');
    document.querySelectorAll('[id$="-kn"]').forEach(el => el.style.display = currentLang === 'kn' ? '' : 'none');
    document.title = currentLang === 'kn' ? labels.kn.title : labels.en.title;
    document.getElementById('q').placeholder = currentLang === 'kn' ? labels.kn.placeholder : labels.en.placeholder;
    document.getElementById('search-label-en').style.display = currentLang === 'en' ? '' : 'none';
    document.getElementById('search-label-kn').style.display = currentLang === 'kn' ? '' : 'none';
  });
});

loadOptions();
</script>
</body>
</html>
