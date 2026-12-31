<?php
/**
 * Checkout Page - Delivery address, payment method selection, order placement
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/Models/Cart.php';
require_once __DIR__ . '/includes/Models/Order.php';
require_once __DIR__ . '/includes/Models/Payment.php';

session_start();

$cartModel = new \UnifiedSystem\Models\Cart();
$cartSummary = $cartModel->getSummary();

if (empty($cartSummary['items'])) {
    header('Location: index.php');
    exit;
}

// Handle order placement
$error = null;
$success = null;
$order = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please try again.';
    } else {
        // Validate required fields
        $deliveryData = [
            'name' => trim($_POST['delivery_name'] ?? ''),
            'phone' => trim($_POST['delivery_phone'] ?? ''),
            'address_line1' => trim($_POST['delivery_address1'] ?? ''),
            'address_line2' => trim($_POST['delivery_address2'] ?? ''),
            'city' => trim($_POST['delivery_city'] ?? ''),
            'state' => trim($_POST['delivery_state'] ?? ''),
            'pincode' => trim($_POST['delivery_pincode'] ?? ''),
            'landmark' => trim($_POST['delivery_landmark'] ?? ''),
            'latitude' => $_POST['delivery_lat'] ?? null,
            'longitude' => $_POST['delivery_lng'] ?? null,
        ];

        $paymentMethod = $_POST['payment_method'] ?? 'cod';
        $notes = trim($_POST['order_notes'] ?? '');

        // Validate required delivery fields
        $requiredFields = ['name', 'phone', 'address_line1', 'city', 'state', 'pincode'];
        foreach ($requiredFields as $field) {
            if (empty($deliveryData[$field])) {
                $error = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
                break;
            }
        }

        if (!$error) {
            // Validate phone
            if (!preg_match('/^[6-9]\d{9}$/', $deliveryData['phone'])) {
                $error = 'Please enter a valid 10-digit mobile number.';
            }
        }

        if (!$error) {
            // Validate pincode
            if (!preg_match('/^\d{6}$/', $deliveryData['pincode'])) {
                $error = 'Please enter a valid 6-digit pincode.';
            }
        }

        if (!$error) {
            try {
                $orderModel = new \UnifiedSystem\Models\Order();
                $orderId = $orderModel->createFromCart($deliveryData, $paymentMethod, $notes);
                
                if ($orderId) {
                    $order = $orderModel->getById($orderId);
                    $success = true;
                    
                    // Clear cart session to prevent re-submission
                    $_SESSION['cart_cleared'] = true;
                } else {
                    $error = 'Failed to create order. Please try again.';
                }
            } catch (Exception $e) {
                $error = 'Order failed: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - KSR GURU JI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/unified.css" rel="stylesheet">
    <style>
        .payment-method-card {
            border: 2px solid var(--border);
            border-radius: 0.5rem;
            padding: 1rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        .payment-method-card:hover {
            border-color: var(--primary);
        }
        .payment-method-card.selected {
            border-color: var(--primary);
            background: rgba(79, 70, 229, 0.05);
        }
        .payment-method-card input:checked + .card-content {
            opacity: 1;
        }
        .qr-code-container {
            text-align: center;
            padding: 1rem;
        }
        .upi-details {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 0.5rem;
            font-family: monospace;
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
        <?php if ($success && $order): ?>
            <!-- Order Success Page -->
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="text-center mb-5">
                        <div class="bg-success bg-opacity-10 rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px;">
                            <i class="bi bi-check-circle-fill text-success" style="font-size: 3rem;"></i>
                        </div>
                        <h2 class="text-success">Order Placed Successfully!</h2>
                        <p class="text-muted">Thank you for your order. We'll process it right away.</p>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0">Order Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Order ID</span>
                                <strong><?= e($order['order_number']) ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Status</span>
                                <span class="badge bg-info"><?= ucfirst(str_replace('_', ' ', $order['status'])) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Payment Method</span>
                                <span><?= ucfirst($order['payment_method']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Payment Status</span>
                                <span class="badge <?= $order['payment_status'] === 'paid' ? 'bg-success' : ($order['payment_status'] === 'pending' ? 'bg-warning' : 'bg-secondary') ?>">
                                    <?= ucfirst($order['payment_status']) ?>
                                </span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between fw-bold">
                                <span>Total</span>
                                <span><?= money($order['total_amount']) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0">Delivery Address</h5>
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

                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0">Items Ordered</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">Price</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order['items'] as $item): ?>
                                        <tr>
                                            <td><?= e($item['product_name']) ?></td>
                                            <td class="text-center"><?= (int)$item['quantity'] ?></td>
                                            <td class="text-end"><?= money($item['total_price']) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <?php if ($order['payment_method'] === 'upi' || $order['payment_method'] === 'qr'): ?>
                    <div class="alert alert-info">
                        <h6><i class="bi bi-info-circle"></i> Payment Pending</h6>
                        <p class="mb-0">Please complete the payment using the UPI details sent to your WhatsApp/SMS. Your order will be confirmed once payment is received.</p>
                    </div>
                    <?php endif; ?>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-center">
                        <a href="index.php" class="btn btn-primary btn-lg">
                            <i class="bi bi-house"></i> Continue Shopping
                        </a>
                        <a href="order_tracking.php?id=<?= $order['id'] ?>" class="btn btn-outline-primary btn-lg">
                            <i class="bi bi-truck"></i> Track Order
                        </a>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <!-- Checkout Form -->
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle"></i> <?= e($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" id="checkoutForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                
                <div class="row">
                    <!-- Delivery Details -->
                    <div class="col-lg-7">
                        <div class="card mb-4">
                            <div class="card-header bg-light">
                                <h5 class="mb-0"><i class="bi bi-person-fill"></i> Delivery Details</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label required">Full Name *</label>
                                        <input type="text" class="form-control" name="delivery_name" 
                                               value="<?= e($_POST['delivery_name'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label required">Mobile Number *</label>
                                        <input type="tel" class="form-control" name="delivery_phone" 
                                               value="<?= e($_POST['delivery_phone'] ?? '') ?>" 
                                               placeholder="9876543210" pattern="[6-9]\d{9}" required>
                                        <div class="form-text">10-digit mobile number for delivery updates</div>
                                    </div>
                                </div>

                                <div class="mb-3 mt-3">
                                    <label class="form-label required">Address Line 1 *</label>
                                    <input type="text" class="form-control" name="delivery_address1" 
                                           value="<?= e($_POST['delivery_address1'] ?? '') ?>" 
                                           placeholder="House/Flat No., Building, Street" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Address Line 2</label>
                                    <input type="text" class="form-control" name="delivery_address2" 
                                           value="<?= e($_POST['delivery_address2'] ?? '') ?>" 
                                           placeholder="Area, Sector, Landmark (Optional)">
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label required">City *</label>
                                        <input type="text" class="form-control" name="delivery_city" 
                                               value="<?= e($_POST['delivery_city'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label required">State *</label>
                                        <input type="text" class="form-control" name="delivery_state" 
                                               value="<?= e($_POST['delivery_state'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label required">Pincode *</label>
                                        <input type="text" class="form-control" name="delivery_pincode" 
                                               value="<?= e($_POST['delivery_pincode'] ?? '') ?>" 
                                               placeholder="110001" pattern="\d{6}" required>
                                    </div>
                                </div>

                                <div class="mb-3 mt-3">
                                    <label class="form-label">Landmark</label>
                                    <input type="text" class="form-control" name="delivery_landmark" 
                                           value="<?= e($_POST['delivery_landmark'] ?? '') ?>" 
                                           placeholder="Nearby landmark for easy location">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Use Current Location</label>
                                    <button type="button" class="btn btn-outline-secondary" id="getLocationBtn">
                                        <i class="bi bi-geo-alt"></i> Detect My Location
                                    </button>
                                    <div class="form-text" id="locationStatus"></div>
                                    <input type="hidden" name="delivery_lat" id="deliveryLat">
                                    <input type="hidden" name="delivery_lng" id="deliveryLng">
                                </div>
                            </div>
                        </div>

                        <!-- Order Notes -->
                        <div class="card mb-4">
                            <div class="card-header bg-light">
                                <h5 class="mb-0"><i class="bi bi-chat-left-text"></i> Order Notes (Optional)</h5>
                            </div>
                            <div class="card-body">
                                <textarea class="form-control" name="order_notes" rows="3" 
                                          placeholder="Special instructions for delivery, preferred time, etc."><?= e($_POST['order_notes'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Order Summary & Payment -->
                    <div class="col-lg-5">
                        <!-- Order Summary -->
                        <div class="card mb-4 sticky-top" style="top: 90px;">
                            <div class="card-header bg-light">
                                <h5 class="mb-0"><i class="bi bi-receipt"></i> Order Summary</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm mb-3">
                                        <thead>
                                            <tr>
                                                <th>Items (<?= count($cartSummary['items']) ?>)</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cartSummary['items'] as $item): ?>
                                            <tr>
                                                <td>
                                                    <?= e($item['name']) ?> × <?= (int)$item['quantity'] ?>
                                                    <br><small class="text-muted"><?= money($item['price']) ?> each</small>
                                                </td>
                                                <td class="text-end"><?= money($item['total_price']) ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="d-flex justify-content-between mb-2">
                                    <span>Subtotal</span>
                                    <span><?= money($cartSummary['subtotal']) ?></span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Delivery Charge</span>
                                    <span><?= money($cartSummary['delivery_charge']) ?></span>
                                </div>
                                <hr>
                                <div class="d-flex justify-content-between fw-bold fs-5">
                                    <span>Total</span>
                                    <span id="orderTotal"><?= money($cartSummary['total']) ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Methods -->
                        <div class="card mb-4 sticky-top" style="top: 550px;">
                            <div class="card-header bg-light">
                                <h5 class="mb-0"><i class="bi bi-credit-card"></i> Payment Method</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <div class="payment-method-card" data-method="cod">
                                        <input type="radio" name="payment_method" value="cod" id="payCod" class="d-none" checked>
                                        <div class="card-content d-flex align-items-center">
                                            <div class="me-3">
                                                <i class="bi bi-cash-stack text-success" style="font-size: 1.5rem;"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">Cash on Delivery (COD)</h6>
                                                <small class="text-muted">Pay when your order is delivered</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="payment-method-card" data-method="upi">
                                        <input type="radio" name="payment_method" value="upi" id="payUpi" class="d-none">
                                        <div class="card-content d-flex align-items-center">
                                            <div class="me-3">
                                                <i class="bi bi-phone text-primary" style="font-size: 1.5rem;"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">UPI Payment</h6>
                                                <small class="text-muted">Pay via any UPI app (GPay, PhonePe, Paytm, etc.)</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="payment-method-card" data-method="qr">
                                        <input type="radio" name="payment_method" value="qr" id="payQr" class="d-none">
                                        <div class="card-content d-flex align-items-center">
                                            <div class="me-3">
                                                <i class="bi bi-qr-code text-dark" style="font-size: 1.5rem;"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">QR Code Payment</h6>
                                                <small class="text-muted">Scan QR code to pay via UPI</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- UPI/QR Details (shown when selected) -->
                                <div id="upiDetails" class="upi-details" style="display: none;">
                                    <h6 class="mb-2">UPI Payment Details</h6>
                                    <div class="mb-2">
                                        <strong>UPI ID:</strong> <code id="upiIdDisplay"><?= UPI_ID ?></code>
                                        <button type="button" class="btn btn-sm btn-outline-secondary ms-2" onclick="copyToClipboard('upiIdDisplay')">
                                            <i class="bi bi-clipboard"></i> Copy
                                        </button>
                                    </div>
                                    <div class="mb-2">
                                        <strong>Amount:</strong> <span id="upiAmount"><?= money($cartSummary['total']) ?></span>
                                    </div>
                                    <div class="mb-2">
                                        <strong>Merchant:</strong> <?= UPI_MERCHANT_NAME ?>
                                    </div>
                                    <div class="qr-code-container mt-3">
                                        <img id="qrCodeImg" src="" alt="UPI QR Code" style="max-width: 200px;">
                                    </div>
                                    <p class="text-muted small mt-2 mb-0">
                                        <i class="bi bi-info-circle"></i> 
                                        After payment, share the screenshot via WhatsApp or wait for auto-verification.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Place Order Button -->
                        <div class="sticky-top" style="top: 800px;">
                            <button type="submit" name="place_order" class="btn btn-primary btn-lg w-100 py-3">
                                <i class="bi bi-check-circle"></i> Place Order - <?= money($cartSummary['total']) ?>
                            </button>
                            <p class="text-center text-muted small mt-2 mb-0">
                                By placing this order, you agree to our <a href="#">Terms & Conditions</a> and <a href="#">Privacy Policy</a>
                            </p>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Payment method card selection
        document.querySelectorAll('.payment-method-card').forEach(card => {
            card.addEventListener('click', function() {
                const method = this.dataset.method;
                const radio = this.querySelector('input[type="radio"]');
                
                // Update UI
                document.querySelectorAll('.payment-method-card').forEach(c => c.classList.remove('selected'));
                this.classList.add('selected');
                radio.checked = true;
                
                // Show/hide UPI details
                const upiDetails = document.getElementById('upiDetails');
                if (method === 'upi' || method === 'qr') {
                    upiDetails.style.display = 'block';
                    if (method === 'qr') {
                        generateQRCode();
                    }
                } else {
                    upiDetails.style.display = 'none';
                }
            });
        });

        // Generate QR Code for UPI payment
        function generateQRCode() {
            const amount = document.getElementById('upiAmount').textContent.replace('₹', '');
            const upiId = '<?= UPI_ID ?>';
            const merchantName = '<?= UPI_MERCHANT_NAME ?>';
            const upiString = `upi://pay?pa=${upiId}&pn=${encodeURIComponent(merchantName)}&am=${amount}&cu=INR`;
            
            // Using a QR code generation service
            const qrUrl = `https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=${encodeURIComponent(upiString)}`;
            document.getElementById('qrCodeImg').src = qrUrl;
        }

        // Copy to clipboard
        function copyToClipboard(elementId) {
            const text = document.getElementById(elementId).textContent;
            navigator.clipboard.writeText(text).then(() => {
                showToast('Copied!', 'UPI ID copied to clipboard');
            });
        }

        // Get current location
        document.getElementById('getLocationBtn')?.addEventListener('click', function() {
            const statusEl = document.getElementById('locationStatus');
            const latInput = document.getElementById('deliveryLat');
            const lngInput = document.getElementById('deliveryLng');
            
            if (!navigator.geolocation) {
                statusEl.textContent = 'Geolocation is not supported by your browser';
                statusEl.className = 'form-text text-danger';
                return;
            }

            statusEl.textContent = 'Getting location...';
            statusEl.className = 'form-text text-info';
            this.disabled = true;

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    latInput.value = position.coords.latitude;
                    lngInput.value = position.coords.longitude;
                    statusEl.textContent = 'Location detected successfully!';
                    statusEl.className = 'form-text text-success';
                    this.disabled = false;
                    
                    // Optional: Reverse geocode to fill address
                    reverseGeocode(position.coords.latitude, position.coords.longitude);
                },
                (error) => {
                    statusEl.textContent = 'Unable to retrieve location: ' + error.message;
                    statusEl.className = 'form-text text-danger';
                    this.disabled = false;
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        });

        // Reverse geocode (optional - would need API key for production)
        function reverseGeocode(lat, lng) {
            // In production, use Google Maps Geocoding API or OpenStreetMap Nominatim
            // For now, just show coordinates
            console.log('Location:', lat, lng);
        }

        // Form validation
        document.getElementById('checkoutForm')?.addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let valid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('is-invalid');
                    valid = false;
                } else {
                    field.classList.remove('is-invalid');
                }
            });

            // Validate phone
            const phone = this.querySelector('[name="delivery_phone"]');
            if (phone && !/^[6-9]\d{9}$/.test(phone.value)) {
                phone.classList.add('is-invalid');
                valid = false;
            }

            // Validate pincode
            const pincode = this.querySelector('[name="delivery_pincode"]');
            if (pincode && !/^\d{6}$/.test(pincode.value)) {
                pincode.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fill all required fields correctly', 'danger');
            }
        });

        // Toast function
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
    </script>
</body>
</html>