<?php
/**
 * Order Tracking Page
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/Models/Order.php';
require_once __DIR__ . '/includes/Models/Delivery.php';

$orderId = $_GET['id'] ?? null;
$orderNumber = $_GET['order_number'] ?? null;

if (!$orderId && !$orderNumber) {
    header('Location: index.php');
    exit;
}

$orderModel = new \UnifiedSystem\Models\Order();
$order = null;

if ($orderId) {
    $order = $orderModel->getById((int)$orderId);
} elseif ($orderNumber) {
    $order = $orderModel->getByOrderNumber($orderNumber);
}

if (!$order) {
    http_response_code(404);
    $error = 'Order not found';
}

$deliveryModel = new \UnifiedSystem\Models\Delivery();
$delivery = null;
if ($order) {
    $delivery = $deliveryModel->getByOrder($order['id']);
}

$statusTimeline = [
    'pending' => ['label' => 'Order Placed', 'icon' => 'bi-cart-check'],
    'confirmed' => ['label' => 'Order Confirmed', 'icon' => 'bi-check-circle'],
    'processing' => ['label' => 'Processing', 'icon' => 'bi-gear'],
    'packed' => ['label' => 'Packed', 'icon' => 'bi-box-seam'],
    'shipped' => ['label' => 'Shipped', 'icon' => 'bi-truck'],
    'out_for_delivery' => ['label' => 'Out for Delivery', 'icon' => 'bi-truck-front'],
    'delivered' => ['label' => 'Delivered', 'icon' => 'bi-check2-circle'],
    'cancelled' => ['label' => 'Cancelled', 'icon' => 'bi-x-circle'],
    'returned' => ['label' => 'Returned', 'icon' => 'bi-arrow-return-left']
];

$currentStatusIndex = array_search($order['status'] ?? 'pending', array_keys($statusTimeline));
if ($currentStatusIndex === false) $currentStatusIndex = 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Order <?= e($order['order_number'] ?? '') ?> - KSR GURU JI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/unified.css" rel="stylesheet">
    <style>
        .timeline {
            position: relative;
            padding-left: 2rem;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 0.75rem;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--border);
        }
        .timeline-item {
            position: relative;
            padding-bottom: 2rem;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 0.25rem;
            width: 1.5rem;
            height: 1.5rem;
            border-radius: 50%;
            background: var(--border);
            border: 3px solid white;
            box-shadow: 0 0 0 2px var(--border);
            z-index: 1;
        }
        .timeline-item.completed::before {
            background: var(--success);
            box-shadow: 0 0 0 2px var(--success);
        }
        .timeline-item.current::before {
            background: var(--primary);
            box-shadow: 0 0 0 2px var(--primary);
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        .timeline-item .timeline-icon {
            position: absolute;
            left: -2rem;
            top: 0.25rem;
            width: 1.5rem;
            height: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.75rem;
            z-index: 2;
        }
        .timeline-item.completed .timeline-icon {
            background: var(--success);
        }
        .timeline-item.current .timeline-icon {
            background: var(--primary);
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="index.php">
                <img src="../assets/logo-ksr-guru-ji.jpeg" alt="KSR GURU JI" height="40" class="me-2 rounded">
                <span class="fw-bold text-primary">KSR GURU JI</span>
            </a>
        </div>
    </nav>

    <div class="container py-5">
        <?php if (isset($error)): ?>
            <div class="text-center py-5">
                <i class="bi bi-exclamation-triangle display-1 text-danger"></i>
                <h3 class="mt-3">Order Not Found</h3>
                <p class="text-muted"><?= e($error) ?></p>
                <a href="index.php" class="btn btn-primary mt-3"><i class="bi bi-house"></i> Home</a>
            </div>
        <?php else: ?>
            <div class="row">
                <!-- Order Info Card -->
                <div class="col-lg-4">
                    <div class="card mb-4">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Order <?= e($order['order_number']) ?></h5>
                            <span class="badge bg-<?= 
                                $order['status'] === 'delivered' ? 'success' : 
                                ($order['status'] === 'cancelled' ? 'danger' : 
                                ($order['status'] === 'out_for_delivery' ? 'info' : 'warning')) ?>">
                                <?= ucfirst(str_replace('_', ' ', $order['status'])) ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <small class="text-muted">Placed on</small>
                                <div><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></div>
                            </div>
                            <?php if ($order['confirmed_at']): ?>
                            <div class="mb-3">
                                <small class="text-muted">Confirmed on</small>
                                <div><?= date('d M Y, h:i A', strtotime($order['confirmed_at'])) ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if ($order['delivered_at']): ?>
                            <div class="mb-3">
                                <small class="text-muted">Delivered on</small>
                                <div><?= date('d M Y, h:i A', strtotime($order['delivered_at'])) ?></div>
                            </div>
                            <?php endif; ?>
                            <hr>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Payment</span>
                                <span class="badge bg-<?= 
                                    $order['payment_status'] === 'paid' ? 'success' : 
                                    ($order['payment_status'] === 'pending' ? 'warning' : 'secondary') ?>">
                                    <?= ucfirst($order['payment_status']) ?>
                                </span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Method</span>
                                <span><?= ucfirst($order['payment_method']) ?></span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between fw-bold fs-5">
                                <span>Total</span>
                                <span><?= money($order['total_amount']) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Delivery Agent Info -->
                    <?php if ($delivery && $delivery['delivery_boy_id']): ?>
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0"><i class="bi bi-person-badge"></i> Delivery Agent</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-3">
                                <div class="bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                                    <i class="bi bi-person text-primary" style="font-size: 1.25rem;"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0"><?= e($delivery['delivery_boy_name']) ?></h6>
                                    <small class="text-muted"><?= e($delivery['delivery_boy_phone']) ?></small>
                                </div>
                            </div>
                            <?php if ($delivery['delivery_boy_lat'] && $delivery['delivery_boy_lng']): ?>
                            <button class="btn btn-outline-primary w-100" onclick="trackAgent()">
                                <i class="bi bi-geo-alt"></i> Track Live Location
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Actions -->
                    <div class="d-grid gap-2">
                        <a href="index.php" class="btn btn-outline-primary">
                            <i class="bi bi-house"></i> Continue Shopping
                        </a>
                        <?php if ($order['status'] === 'delivered'): ?>
                        <button class="btn btn-success" onclick="reorder()">
                            <i class="bi bi-arrow-repeat"></i> Order Again
                        </button>
                        <?php endif; ?>
                        <?php if (in_array($order['status'], ['pending', 'confirmed'])): ?>
                        <button class="btn btn-outline-danger" onclick="cancelOrder()">
                            <i class="bi bi-x-circle"></i> Cancel Order
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Timeline & Details -->
                <div class="col-lg-8">
                    <!-- Status Timeline -->
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0"><i class="bi bi-clock-history"></i> Order Timeline</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="timeline p-3">
                                <?php foreach ($statusTimeline as $statusKey => $statusInfo): ?>
                                <?php 
                                    $isCompleted = array_search($statusKey, array_keys($statusTimeline)) <= $currentStatusIndex;
                                    $isCurrent = array_search($statusKey, array_keys($statusTimeline)) === $currentStatusIndex;
                                ?>
                                <div class="timeline-item <?= $isCompleted ? 'completed' : '' ?> <?= $isCurrent ? 'current' : '' ?>">
                                    <div class="timeline-icon">
                                        <i class="<?= $statusInfo['icon'] ?>"></i>
                                    </div>
                                    <div class="ms-3">
                                        <h6 class="mb-1"><?= $statusInfo['label'] ?></h6>
                                        <?php 
                                        $timeField = $statusKey . '_at';
                                        if (isset($order[$timeField]) && $order[$timeField]): 
                                        ?>
                                        <small class="text-muted"><?= date('d M Y, h:i A', strtotime($order[$timeField])) ?></small>
                                        <?php elseif ($isCurrent && $statusKey !== 'pending'): ?>
                                        <small class="text-muted text-primary">In progress...</small>
                                        <?php elseif (!$isCompleted): ?>
                                        <small class="text-muted">Pending</small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Delivery Address -->
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0"><i class="bi bi-geo-alt"></i> Delivery Address</h5>
                        </div>
                        <div class="card-body">
                            <p class="mb-1"><strong><?= e($order['delivery_name']) ?></strong></p>
                            <p class="mb-1"><?= e($order['delivery_phone']) ?></p>
                            <p class="mb-1"><?= e($order['delivery_address_line1']) ?></p>
                            <?php if ($order['delivery_address_line2']): ?>
                                <p class="mb-1"><?= e($order['delivery_address_line2']) ?></p>
                            <?php endif; ?>
                            <p class="mb-1"><?= e($order['delivery_city']) ?>, <?= e($order['delivery_state']) ?> - <?= e($order['delivery_pincode']) ?></p>
                            <?php if ($order['delivery_landmark']): ?>
                                <p class="mb-0 text-muted"><small>Landmark: <?= e($order['delivery_landmark']) ?></small></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Items -->
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0"><i class="bi bi-box-seam"></i> Items (<?= count($order['items']) ?>)</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">Price</th>
                                            <th class="text-end">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order['items'] as $item): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <img src="<?= e($item['image_url'] ?? 'https://via.placeholder.com/50x50') ?>" 
                                                         alt="<?= e($item['product_name']) ?>" width="50" height="50" class="rounded me-3 object-fit-cover">
                                                    <div>
                                                        <div class="fw-medium"><?= e($item['product_name']) ?></div>
                                                        <?php if ($item['product_sku']): ?>
                                                        <small class="text-muted">SKU: <?= e($item['product_sku']) ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-center"><?= (int)$item['quantity'] ?></td>
                                            <td class="text-end"><?= money($item['unit_price']) ?></td>
                                            <td class="text-end fw-medium"><?= money($item['total_price']) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Details -->
                    <div class="card">
                        <div class="card-header bg-light">
                            <h5 class="mb-0"><i class="bi bi-credit-card"></i> Payment Details</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <small class="text-muted">Payment Method</small>
                                    <div class="fw-medium"><?= ucfirst($order['payment_method']) ?></div>
                                </div>
                                <div class="col-md-6">
                                    <small class="text-muted">Payment Status</small>
                                    <div>
                                        <span class="badge bg-<?= 
                                            $order['payment_status'] === 'paid' ? 'success' : 
                                            ($order['payment_status'] === 'pending' ? 'warning' : 'secondary') ?>">
                                            <?= ucfirst($order['payment_status']) ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if ($order['payment_transaction_id']): ?>
                                <div class="col-md-6">
                                    <small class="text-muted">Transaction ID</small>
                                    <div class="fw-medium font-monospace small"><?= e($order['payment_transaction_id']) ?></div>
                                </div>
                                <?php endif; ?>
                                <?php if ($order['payment_paid_at']): ?>
                                <div class="col-md-6">
                                    <small class="text-muted">Paid On</small>
                                    <div><?= date('d M Y, h:i A', strtotime($order['payment_paid_at'])) ?></div>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (in_array($order['payment_method'], ['upi', 'qr']) && $order['payment_status'] === 'pending'): ?>
                            <hr>
                            <div class="alert alert-info">
                                <h6><i class="bi bi-info-circle"></i> Complete Your Payment</h6>
                                <p class="mb-2">Your order is pending payment. Please complete payment using:</p>
                                <div class="mb-2">
                                    <strong>UPI ID:</strong> <code id="trackingUpiId"><?= UPI_ID ?></code>
                                    <button class="btn btn-sm btn-outline-secondary ms-2" onclick="copyToClipboard('trackingUpiId')">
                                        <i class="bi bi-clipboard"></i>
                                    </button>
                                </div>
                                <div>
                                    <strong>Amount:</strong> <?= money($order['total_amount']) ?>
                                </div>
                                <button class="btn btn-primary btn-sm mt-2" onclick="markPaymentDone()">
                                    <i class="bi bi-check"></i> I've Paid - Notify Admin
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function copyToClipboard(elementId) {
            const text = document.getElementById(elementId).textContent;
            navigator.clipboard.writeText(text).then(() => {
                showToast('Copied!', 'UPI ID copied to clipboard');
            });
        }

        function showToast(title, message, type = 'info') {
            const toastContainer = document.getElementById('toastContainer') || createToastContainer();
            const toastEl = document.getElementById('toastEl') || createToastElement(toastContainer);
            const toast = bootstrap.Toast.getOrCreateInstance(toastEl);
            
            document.getElementById('toastTitle').textContent = title;
            document.getElementById('toastBody').textContent = message;
            toastEl.className = 'toast';
            toastEl.classList.add(`bg-${type}`, 'text-white');
            toast.show();
        }

        function createToastContainer() {
            const container = document.createElement('div');
            container.id = 'toastContainer';
            container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
            document.body.appendChild(container);
            return container;
        }

        function createToastElement(container) {
            const toast = document.createElement('div');
            toast.id = 'toastEl';
            toast.className = 'toast';
            toast.setAttribute('role', 'alert');
            toast.setAttribute('aria-live', 'assertive');
            toast.setAttribute('aria-atomic', 'true');
            toast.innerHTML = `
                <div class="toast-header">
                    <strong class="me-auto" id="toastTitle">Notification</strong>
                    <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
                </div>
                <div class="toast-body" id="toastBody"></div>
            `;
            container.appendChild(toast);
            return toast;
        }

        function reorder() {
            // Add all items back to cart
            const items = <?= json_encode($order['items']) ?>;
            let added = 0;
            items.forEach(item => {
                fetch('api/cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ product_id: item.product_id, quantity: item.quantity })
                }).then(r => r.json()).then(d => {
                    if (d.success) added++;
                    if (added === items.length) {
                        showToast('Added to Cart', 'All items added to cart', 'success');
                        setTimeout(() => window.location.href = 'index.php', 1500);
                    }
                });
            });
        }

        function cancelOrder() {
            if (!confirm('Are you sure you want to cancel this order?')) return;
            
            fetch('api/orders.php', {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: <?= $order['id'] ?> })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    showToast('Cancelled', 'Order has been cancelled', 'success');
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    showToast('Error', d.message || 'Failed to cancel order', 'danger');
                }
            });
        }

        function markPaymentDone() {
            if (!confirm('Confirm you have completed the payment? Admin will verify.')) return;
            
            fetch('api/payments.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    order_id: <?= $order['id'] ?>,
                    action: 'mark_paid'
                })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    showToast('Notified', 'Admin has been notified of your payment', 'success');
                } else {
                    showToast('Error', d.message || 'Failed to notify', 'danger');
                }
            });
        }

        function trackAgent() {
            const delivery = <?= json_encode($delivery) ?>;
            if (delivery.delivery_boy_lat && delivery.delivery_boy_lng) {
                window.open(`https://www.google.com/maps/@${delivery.delivery_boy_lat},${delivery.delivery_boy_lng},15z`, '_blank');
            }
        }
    </script>

    <!-- Toast Container -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer" style="display: none;"></div>
</body>
</html>