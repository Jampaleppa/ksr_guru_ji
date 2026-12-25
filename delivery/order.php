<?php
// ============================================================
// delivery/order.php — full order detail + status actions + WhatsApp
// ============================================================
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../payment-methods/upi/config.php';
delivery_require_login('order.php?id=' . (int) ($_GET['id'] ?? 0));

$orderId = (int) ($_GET['id'] ?? 0);
$stmt = delivery_db()->prepare('SELECT * FROM orders WHERE id = ?');
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: orders.php');
    exit;
}

$items = delivery_db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$orderId]);
$items = $items->fetchAll();

$timeline = delivery_db()->prepare('SELECT status, notes, created_at FROM order_timeline WHERE order_id = ? ORDER BY created_at ASC');
$timeline->execute([$orderId]);
$timeline = $timeline->fetchAll();

$payment = delivery_db()->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$payment->execute([$orderId]);
$payment = $payment->fetch() ?: null;

$requiresOtp = false;
try {
    $otpChk = delivery_db()->prepare('SELECT verified_at FROM delivery_otps WHERE order_id = ? LIMIT 1');
    $otpChk->execute([$orderId]);
    $otpStRow = $otpChk->fetch();
    if ($otpStRow && empty($otpStRow['verified_at'])) {
        $requiresOtp = true;
    }
} catch (Throwable $ignore) {
}

$isMine = (int) ($order['driver_id'] ?: 0) === delivery_id() || (int) ($order['delivery_boy_id'] ?: 0) === delivery_id();
$isOpen = !$order['driver_id'] && !$order['delivery_boy_id'];
$isDone = in_array($order['status'], ['delivered', 'cancelled'], true);

$upiCfg = function_exists('getUpiConfig') ? getUpiConfig(delivery_db()) : [
    'upi_id' => '',
    'merchant_name' => 'KSR GURU JI',
    'qr_image_path' => '',
];
$upiId = (string) ($upiCfg['upi_id'] ?? '');
$upiMerchant = (string) ($upiCfg['merchant_name'] ?? 'KSR GURU JI');
$qrPath = '';
if ($upiId !== '') {
    $candQr = trim((string)($upiCfg['qr_image_path'] ?? ''));
    if ($candQr !== '' && is_file(__DIR__ . '/../' . ltrim($candQr, '/'))) {
        $qrPath = '/' . ltrim($candQr, '/');
    }
}
$amtDue = number_format((float) ($order['net_amount'] ?? $order['total'] ?? 0), 2, '.', '');
$upiDeepLink = ($upiId !== '')
    ? ('upi://pay?pa=' . rawurlencode($upiId)
        . '&pn=' . rawurlencode($upiMerchant)
        . '&am=' . $amtDue
        . '&tn=' . rawurlencode('Order ' . ($order['order_number'] ?? $orderId))
        . '&cu=INR')
    : '';
$invoiceAbsUrl = function_exists('ksr_invoice_url') ? ksr_invoice_url($order, true) : ('/invoice.php?id=' . $orderId);
$invoiceRelUrl = function_exists('ksr_invoice_url') ? ksr_invoice_url($order, false) : ('/invoice.php?id=' . $orderId);
$payStatus = strtolower((string) ($order['payment_status'] ?? ($payment['status'] ?? 'pending')));
$isPaidOrder = in_array($payStatus, ['paid', 'success', 'cod_collected'], true);

delivery_layout('Order ' . $order['order_number'], 'orders', function () use ($order, $orderId, $items, $timeline, $payment, $requiresOtp, $isMine, $isOpen, $isDone, $upiId, $qrPath, $upiDeepLink, $invoiceAbsUrl, $invoiceRelUrl, $payStatus, $isPaidOrder) {
    $agentLabel = $order['driver_id'] ? (delivery_name() . (delivery_my_phone() ? ' (' . delivery_my_phone() . ')' : '')) : delivery_name();
    $waMsg = "*KSR GURU JI — Order Confirmation & Invoice*\n\n"
        . "Hello " . ($order['name'] ?? 'Customer') . ",\n"
        . "Your order *" . ($order['order_number'] ?? ('#' . $orderId)) . "* is *" . delivery_status_meta($order['status'])['label'] . "*.\n"
        . "Total: *₹" . number_format((float)($order['total'] ?? 0), 2) . "* (" . strtoupper((string)($order['payment_method'] ?? 'COD')) . ")\n"
        . "Delivery Partner: " . $agentLabel . "\n"
        . "Invoice Copy: " . $invoiceAbsUrl;
?>
    <a href="orders.php" class="dp-link" style="font-weight:800"><i class="fa-solid fa-arrow-left"></i> Back to orders</a>

    <section class="dp-card">
        <div class="dp-card-h">
            <h3><i class="fa-solid fa-receipt"></i> <?= e($order['order_number']) ?></h3>
            <?= delivery_status_badge($order['status']) ?>
        </div>
        <div class="dp-sec" style="padding-top:12px">
            <div class="dp-kv"><span>Customer</span><b><?= e($order['name']) ?></b></div>
            <div class="dp-kv"><span>Phone</span>
                <b><a href="tel:<?= e($order['phone']) ?>"><?= e($order['phone']) ?></a></b>
            </div>
            <div class="dp-kv"><span>Address</span>
                <b><?= e(trim(($order['address'] ?? '') . ', ' . ($order['city'] ?? '') . ' ' . ($order['pincode'] ?? ''))) ?></b>
            </div>
            <div class="dp-kv"><span>Placed</span><b><?= e(date('d M Y, h:i A', strtotime($order['placed_at'] ?: $order['created_at']))) ?></b></div>
            <div class="dp-kv"><span>Payment</span>
                <b><?= e(strtoupper($order['payment_method'] ?: '-')) ?>
                    <?= $order['payment_method'] === 'cod' ? '<span class="ds-badge ds-warn">Collect ' . e(delivery_money($order['total'])) . '</span>' : '' ?>
                </b>
            </div>
            <div class="dp-kv"><span>Agent</span><b><?= e($order['driver_id'] ? ($order['agent_name'] ?? 'Assigned') : 'Unassigned') ?></b></div>
        </div>
    </section>

    <section class="dp-card">
        <div class="dp-card-h">
            <h3><i class="fa-solid fa-boxes-stacked"></i> Items</h3>
        </div>
        <div class="dp-list">
            <?php foreach ($items as $it): ?>
                <div class="dp-row">
                    <div class="dp-row-l">
                        <b><?= e($it['product_name']) ?></b>
                        <small>Qty <?= (int) $it['quantity'] ?> × <?= e(delivery_money($it['price'])) ?></small>
                    </div>
                    <div class="dp-row-r"><b><?= e(delivery_money($it['total'] ?? $it['price'] * $it['quantity'])) ?></b></div>
                </div>
            <?php endforeach; ?>
            <div class="dp-row" style="background:var(--p-soft)">
                <div class="dp-row-l"><b>Order total</b></div>
                <div class="dp-row-r"><b><?= e(delivery_money($order['total'])) ?></b></div>
            </div>
        </div>
    </section>

    <section class="dp-card">
        <div class="dp-card-h">
            <h3><i class="fa-solid fa-bolt"></i> Update status</h3>
        </div>
        <div class="dp-actions" id="statusActions">
            <?php if ($isDone): ?>
                <p class="dp-muted" style="padding:0 16px 14px">
                    This order is <?= e(strtolower(delivery_status_meta($order['status'])['label'])) ?>.
                </p>
            <?php elseif ($isOpen): ?>
                <button class="dp-btn dp-btn-primary dp-btn-block" onclick="update('accept')">
                    <i class="fa-solid fa-hand"></i> Accept this order
                </button>
            <?php else: ?>
                <?php
                $steps = [
                    'pending'    => ['accept', 'Accept'],
                    'accepted'   => ['status|picked_up', 'Mark Picked Up'],
                    'picked_up'  => ['status|in_transit', 'Start Delivery'],
                    'in_transit' => ['status|delivered', 'Mark Delivered'],
                ];
                $next = $steps[$order['status']] ?? null;
                if ($next): ?>
                    <?php if ($next[0] === 'status|delivered' && $requiresOtp): ?>
                        <div style="margin-bottom:10px;width:100%;">
                            <input type="text" id="deliveryOtpInput" maxlength="4" pattern="\d{4}" placeholder="Enter 4-digit customer OTP" style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:10px;font-weight:700;letter-spacing:2px;text-align:center;" />
                        </div>
                    <?php endif; ?>
                    <button class="dp-btn dp-btn-primary dp-btn-block" onclick="update('<?= $next[0] ?>')">
                        <i class="fa-solid fa-arrow-right"></i> <?= e($next[1]) ?>
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="dp-actions" style="padding-top:0">
            <a class="dp-btn dp-btn-soft" target="_blank" rel="noopener" href="<?= e($invoiceRelUrl) ?>">
                <i class="fa-solid fa-file-invoice"></i> View / Print Invoice
            </a>
            <button type="button" class="dp-btn dp-btn-soft" onclick="copyText(<?= json_encode($invoiceAbsUrl) ?>, 'Invoice link copied!')">
                <i class="fa-solid fa-copy"></i> Copy Invoice Link
            </button>
            <?php if (!empty($order['phone'])): ?>
                <a class="dp-btn dp-btn-wa" target="_blank" rel="noopener" href="<?= e(delivery_wa_link((string) $order['phone'], $waMsg)) ?>">
                    <i class="fa-brands fa-whatsapp"></i> Send Confirmation + Invoice
                </a>
            <?php endif; ?>
            <?php foreach (DELIVERY_ROSTER as $b): if (strcasecmp($b['name'], delivery_name()) === 0) continue; ?>
                <a class="dp-btn dp-btn-soft" target="_blank" rel="noopener"
                    href="<?= e(delivery_wa_link($b['phone'], 'Order ' . $order['order_number'] . ' (KSR GURU JI) — please take note.')) ?>">
                    <i class="fa-brands fa-whatsapp"></i> Notify <?= e($b['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div id="acceptShareBanner" style="display:none;margin:0 16px 14px;padding:12px 14px;border-radius:12px;background:#ecfdf5;border:1px solid #86efac;color:#065f46;font-size:.9rem;">
            <div style="font-weight:800;margin-bottom:8px;"><i class="fa-solid fa-circle-check"></i> Order accepted! Customer WhatsApp confirmation queued.</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a id="acceptWaBtn" href="#" target="_blank" rel="noopener" class="dp-btn dp-btn-wa dp-btn-sm"><i class="fa-brands fa-whatsapp"></i> Open WhatsApp + Send Invoice</a>
                <a id="acceptInvBtn" href="#" target="_blank" rel="noopener" class="dp-btn dp-btn-soft dp-btn-sm"><i class="fa-solid fa-file-invoice"></i> View Invoice Copy</a>
                <button type="button" class="dp-btn dp-btn-primary dp-btn-sm" onclick="location.reload()">Continue</button>
            </div>
        </div>
    </section>

    <section class="dp-card">
        <div class="dp-card-h">
            <h3><i class="fa-solid fa-indian-rupee-sign"></i> Doorstep Payment Collection</h3>
            <span class="ds-badge <?= $isPaidOrder ? 'ds-ok' : 'ds-warn' ?>"><?= $isPaidOrder ? 'PAID / COLLECTED' : ('DUE ' . e(delivery_money($order['total']))) ?></span>
        </div>
        <div class="dp-sec" style="padding-top:12px">
            <?php if ($isPaidOrder): ?>
                <div style="padding:12px 14px;border-radius:12px;background:#ecfdf5;border:1px solid #86efac;color:#065f46;font-size:.92rem;">
                    <strong><i class="fa-solid fa-shield-check"></i> Payment Verified:</strong>
                    <?= e(strtoupper(str_replace('_', ' ', (string)($order['payment_method'] ?? 'PAID')))) ?>
                    (<?= e(strtoupper(str_replace('_', ' ', $payStatus))) ?>)
                    <?php $txRef = trim((string)($order['transaction_id'] ?? ($payment['transaction_id'] ?? ''))); ?>
                    <?php if ($txRef !== ''): ?>
                        <br><small>Reference / UTR: <code><?= e($txRef) ?></code></small>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="dp-chips" id="payModeTabs" style="margin-bottom:12px;">
                    <button type="button" class="dp-chip-btn on" data-mode="cash"><i class="fa-solid fa-money-bill-wave"></i> Cash on Delivery</button>
                    <button type="button" class="dp-chip-btn" data-mode="qr"><i class="fa-solid fa-qrcode"></i> Scan QR Code</button>
                    <button type="button" class="dp-chip-btn" data-mode="upi"><i class="fa-solid fa-mobile-screen"></i> UPI ID / App</button>
                </div>

                <div id="payPaneCash" style="padding:12px;border-radius:12px;background:var(--p-soft);border:1px solid #e2e8f0;">
                    <p style="margin:0 0 10px;font-size:.9rem;">Collect exact cash <strong><?= e(delivery_money($order['total'])) ?></strong> from <strong><?= e($order['name']) ?></strong>.</p>
                    <?php if ($requiresOtp): ?>
                        <input type="text" id="codPayOtp" maxlength="4" class="dp-input" placeholder="Customer 4-digit Delivery OTP" style="margin-bottom:10px;text-align:center;font-weight:700;letter-spacing:2px;">
                    <?php endif; ?>
                    <button type="button" class="dp-btn dp-btn-primary dp-btn-block" onclick="collectPayment('cash')">
                        <i class="fa-solid fa-hand-holding-dollar"></i> Mark Cash Collected (<?= e(delivery_money($order['total'])) ?>)
                    </button>
                </div>

                <div id="payPaneQr" style="display:none;padding:12px;border-radius:12px;background:var(--p-soft);border:1px solid #e2e8f0;text-align:center;">
                    <?php if ($upiId !== ''): ?>
                        <?php if ($qrPath !== ''): ?>
                            <img src="<?= e($qrPath) ?>" alt="KSR GURU JI UPI QR" style="width:190px;max-width:100%;border-radius:12px;border:1px solid #cbd5e1;background:#fff;padding:6px;margin-bottom:8px;">
                        <?php elseif ($upiDeepLink !== ''): ?>
                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=190x190&data=<?= rawurlencode($upiDeepLink) ?>" alt="KSR GURU JI UPI QR" style="width:190px;max-width:100%;border-radius:12px;border:1px solid #cbd5e1;background:#fff;padding:6px;margin-bottom:8px;">
                        <?php endif; ?>
                        <div style="font-size:.88rem;margin-bottom:8px;">
                            Merchant UPI ID: <strong style="font-family:monospace"><?= e($upiId) ?></strong>
                            <button type="button" class="dp-btn dp-btn-soft dp-btn-sm" onclick="copyText(<?= json_encode($upiId) ?>, 'UPI ID copied!')" style="margin-left:6px;"><i class="fa-solid fa-copy"></i> Copy</button>
                        </div>
                        <input type="text" id="qrUtrInput" class="dp-input" placeholder="Enter Customer 12-digit UTR / Ref No." style="margin-bottom:10px;">
                        <button type="button" class="dp-btn dp-btn-primary dp-btn-block" onclick="collectPayment('qr')">
                            <i class="fa-solid fa-check-double"></i> Confirm QR Payment (<?= e(delivery_money($order['total'])) ?>)
                        </button>
                    <?php else: ?>
                        <div style="font-size:.88rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px;">
                            Merchant UPI / QR is not configured in Admin Payment Settings yet. Please collect Cash on Delivery instead.
                        </div>
                    <?php endif; ?>
                </div>

                <div id="payPaneUpi" style="display:none;padding:12px;border-radius:12px;background:var(--p-soft);border:1px solid #e2e8f0;">
                    <?php if ($upiId !== ''): ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
                            <div>
                                <small style="color:#64748b;display:block;">Shop UPI ID</small>
                                <strong style="font-family:monospace;font-size:.98rem;"><?= e($upiId) ?></strong>
                            </div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <button type="button" class="dp-btn dp-btn-soft dp-btn-sm" onclick="copyText(<?= json_encode($upiId) ?>, 'UPI ID copied!')"><i class="fa-solid fa-copy"></i> Copy UPI ID</button>
                                <a href="<?= e($upiDeepLink) ?>" class="dp-btn dp-btn-primary dp-btn-sm"><i class="fa-solid fa-up-right-from-square"></i> Open UPI App</a>
                            </div>
                        </div>
                        <input type="text" id="upiUtrInput" class="dp-input" placeholder="Enter UPI Transaction ID / UTR" style="margin-bottom:10px;">
                        <button type="button" class="dp-btn dp-btn-primary dp-btn-block" onclick="collectPayment('upi')">
                            <i class="fa-solid fa-circle-check"></i> Confirm UPI Payment Received
                        </button>
                    <?php else: ?>
                        <div style="font-size:.88rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px;">
                            Merchant UPI is not configured in Admin Payment Settings yet. Please collect Cash on Delivery instead.
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dp-card">
        <div class="dp-card-h">
            <h3><i class="fa-solid fa-timeline"></i> Timeline</h3>
        </div>
        <div class="dp-tl">
            <?php if (!$timeline): ?>
                <div class="dp-empty">No timeline events yet</div>
            <?php endif; ?>
            <?php foreach ($timeline as $t): $m = delivery_status_meta($t['status']); ?>
                <div class="dp-tl-i on">
                    <div class="dp-tl-dot"><i class="fa-solid <?= e($m['icon']) ?>"></i></div>
                    <div class="dp-tl-b">
                        <b><?= e($m['label']) ?></b>
                        <small><?= e($t['notes'] ?: '—') ?> · <?= e(delivery_time_ago($t['created_at'])) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php
});
?>
<script src="delivery-common.js?v=1"></script>
<script>
    const ORDER_ID = <?= (int) $orderId ?>;
    const REQUIRES_OTP = <?= $requiresOtp ? 'true' : 'false' ?>;
    async function copyText(txt, toastMsg) {
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(txt);
            } else {
                const ta = document.createElement('textarea');
                ta.value = txt;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
            dpToast(toastMsg || 'Copied!');
        } catch (e) {
            dpToast('Copy failed', 'bad');
        }
    }

    document.querySelectorAll('#payModeTabs [data-mode]').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#payModeTabs [data-mode]').forEach(b => b.classList.toggle('on', b === btn));
            const m = btn.dataset.mode;
            document.getElementById('payPaneCash').style.display = (m === 'cash') ? 'block' : 'none';
            document.getElementById('payPaneQr').style.display = (m === 'qr') ? 'block' : 'none';
            document.getElementById('payPaneUpi').style.display = (m === 'upi') ? 'block' : 'none';
        });
    });

    async function collectPayment(mode) {
        let utr = '';
        let otp = '';
        if (mode === 'qr') {
            utr = (document.getElementById('qrUtrInput')?.value || '').trim();
        } else if (mode === 'upi') {
            utr = (document.getElementById('upiUtrInput')?.value || '').trim();
        } else {
            otp = (document.getElementById('codPayOtp')?.value || '').trim();
        }
        if ((mode === 'qr' || mode === 'upi') && utr.replace(/[^a-zA-Z0-9]/g, '').length < 8) {
            dpToast('Enter valid UPI/QR transaction reference (min 8 chars)', 'bad');
            return;
        }
        const j = await dpApi.post('collect_payment', {
            id: ORDER_ID,
            mode,
            utr,
            otp
        });
        if (j && j.success) {
            dpToast(j.message || 'Payment recorded!');
            setTimeout(() => location.reload(), 900);
        } else {
            dpToast((j && j.error) || 'Could not record payment', 'bad');
        }
    }

    async function update(action) {
        let status = '';
        if (action.startsWith('status|')) status = action.split('|')[1];
        const otpEl = document.getElementById('deliveryOtpInput');
        const otpVal = otpEl ? otpEl.value.trim() : '';
        if (status === 'delivered' && REQUIRES_OTP && !/^\d{4}$/.test(otpVal)) {
            alert('Please enter the 4-digit delivery OTP from the customer.');
            if (otpEl) otpEl.focus();
            return;
        }
        if (status === 'delivered' && !confirm('Confirm the order has been handed over to the customer?')) return;
        const j = await dpApi.post(action, {
            id: ORDER_ID,
            status,
            otp: otpVal
        });
        if (j && j.success) {
            dpToast(j.message || 'Updated');
            if (action === 'accept' && j.whatsapp_customer_link) {
                const ban = document.getElementById('acceptShareBanner');
                const waBtn = document.getElementById('acceptWaBtn');
                const invBtn = document.getElementById('acceptInvBtn');
                if (ban && waBtn && invBtn) {
                    waBtn.href = j.whatsapp_customer_link;
                    invBtn.href = j.invoice_url || '#';
                    ban.style.display = 'block';
                    return;
                }
            }
            setTimeout(() => location.reload(), 700);
        } else dpToast((j && j.error) || 'Failed', 'bad');
    }
    dpPoll(async () => {
        const j = await dpApi.get('order', {
            id: ORDER_ID
        });
        if (j && j.success && j.order.status !== <?= json_encode($order['status']) ?>) location.reload();
    }, 20000);
</script>