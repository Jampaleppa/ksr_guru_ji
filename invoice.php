<?php
declare(strict_types=1);
// ============================================================
// invoice.php — Customer & Delivery Partner Shareable Invoice
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/invoice_helper.php';
require_once __DIR__ . '/payment-methods/upi/config.php';

$pdo = getDBConnection();

$orderRef = trim((string) ($_GET['order'] ?? $_GET['ref'] ?? ''));
$orderIdParam = (int) ($_GET['id'] ?? 0);
$token = trim((string) ($_GET['token'] ?? ''));

$order = null;
if ($orderRef !== '') {
    $stmt = $pdo->prepare(
        "SELECT o.*, d.name AS agent_name, d.phone AS agent_phone
         FROM orders o
         LEFT JOIN users d ON d.id = COALESCE(o.driver_id, o.delivery_boy_id)
         WHERE o.order_number = ?
         LIMIT 1"
    );
    $stmt->execute([$orderRef]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
} elseif ($orderIdParam > 0) {
    $stmt = $pdo->prepare(
        "SELECT o.*, d.name AS agent_name, d.phone AS agent_phone
         FROM orders o
         LEFT JOIN users d ON d.id = COALESCE(o.driver_id, o.delivery_boy_id)
         WHERE o.id = ?
         LIMIT 1"
    );
    $stmt->execute([$orderIdParam]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!$order) {
    http_response_code(404);
    exit('<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;"><h2>Invoice Not Found</h2><p>Please check your order number and try again.</p></body></html>');
}

$oid = (int) $order['id'];
$validToken = ($token !== '' && hash_equals(ksr_invoice_token($order), $token));
$delivId = (int) ($_SESSION['delivery_boy_id'] ?? $_SESSION['delivery_id'] ?? 0);
$isAssignedDelivery = $delivId > 0
    && ((int) ($order['driver_id'] ?? 0) === $delivId || (int) ($order['delivery_boy_id'] ?? 0) === $delivId);
$sessionRole = strtolower((string) ($_SESSION['admin_role'] ?? $_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
$isAdmin = !empty($_SESSION['admin_logged_in']) || !empty($_SESSION['admin_auth_id']) || in_array($sessionRole, ['admin', 'super_admin'], true);
$isOwner = !empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] === (int) ($order['user_id'] ?? 0);
$isGuestSession = in_array($oid, array_map('intval', (array) ($_SESSION['ksr_guest_orders'] ?? [])), true);

if (!$validToken && !$isAssignedDelivery && !$isAdmin && !$isOwner && !$isGuestSession) {
    http_response_code(403);
    exit('<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;"><h2>Access Denied</h2><p>Please open this invoice using the link sent by KSR GURU JI or sign in to view your order.</p></body></html>');
}

$itemsStmt = $pdo->prepare(
    "SELECT oi.*, COALESCE(NULLIF(oi.product_name, ''), p.name, 'Item') AS display_name
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC"
);
$itemsStmt->execute([$oid]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

$payTx = null;
try {
    $ptStmt = $pdo->prepare("SELECT * FROM payment_transactions WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $ptStmt->execute([$oid]);
    $payTx = $ptStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $ignore) {
}

$payRow = null;
try {
    $pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $pStmt->execute([$oid]);
    $payRow = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $ignore) {
}

$upiCfg = function_exists('getUpiConfig') ? getUpiConfig($pdo) : ['upi_id' => ''];
$payStatus = strtolower((string) ($payTx['status'] ?? $order['payment_status'] ?? $payRow['status'] ?? 'pending'));
$isPaid = in_array($payStatus, ['paid', 'success', 'cod_collected'], true);
$payMethod = strtoupper(str_replace('_', ' ', (string) ($order['payment_method'] ?? $payTx['method'] ?? 'COD')));
$utr = trim((string) ($payTx['customer_utr'] ?? $payTx['bank_confirmed_ref'] ?? $order['transaction_id'] ?? $payRow['transaction_id'] ?? ''));

$subtotal = (float) ($order['subtotal'] ?? 0);
if ($subtotal <= 0 && !empty($items)) {
    foreach ($items as $it) {
        $subtotal += (float) ($it['total'] ?? ((float) ($it['price'] ?? 0) * (int) ($it['quantity'] ?? 1)));
    }
}
$deliveryFee = (float) ($order['delivery_charge'] ?? $order['shipping_amount'] ?? 0);
$discountAmt = (float) ($order['discount_amount'] ?? 0);
$grandTotal = (float) ($order['net_amount'] ?? $order['total'] ?? ($subtotal + $deliveryFee - $discountAmt));
$invoiceNo = 'INV-' . ($order['order_number'] ?: $oid);
$invoiceAbsUrl = ksr_invoice_url($order, true);
$waShareMsg = "*KSR GURU JI — Invoice Copy*\n"
    . "Order: *{$order['order_number']}*\n"
    . "Invoice No: *{$invoiceNo}*\n"
    . "Amount: *₹" . number_format($grandTotal, 2) . "*\n"
    . "Payment: *{$payMethod}* (" . ($isPaid ? 'PAID' : strtoupper(str_replace('_', ' ', $payStatus))) . ")\n"
    . "View / Download Invoice: {$invoiceAbsUrl}";
$custPhoneDigits = preg_replace('/\D+/', '', (string) ($order['phone'] ?? ''));
if (strlen($custPhoneDigits) === 10) {
    $custPhoneDigits = '91' . $custPhoneDigits;
}
$waShareUrl = 'https://wa.me/' . $custPhoneDigits . '?text=' . rawurlencode($waShareMsg);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($invoiceNo) ?> — KSR GURU JI</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
  *{box-sizing:border-box}
  body{font-family:'Segoe UI',system-ui,sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:20px}
  .toolbar{max-width:780px;margin:0 auto 14px;display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center}
  .btn{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;border-radius:10px;font-weight:700;font-size:.9rem;text-decoration:none;border:none;cursor:pointer}
  .btn-primary{background:#0f7b3a;color:#fff}
  .btn-wa{background:#16a34a;color:#fff}
  .btn-ghost{background:#fff;color:#0f172a;border:1px solid #cbd5e1}
  .sheet{max-width:780px;margin:0 auto;background:#fff;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08);border:1px solid #e2e8f0}
  .head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;border-bottom:2px solid #e2e8f0;padding-bottom:18px;margin-bottom:20px}
  .brand h1{margin:0;color:#0f7b3a;font-size:1.5rem}
  .brand p{margin:4px 0 0;color:#475569;font-size:.86rem}
  .inv-meta{text-align:right}
  .inv-meta .num{font-size:1.1rem;font-weight:800;font-family:monospace}
  .stamp{display:inline-block;margin-top:8px;padding:4px 12px;border-radius:999px;font-size:.78rem;font-weight:800;letter-spacing:.5px}
  .stamp-paid{background:#dcfce7;color:#166534;border:1px solid #86efac}
  .stamp-pending{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:22px}
  .box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px}
  .box h4{margin:0 0 8px;font-size:.78rem;text-transform:uppercase;color:#64748b;letter-spacing:.6px}
  .box p{margin:3px 0;font-size:.9rem}
  table{width:100%;border-collapse:collapse;margin-bottom:18px}
  th,td{padding:10px 12px;border-bottom:1px solid #e2e8f0;font-size:.9rem;text-align:left}
  th{background:#f8fafc;color:#475569;font-size:.78rem;text-transform:uppercase}
  td.num,th.num{text-align:right}
  .totals{max-width:300px;margin-left:auto}
  .tot-row{display:flex;justify-content:space-between;padding:6px 0;font-size:.92rem}
  .tot-row.grand{border-top:2px solid #0f172a;margin-top:6px;padding-top:10px;font-size:1.15rem;font-weight:800;color:#0f7b3a}
  .foot{margin-top:22px;padding-top:14px;border-top:1px dashed #cbd5e1;font-size:.82rem;color:#64748b;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}
  @media (max-width:600px){.grid{grid-template-columns:1fr}.inv-meta{text-align:left}}
  @media print{.toolbar{display:none}body{background:#fff;padding:0}.sheet{box-shadow:none;border:none}}
</style>
</head>
<body>
  <div class="toolbar">
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <?php if ($isAssignedDelivery): ?>
        <a href="/delivery/order.php?id=<?= $oid ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Back to Delivery Order</a>
      <?php else: ?>
        <a href="/track-order.php?ref=<?= urlencode((string)$order['order_number']) ?>" class="btn btn-ghost"><i class="fa-solid fa-location-dot"></i> Track Order</a>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <button onclick="window.print()" class="btn btn-primary"><i class="fa-solid fa-print"></i> Print / Save PDF</button>
      <?php if ($custPhoneDigits !== ''): ?>
        <a href="<?= htmlspecialchars($waShareUrl) ?>" target="_blank" rel="noopener" class="btn btn-wa"><i class="fa-brands fa-whatsapp"></i> Share via WhatsApp</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="sheet">
    <div class="head">
      <div class="brand">
        <h1><?= defined('SHOP_NAME') ? htmlspecialchars(SHOP_NAME) : 'KSR GURU JI' ?></h1>
        <p>Kustgi Road, Laxmi Nagar, Gajendragad - 582114</p>
        <?php $invoiceUpi = trim((string)($upiCfg['upi_id'] ?? '')); ?>
        <p>Support: +91 <?= defined('SHOP_PHONE') ? htmlspecialchars(SHOP_PHONE) : '8088584421' ?><?= $invoiceUpi !== '' ? (' | UPI: ' . htmlspecialchars($invoiceUpi)) : '' ?></p>
      </div>
      <div class="inv-meta">
        <div class="num"><?= htmlspecialchars($invoiceNo) ?></div>
        <div style="font-size:.85rem;color:#475569;margin-top:4px;">Order #<?= htmlspecialchars((string)$order['order_number']) ?></div>
        <div style="font-size:.82rem;color:#64748b;margin-top:2px;">Date: <?= htmlspecialchars(date('d M Y, h:i A', strtotime((string)($order['placed_at'] ?? $order['created_at'] ?? 'now')))) ?></div>
        <span class="stamp <?= $isPaid ? 'stamp-paid' : 'stamp-pending' ?>">
          <?= $isPaid ? 'PAID' : htmlspecialchars(strtoupper(str_replace('_', ' ', $payStatus))) ?>
        </span>
      </div>
    </div>

    <div class="grid">
      <div class="box">
        <h4>Billed &amp; Delivered To</h4>
        <p><strong><?= htmlspecialchars((string)($order['name'] ?? 'Customer')) ?></strong></p>
        <p>Phone: <?= htmlspecialchars((string)($order['phone'] ?? '—')) ?></p>
        <p><?= htmlspecialchars(trim((string)($order['address'] ?? '') . ', ' . (string)($order['city'] ?? '') . ' ' . (string)($order['pincode'] ?? ''))) ?></p>
      </div>
      <div class="box">
        <h4>Payment &amp; Delivery Info</h4>
        <p>Method: <strong><?= htmlspecialchars($payMethod) ?></strong></p>
        <?php if ($utr !== ''): ?>
          <p>UTR / Ref: <strong style="font-family:monospace"><?= htmlspecialchars($utr) ?></strong></p>
        <?php endif; ?>
        <p>Delivery Partner: <strong><?= htmlspecialchars((string)($order['agent_name'] ?: 'Assigning soon')) ?></strong><?= !empty($order['agent_phone']) ? ' (' . htmlspecialchars((string)$order['agent_phone']) . ')' : '' ?></p>
        <p>Order Status: <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)($order['status'] ?? 'pending')))) ?></strong></p>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Item Description</th>
          <th class="num">Qty</th>
          <th class="num">Unit Price</th>
          <th class="num">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr><td colspan="5" style="text-align:center;color:#64748b;">Order items summary</td></tr>
        <?php else: foreach ($items as $idx => $it):
            $q = max(1, (int)($it['quantity'] ?? 1));
            $unitP = (float)($it['price'] ?? 0);
            $lineTot = (float)($it['total'] ?? ($unitP * $q));
        ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><?= htmlspecialchars((string)$it['display_name']) ?></td>
            <td class="num"><?= $q ?></td>
            <td class="num">&#8377;<?= number_format($unitP, 2) ?></td>
            <td class="num"><strong>&#8377;<?= number_format($lineTot, 2) ?></strong></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div class="totals">
      <div class="tot-row"><span>Subtotal</span><span>&#8377;<?= number_format($subtotal, 2) ?></span></div>
      <div class="tot-row"><span>Delivery Charge</span><span><?= $deliveryFee > 0 ? '&#8377;' . number_format($deliveryFee, 2) : 'FREE' ?></span></div>
      <?php if ($discountAmt > 0): ?>
        <div class="tot-row" style="color:#0f7b3a"><span>Discount</span><span>-&#8377;<?= number_format($discountAmt, 2) ?></span></div>
      <?php endif; ?>
      <div class="tot-row grand"><span>Grand Total</span><span>&#8377;<?= number_format($grandTotal, 2) ?></span></div>
    </div>

    <div class="foot">
      <span>Thank you for shopping with KSR GURU JI!</span>
      <span>Computer-generated invoice — verified by KSR GURU JI Delivery &amp; PAY System</span>
    </div>
  </div>
</body>
</html>
