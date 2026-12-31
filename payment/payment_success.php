<?php
declare(strict_types=1);

require_once __DIR__ . '/../payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\SecurityManager;

if (session_status() === PHP_SESSION_NONE) { session_start(); }

$paymentId = trim($_GET['pid'] ?? '');
$orderIdParam = (int)($_GET['oid'] ?? 0);
if ($paymentId === '' && $orderIdParam > 0) {
    $lk = $pdo->prepare("SELECT payment_id FROM payment_transactions WHERE order_id = ? AND status IN ('success','cod_collected') ORDER BY id DESC LIMIT 1");
    $lk->execute([$orderIdParam]);
    $paymentId = (string)($lk->fetchColumn() ?: '');
}
if ($paymentId === '') { header('Location: /'); exit; }

$stmt = $pdo->prepare(
    "SELECT pt.*, o.order_number, o.created_at AS order_date, o.user_id AS order_user_id
     FROM payment_transactions pt
     JOIN orders o ON o.id = pt.order_id
     WHERE pt.payment_id = ?
     AND pt.status IN ('success','cod_collected')
     LIMIT 1"
);
$stmt->execute([$paymentId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) { header('Location: /payment/payment_status.php?pid=' . urlencode($paymentId)); exit; }
if (!SecurityManager::canAccessOrder($pdo, (int)$payment['order_id'])) {
    if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
    header('Location: /'); exit;
}

$calc     = new AmountCalculator();
$amount   = $calc->formatINR((int)$payment['amount_paise']);
$orderNum = htmlspecialchars($payment['order_number']);
$method   = ucfirst(str_replace('_', ' ', $payment['method']));
$paidAt   = $payment['verified_at'] ? date('d M Y, h:i A', strtotime($payment['verified_at'])) : date('d M Y');

@require_once __DIR__ . '/../payment-methods/upi/config.php';
$upiCfg = function_exists('getUpiConfig') ? getUpiConfig($pdo ?? null) : ['upi_id' => '', 'merchant_name' => 'KSR GURU JI', 'qr_image_path' => '', 'is_configured' => false];
$upiId   = (string)($upiCfg['upi_id'] ?? '');
$upiQr   = (string)($upiCfg['qr_image_path'] ?? '');
$upiName = (string)($upiCfg['merchant_name'] ?? 'KSR GURU JI');

if (!function_exists('h')) {
    function h(?string $s): string {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payment Successful — KSR GURU JI PAY</title>
<link rel="stylesheet" href="/assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.success-card{max-width:500px;margin:3rem auto;padding:2rem;border-radius:14px;text-align:center;box-shadow:0 4px 24px rgba(0,0,0,.1);background:#fff}
.check-circle{width:80px;height:80px;background:#1a7f4b;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1.2rem;font-size:2rem;color:#fff}
.detail-row{display:flex;justify-content:space-between;padding:.4rem 0;border-bottom:1px solid #f0f0f0;font-size:.95rem}
.btn-action{display:inline-block;padding:.6rem 1.4rem;border-radius:8px;text-decoration:none;font-weight:600;margin:.4rem}
</style>
</head>
<body>
<?php if (file_exists(__DIR__ . '/../global-header.php')) include __DIR__ . '/../global-header.php'; ?>

<div class="success-card">
  <div class="check-circle"><i class="fas fa-check"></i></div>
  <h2 style="color:#1a7f4b;margin-bottom:.3rem;">Payment Confirmed!</h2>
  <p style="color:#888;margin-bottom:1.5rem;">Your payment has been verified successfully.</p>

  <div style="text-align:left;margin-bottom:1.5rem;">
    <div class="detail-row"><span>Order Number</span><strong>#<?= $orderNum ?></strong></div>
    <div class="detail-row"><span>Amount Paid</span><strong><?= $amount ?></strong></div>
    <div class="detail-row"><span>Payment Method</span><span><?= htmlspecialchars($method) ?></span></div>
    <div class="detail-row"><span>Confirmed On</span><span><?= $paidAt ?></span></div>
    <div class="detail-row"><span>Reference</span><small style="font-family:monospace"><?= htmlspecialchars($paymentId) ?></small></div>
  </div>

  <!-- UPI ID & QR Code for UPI payments -->
  <?php if (strtolower($payment['method'] ?? '') === 'upi' && $upiId !== ''): ?>
  <div style="margin-top:1.5rem; text-align:left;">
    <div style="font-size:.9rem; font-weight:700; color:#0f172a; margin-bottom:.5rem;"><i class="fas fa-qrcode" style="margin-right:6px;"></i> Pay via UPI</div>
    <div style="display:flex; align-items:center; gap:14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; flex-wrap:wrap;">
      <?php if ($upiQr !== '' && is_file(__DIR__ . '/../' . ltrim($upiQr, '/'))): ?>
        <img src="<?= htmlspecialchars('/' . ltrim($upiQr, '/')) ?>" alt="Scan UPI QR" style="width:120px; height:120px; border-radius:8px; border:1px solid #e2e8f0; object-fit:contain; background:#fff; padding:4px;">
      <?php else: ?>
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=<?= rawurlencode('upi://pay?pa=' . rawurlencode($upiId) . '&pn=' . rawurlencode($upiName) . '&am=' . number_format((float)$payment['amount_paise']/100, 2, '.', '') . '&cu=INR') ?>" alt="Scan UPI QR" style="width:120px; height:120px; border-radius:8px; border:1px solid #e2e8f0; object-fit:contain; background:#fff; padding:4px;">
      <?php endif; ?>
      <div style="flex:1; min-width:170px;">
        <span style="font-size:.8rem; text-transform:uppercase; color:#64748b; font-weight:700; display:block;">UPI ID</span>
        <div style="font-family:monospace; font-weight:800; font-size:1rem; color:#0f172a; margin:3px 0; word-break:break-all;"><?= htmlspecialchars($upiId) ?></div>
        <button type="button" onclick="copyUpiVpa(<?= htmlspecialchars(json_encode($upiId), ENT_QUOTES, 'UTF-8') ?>, this)" style="border:1px solid #cbd5e1; background:#fff; padding:4px 10px; border-radius:6px; font-size:.85rem; font-weight:700; cursor:pointer;">
          <i class="fas fa-copy"></i> Copy UPI ID
        </button>
      </div>
    </div>
    <div style="font-size:.8rem; color:#64748b; margin-top:6px;">Scan or copy the UPI ID above to complete/verify your payment.</div>
  </div>
  <?php endif; ?>

  <!-- COD note for COD orders -->
  <?php if (strtolower($payment['method'] ?? '') === 'cod' || strtolower($payment['method'] ?? '') === 'cash_on_delivery'): ?>
  <div style="margin-top:1.5rem; text-align:left; background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:12px;">
    <div style="font-size:.9rem; font-weight:700; color:#92400e;"><i class="fas fa-hand-holding-usd" style="margin-right:6px;"></i> Cash on Delivery (COD)</div>
    <div style="font-size:.85rem; color:#92400e; margin-top:4px;">Amount of <strong><?= $amount ?></strong> will be collected in cash when your order is delivered.</div>
  </div>
  <?php endif; ?>

  <a href="/payment/receipt.php?pid=<?= urlencode($paymentId) ?>" class="btn-action" style="background:#1a7f4b;color:#fff;">
    <i class="fas fa-receipt"></i> Download Receipt
  </a>
  <a href="/" class="btn-action" style="background:#f0f0f0;color:#333;">
    <i class="fas fa-shopping-bag"></i> Continue Shopping
  </a>
  <a href="https://wa.me/?text=Order%20%23<?= urlencode($orderNum) ?>%20-%20Payment%20confirmed%20for%20<?= urlencode($amount) ?>%20via%20<?= urlencode($method) ?>.%20Ref%3A%20<?= urlencode($paymentId) ?>" class="btn-action" style="background:#25d366;color:#fff;" target="_blank" rel="noopener">
    <i class="fab fa-whatsapp"></i> Share via WhatsApp
  </a>

  </div>
</div>
<script>
function copyUpiVpa(vpa, btn){
  navigator.clipboard.writeText(vpa || '').then(function(){
    var old = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
    setTimeout(function(){ btn.innerHTML = old; }, 1500);
  });
}
</script>
</body>
</html>

