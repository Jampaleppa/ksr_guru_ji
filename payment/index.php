<?php
declare(strict_types=1);

require_once __DIR__ . '/../payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\PaymentRouter;
use KsrPay\SecurityManager;

if (session_status() === PHP_SESSION_NONE) { session_start(); }

$userId  = SecurityManager::getActiveUserId();
$orderId = (int)($_GET['oid'] ?? 0);

if ($orderId < 1) { header('Location: /'); exit; }
if (!SecurityManager::canAccessOrder($pdo, $orderId)) {
    if ($userId < 1) {
        header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/')); exit;
    }
    header('Location: /'); exit;
}

// Load order (server side — verified ownership above)
$oStmt = $pdo->prepare(
    "SELECT o.*, COUNT(oi.id) AS item_count
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     WHERE o.id = ?
     GROUP BY o.id LIMIT 1"
);
$oStmt->execute([$orderId]);
$order = $oStmt->fetch(PDO::FETCH_ASSOC);

if (!$order) { header('Location: /'); exit; }

// Order items (LEFT JOIN so custom items without product_id are never hidden)
$iStmt = $pdo->prepare(
    "SELECT oi.quantity, oi.price, oi.total,
            COALESCE(NULLIF(p.name, ''), oi.product_name, 'Item') AS name,
            p.unit
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ? ORDER BY oi.id"
);
$iStmt->execute([$orderId]);
$items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

// Enabled payment methods (with resilient fallback if table is empty)
$methods = [];
try {
    $mStmt = $pdo->query(
        "SELECT code, label, description, icon FROM payment_methods WHERE is_enabled=1 ORDER BY display_order"
    );
    $methods = $mStmt ? $mStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (\Throwable $ignore) {}
if (empty($methods)) {
    $methods = [
        ['code' => 'upi', 'label' => 'UPI / QR Code (GPay, PhonePe, Paytm)', 'description' => 'Pay directly via UPI ID or QR Code (0% fee)', 'icon' => 'fa-qrcode'],
        ['code' => 'cod', 'label' => 'Cash on Delivery', 'description' => 'Pay cash or scan QR at your doorstep', 'icon' => 'fa-money-bill-wave'],
        ['code' => 'bank_transfer', 'label' => 'Bank Transfer (NEFT / IMPS)', 'description' => 'Transfer directly to KSR GURU JI SBI account', 'icon' => 'fa-university'],
    ];
}

$calc         = new AmountCalculator();
$sec          = new SecurityManager();
$router       = new PaymentRouter($pdo);
$csrf         = $sec->generateCSRFToken();
$rawAmount    = (!empty($order['net_amount']) && (float)$order['net_amount'] > 0) ? (float)$order['net_amount'] : (float)($order['total'] ?? 0);
$amountPaise  = $calc->toPaise($rawAmount);
$total        = $calc->formatINR($amountPaise);

$errMap = [
    'csrf'           => 'Your security session expired. Please choose a payment method again.',
    'invalid_method' => 'Please select a valid payment method before continuing.',
    'cod_limit'      => 'Cash on Delivery is available only for orders up to ₹2,000. Please use UPI or Bank Transfer.',
    'create_failed'  => 'Unable to initialize payment. Please try again or pick another method.',
];
$errCode = trim((string)($_GET['err'] ?? ''));
$errText = $errMap[$errCode] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Select Payment — KSR GURU JI PAY</title>
<link rel="stylesheet" href="/assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7f6;font-family:'Segoe UI',system-ui,sans-serif;color:#1f2937}
.pay-card{max-width:540px;margin:1.25rem auto 2.5rem;padding:1.4rem;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.08);background:#fff}
@media(max-width:560px){.pay-card{margin:.75rem;padding:1.1rem}}
.method-btn{display:flex;align-items:center;gap:1rem;width:100%;min-height:60px;padding:.95rem 1.1rem;margin-bottom:.75rem;border:2px solid #e5e7eb;border-radius:12px;background:#fff;cursor:pointer;font-size:1rem;text-align:left;transition:border-color .18s,box-shadow .18s,background .18s}
.method-btn:hover:not(:disabled),.method-btn.selected{border-color:#1a7f4b;background:#f0fdf6;box-shadow:0 0 0 3px rgba(26,127,75,.14)}
.method-btn:focus-visible{outline:3px solid #1a7f4b;outline-offset:2px}
.method-btn i{font-size:1.35rem;color:#1a7f4b;width:28px;text-align:center;flex-shrink:0}
.method-meta{flex:1;min-width:0}
.method-meta strong{display:block;font-size:.98rem;color:#111827}
.method-meta small{display:block;color:#6b7280;font-size:.8rem;margin-top:2px;line-height:1.35}
.amount-row{display:flex;justify-content:space-between;padding:.35rem 0;font-size:.92rem}
.amount-total{font-size:1.15rem;font-weight:700;border-top:2px solid #e5e7eb;padding-top:.55rem;margin-top:.35rem;color:#111827}
.btn-proceed{width:100%;min-height:50px;padding:.9rem;background:#1a7f4b;color:#fff;font-size:1.05rem;font-weight:700;border:none;border-radius:10px;cursor:pointer;margin-top:.9rem;display:flex;align-items:center;justify-content:center;gap:.5rem}
.btn-proceed:hover:not(:disabled){background:#15653b}
.btn-proceed:disabled{opacity:.45;cursor:not-allowed}
.disabled-method{opacity:.52;cursor:not-allowed;background:#f9fafb}
.err-banner{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:.75rem 1rem;margin-bottom:1rem;font-size:.88rem;display:flex;align-items:flex-start;gap:.55rem}
.pill-tag{margin-left:auto;font-size:.72rem;background:#f3f4f6;color:#4b5563;padding:.22rem .55rem;border-radius:6px;white-space:nowrap;font-weight:600}
.pill-tag.available{background:#dcfce7;color:#166534}
.pill-tag.unavailable{background:#fee2e2;color:#991b1b}
.pill-tag.warning{background:#ffedd5;color:#9a3412}
.live-bar{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.75rem;font-size:.78rem;color:#6b7280;background:#f9fafb;padding:.5rem .75rem;border-radius:8px;border:1px solid #e5e7eb}
.live-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;margin-right:6px}
.live-dot.warn{background:#f59e0b}
.live-dot.off{background:#ef4444}
.refresh-link{background:#fff;border:1px solid #d1d5db;border-radius:16px;padding:.25rem .65rem;font-size:.74rem;font-weight:600;color:#1a7f4b;cursor:pointer}
</style>
</head>
<body>
<?php if (file_exists(__DIR__ . '/../global-header.php')) include __DIR__ . '/../global-header.php'; ?>

<div class="pay-card">
  <h2 style="margin:0 0 .25rem;display:flex;align-items:center;gap:.5rem;font-size:1.3rem;">
    <i class="fas fa-lock" style="color:#1a7f4b;"></i> KSR GURU JI PAY
  </h2>
  <p style="color:#6b7280;font-size:.88rem;margin:0 0 1rem;">Order #<?= htmlspecialchars($order['order_number']) ?></p>

  <?php if ($errText !== ''): ?>
    <div class="err-banner" role="alert">
      <i class="fas fa-exclamation-circle" style="margin-top:2px;"></i>
      <span><?= htmlspecialchars($errText) ?></span>
    </div>
  <?php endif; ?>

  <!-- Order Summary -->
  <div style="background:#f9fafb;border:1px solid #f0f0f0;border-radius:10px;padding:.95rem;margin-bottom:1.2rem">
    <?php foreach ($items as $item): ?>
      <div class="amount-row">
        <span><?= htmlspecialchars($item['name']) ?> × <?= (int)$item['quantity'] ?></span>
        <span>₹<?= number_format((float)$item['total'], 2) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!empty($order['delivery_charge']) && (float)$order['delivery_charge'] > 0): ?>
    <div class="amount-row"><span>Delivery</span><span>₹<?= number_format((float)$order['delivery_charge'], 2) ?></span></div>
    <?php endif; ?>
    <?php if (!empty($order['discount']) && (float)$order['discount'] > 0): ?>
    <div class="amount-row" style="color:#1a7f4b"><span>Discount</span><span>− ₹<?= number_format((float)$order['discount'], 2) ?></span></div>
    <?php endif; ?>
    <div class="amount-row amount-total"><span>Total Payable</span><span><?= $total ?></span></div>
  </div>

  <!-- Payment Methods -->
  <p style="font-weight:700;margin:0 0 .5rem;font-size:.95rem;">Select payment method:</p>
  <div class="live-bar" aria-live="polite">
    <span><span class="live-dot" id="liveDot"></span><span id="liveStatusText">Checking live availability...</span></span>
    <button type="button" class="refresh-link" id="refreshMethodsBtn"><i class="fas fa-sync-alt"></i> Refresh</button>
  </div>
  <div id="globalMaintBanner" class="err-banner" style="display:none;" role="alert">
    <i class="fas fa-exclamation-triangle" style="margin-top:2px;"></i>
    <span id="globalMaintText"></span>
  </div>
  <form id="payForm" method="post" action="/payment/create_payment.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="order_id"   value="<?= $orderId ?>">
    <input type="hidden" name="method"     id="selectedMethod" value="">

    <div role="radiogroup" aria-label="Payment methods" id="methodsGroup">
    <?php foreach ($methods as $m): ?>
      <?php
        $code        = (string)$m['code'];
                $comingSoon  = in_array($code, ['wallet'], true);
                $eligibility = $comingSoon ? ['eligible' => false, 'reason' => 'Coming Soon'] : $router->isMethodEligible($code, $amountPaise);
                $isDisabled  = $comingSoon || empty($eligibility['eligible']);
                $tagText     = $comingSoon ? 'Coming Soon' : ($isDisabled ? 'Unavailable' : 'Available');
                $tagClass    = $comingSoon ? '' : ($isDisabled ? 'unavailable' : 'available');
      ?>
      <button type="button"
              class="method-btn <?= $isDisabled ? 'disabled-method' : '' ?>"
              data-code="<?= htmlspecialchars($code) ?>"
              <?= $isDisabled ? 'disabled aria-disabled="true"' : 'onclick="selectMethod(\'' . htmlspecialchars($code, ENT_QUOTES) . '\', this)"' ?>
              aria-checked="false" role="radio">
        <i class="fas <?= htmlspecialchars($m['icon']) ?>"></i>
        <span class="method-meta">
          <strong><?= htmlspecialchars($m['label']) ?></strong>
          <?php if ($isDisabled && !$comingSoon): ?>
            <small class="method-desc" style="color:#b45309;"><?= htmlspecialchars($eligibility['reason']) ?></small>
          <?php elseif (!empty($m['description'])): ?>
            <small class="method-desc"><?= htmlspecialchars($m['description']) ?></small>
          <?php else: ?>
            <small class="method-desc"></small>
          <?php endif; ?>
        </span>
        <?php if ($tagText !== ''): ?>
          <span class="pill-tag <?= $tagClass ?>"><?= htmlspecialchars($tagText) ?></span>
        <?php endif; ?>
      </button>
    <?php endforeach; ?>
    </div>

    <div id="clientErr" class="err-banner" style="display:none;margin-top:.5rem;" role="alert">
      <i class="fas fa-exclamation-triangle"></i>
      <span>Please select a payment method to continue.</span>
    </div>

    <button type="submit" class="btn-proceed" id="proceedBtn" disabled>
      <i class="fas fa-arrow-right"></i> <span>Continue to Pay <?= $total ?></span>
    </button>
  </form>
</div>

<script>
const ORDER_ID = <?= (int)$orderId ?>;
const TOTAL_DISPLAY = <?= json_encode($total) ?>;

function selectMethod(code, el) {
  if (!el || el.classList.contains('disabled-method') || el.disabled) return;
  document.querySelectorAll('.method-btn:not(.disabled-method)').forEach(b => {
    b.classList.remove('selected');
    b.setAttribute('aria-checked', 'false');
  });
  el.classList.add('selected');
  el.setAttribute('aria-checked', 'true');
  document.getElementById('selectedMethod').value = code;
  document.getElementById('clientErr').style.display = 'none';
  const btn = document.getElementById('proceedBtn');
  btn.disabled = false;
  btn.innerHTML = '<i class="fas fa-arrow-right"></i> <span>Pay via ' + el.querySelector('strong').textContent + '</span>';
}

function getBadgeMeta(m) {
  if (m.available) {
    return m.gateway_mode === 'test'
      ? { text: 'Test Mode', cls: 'warning' }
      : { text: 'Available', cls: 'available' };
  }
  const rc = String(m.reason_code || '').toUpperCase();
  if (rc === 'ABOVE_MAX_AMOUNT' || rc === 'BELOW_MIN_AMOUNT') return { text: 'Limit Exceeded', cls: 'warning' };
  if (rc === 'MAINTENANCE' || rc === 'METHOD_MAINTENANCE' || rc === 'CUTOFF_WINDOW' || rc === 'METHOD_CUTOFF') return { text: 'Maintenance', cls: 'warning' };
  if (rc === 'GATEWAY_UNCONFIGURED') return { text: 'Offline', cls: 'unavailable' };
  return { text: 'Unavailable', cls: 'unavailable' };
}

async function refreshLiveMethods() {
  try {
    const res = await fetch('/api/payment/methods.php?order_id=' + encodeURIComponent(ORDER_ID) + '&only_available=0', {
      cache: 'no-store',
      credentials: 'same-origin'
    });
    if (!res.ok) return;
    const data = await res.json();
    if (!data || !data.success || !Array.isArray(data.methods)) return;

    const byCode = {};
    data.methods.forEach(m => { byCode[String(m.code || '').toLowerCase()] = m; });

    const selected = document.getElementById('selectedMethod').value;
    document.querySelectorAll('#methodsGroup .method-btn[data-code]').forEach(btn => {
      const code = btn.getAttribute('data-code');
      const m = byCode[code];
      if (!m) return;

      const badge = getBadgeMeta(m);
      const pill = btn.querySelector('.pill-tag');
      const desc = btn.querySelector('.method-desc');

      if (!pill) {
        const p = document.createElement('span');
        p.className = 'pill-tag ' + badge.cls;
        p.textContent = badge.text;
        btn.appendChild(p);
      } else {
        pill.className = 'pill-tag ' + badge.cls;
        pill.textContent = badge.text;
      }

      if (m.available) {
        btn.classList.remove('disabled-method');
        btn.disabled = false;
        btn.setAttribute('aria-disabled', 'false');
        btn.setAttribute('onclick', `selectMethod('${code}', this)`);
        if (desc) {
          desc.style.color = '#6b7280';
          desc.textContent = m.condition_message || m.description || '';
        }
      } else {
        btn.classList.add('disabled-method');
        btn.classList.remove('selected');
        btn.disabled = true;
        btn.setAttribute('aria-disabled', 'true');
        btn.setAttribute('aria-checked', 'false');
        btn.removeAttribute('onclick');
        if (desc) {
          desc.style.color = '#b45309';
          desc.textContent = m.reason || m.condition_message || 'Currently unavailable';
        }
      }
    });

    if (selected && byCode[selected] && !byCode[selected].available) {
      document.getElementById('selectedMethod').value = '';
      const proceedBtn = document.getElementById('proceedBtn');
      proceedBtn.disabled = true;
      proceedBtn.innerHTML = '<i class="fas fa-arrow-right"></i> <span>Continue to Pay ' + TOTAL_DISPLAY + '</span>';
      document.getElementById('clientErr').style.display = 'flex';
      document.getElementById('clientErr').querySelector('span').textContent = byCode[selected].reason || 'Selected payment method is no longer available.';
    }

    const health = data.health || {};
    const dot = document.getElementById('liveDot');
    const txt = document.getElementById('liveStatusText');
    const maint = document.getElementById('globalMaintBanner');
    const maintTxt = document.getElementById('globalMaintText');
    const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    const avail = Number(health.available_count || 0);
    const total = Number(health.total_count || data.methods.length);

    if (health.maintenance_mode || avail === 0) {
      if (dot) dot.className = 'live-dot off';
      if (txt) txt.textContent = 'Payments paused · ' + nowStr;
      if (maint && maintTxt) {
        maintTxt.textContent = health.maintenance_msg || 'All payment methods are temporarily unavailable.';
        maint.style.display = 'flex';
      }
    } else {
      if (dot) dot.className = avail < total ? 'live-dot warn' : 'live-dot';
      if (txt) txt.textContent = 'Live · ' + avail + ' of ' + total + ' available · ' + nowStr;
      if (maint) maint.style.display = 'none';
    }
  } catch (_) {}
}

document.getElementById('refreshMethodsBtn')?.addEventListener('click', refreshLiveMethods);
window.addEventListener('focus', refreshLiveMethods);
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') refreshLiveMethods();
});
setInterval(() => {
  if (document.visibilityState === 'visible') refreshLiveMethods();
}, 30000);
refreshLiveMethods();

document.getElementById('payForm').addEventListener('submit', function(e) {
  if (!document.getElementById('selectedMethod').value) {
    e.preventDefault();
    document.getElementById('clientErr').style.display = 'flex';
  }
});

// Auto-launch Razorpay Checkout when redirected from payment/create_payment.php (?launch_rzp=1&pid=...&method=...)
(async function maybeLaunchRazorpay() {
  const qs = new URLSearchParams(window.location.search);
  if (qs.get('launch_rzp') !== '1') return;
  const method = (qs.get('method') || 'razorpay').toLowerCase();
  if (!['razorpay', 'card', 'netbanking'].includes(method)) return;

  const btn = document.getElementById('proceedBtn');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Opening Razorpay Checkout...</span>';
  }

  try {
    const res = await fetch('/api/payment/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ order_id: ORDER_ID, payment_method: method })
    });
    const data = await res.json();
    if (!data || !data.success || !data.instructions || data.instructions.action !== 'razorpay_checkout') {
      throw new Error((data && data.error) || 'Unable to initialize Razorpay checkout.');
    }

    const inst = data.instructions;
    const verifyAndRedirect = async (rzpPaymentId, rzpOrderId, rzpSig) => {
      const vRes = await fetch('/api/payment/razorpay_verify.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({
          order_id: ORDER_ID,
          payment_id: inst.payment_id || data.payment_id,
          razorpay_order_id: rzpOrderId,
          razorpay_payment_id: rzpPaymentId,
          razorpay_signature: rzpSig
        })
      });
      const vData = await vRes.json();
      if (vData && vData.success && vData.redirect_url) {
        window.location.href = vData.redirect_url;
        return;
      }
      throw new Error((vData && vData.error) || 'Payment verification failed.');
    };

    if (inst.mock || typeof Razorpay === 'undefined') {
      const pidMock = 'pay_mock_' + Math.random().toString(36).slice(2, 10);
      const sigMock = 'sig_mock_' + Math.random().toString(36).slice(2, 14);
      const overlay = document.createElement('div');
      overlay.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.65);display:flex;align-items:center;justify-content:center;z-index:9999;padding:1rem;';
      overlay.innerHTML = `
        <div style="background:#fff;border-radius:16px;max-width:400px;width:100%;padding:1.5rem;text-align:center;box-shadow:0 20px 45px rgba(0,0,0,.25);">
          <h3 style="margin:0 0 .35rem;">Razorpay Sandbox</h3>
          <p style="color:#6b7280;font-size:.88rem;margin:0 0 1rem;">Order #${ORDER_ID} · ${TOTAL_DISPLAY}</p>
          <button type="button" id="rzpMockOk" style="width:100%;padding:.8rem;background:#1a7f4b;color:#fff;border:none;border-radius:10px;font-weight:700;cursor:pointer;margin-bottom:.6rem;">Simulate Payment Success</button>
          <button type="button" id="rzpMockCancel" style="width:100%;padding:.65rem;background:#f3f4f6;color:#374151;border:none;border-radius:10px;font-weight:600;cursor:pointer;">Cancel</button>
        </div>`;
      document.body.appendChild(overlay);
      document.getElementById('rzpMockOk').onclick = async () => {
        try {
          await verifyAndRedirect(pidMock, inst.razorpay_order_id, sigMock);
        } catch (err) {
          overlay.remove();
          document.getElementById('clientErr').style.display = 'flex';
          document.getElementById('clientErr').querySelector('span').textContent = err.message;
        }
      };
      document.getElementById('rzpMockCancel').onclick = () => {
        overlay.remove();
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = '<i class="fas fa-arrow-right"></i> <span>Continue to Pay ' + TOTAL_DISPLAY + '</span>';
        }
      };
      return;
    }

    const rzp = new Razorpay({
      key: inst.key_id,
      amount: inst.amount_paise,
      currency: inst.currency || 'INR',
      name: inst.name || 'KSR GURU JI',
      description: inst.description || ('Order #' + ORDER_ID),
      order_id: inst.razorpay_order_id,
      handler: async function(response) {
        try {
          await verifyAndRedirect(response.razorpay_payment_id, response.razorpay_order_id, response.razorpay_signature);
        } catch (err) {
          document.getElementById('clientErr').style.display = 'flex';
          document.getElementById('clientErr').querySelector('span').textContent = err.message;
        }
      },
      modal: {
        ondismiss: function() {
          if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-arrow-right"></i> <span>Continue to Pay ' + TOTAL_DISPLAY + '</span>';
          }
        }
      }
    });
    rzp.open();
  } catch (err) {
    document.getElementById('clientErr').style.display = 'flex';
    document.getElementById('clientErr').querySelector('span').textContent = err.message || 'Unable to launch Razorpay.';
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-arrow-right"></i> <span>Continue to Pay ' + TOTAL_DISPLAY + '</span>';
    }
  }
})();
</script>
</body>
</html>
