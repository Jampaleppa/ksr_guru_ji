<?php
/**
 * Orders API - Order creation, tracking, and management
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Models/Order.php';
require_once __DIR__ . '/../includes/Models/Cart.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    $orderModel = new \UnifiedSystem\Models\Order();
    $cartModel = new \UnifiedSystem\Models\Cart();

    switch ($method) {
        case 'GET':
            if ($action === 'track' && isset($_GET['order_number'])) {
                $order = $orderModel->getByOrderNumber($_GET['order_number']);
                if ($order) {
                    // Include delivery info if available
                    $delivery = $orderModel->getDeliveryInfo($order['id']);
                    $order['delivery'] = $delivery;
                    json_response(['success' => true, 'data' => $order]);
                } else {
                    json_response(['success' => false, 'message' => 'Order not found'], 404);
                }
            } elseif ($action === 'history') {
                // Get order history for logged-in user or guest email
                $userId = $_SESSION['user_id'] ?? null;
                $email = $_GET['email'] ?? null;
                
                if (!$userId && !$email) {
                    json_response(['success' => false, 'message' => 'Authentication required'], 401);
                }

                $orders = $orderModel->getHistory($userId, $email);
                json_response(['success' => true, 'data' => $orders]);
            } elseif ($action === 'detail' && isset($_GET['id'])) {
                $order = $orderModel->getById((int)$_GET['id']);
                if ($order) {
                    $items = $orderModel->getItems($order['id']);
                    $order['items'] = $items;
                    $delivery = $orderModel->getDeliveryInfo($order['id']);
                    $order['delivery'] = $delivery;
                    json_response(['success' => true, 'data' => $order]);
                } else {
                    json_response(['success' => false, 'message' => 'Order not found'], 404);
                }
            } else {
                // Admin: list all orders
                $page = max(1, (int)($_GET['page'] ?? 1));
                $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 20)));
                $status = $_GET['status'] ?? null;
                
                $result = $orderModel->getAll($page, $perPage, $status);
                json_response(['success' => true, 'data' => $result]);
            }
            break;

        case 'POST':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'create') {
                // Validate cart has items
                $cartSummary = $cartModel->getSummary();
                if (empty($cartSummary['items'])) {
                    json_response(['success' => false, 'message' => 'Cart is empty'], 400);
                }

                // Validate stock
                $stockCheck = $cartModel->validateStock();
                if (!$stockCheck['valid']) {
                    json_response(['success' => false, 'message' => 'Stock validation failed', 'errors' => $stockCheck['errors']], 400);
                }

                // Collect order data
                $orderData = [
                    'user_id' => $_SESSION['user_id'] ?? null,
                    'guest_email' => trim($_POST['guest_email'] ?? ''),
                    'guest_phone' => trim($_POST['guest_phone'] ?? ''),
                    'customer_name' => trim($_POST['customer_name'] ?? ''),
                    'customer_email' => trim($_POST['customer_email'] ?? ''),
                    'customer_phone' => trim($_POST['customer_phone'] ?? ''),
                    'delivery_address' => trim($_POST['delivery_address'] ?? ''),
                    'delivery_city' => trim($_POST['delivery_city'] ?? ''),
                    'delivery_state' => trim($_POST['delivery_state'] ?? ''),
                    'delivery_pincode' => trim($_POST['delivery_pincode'] ?? ''),
                    'delivery_latitude' => !empty($_POST['delivery_latitude']) ? (float)$_POST['delivery_latitude'] : null,
                    'delivery_longitude' => !empty($_POST['delivery_longitude']) ? (float)$_POST['delivery_longitude'] : null,
                    'delivery_landmark' => trim($_POST['delivery_landmark'] ?? ''),
                    'delivery_instructions' => trim($_POST['delivery_instructions'] ?? ''),
                    'payment_method' => $_POST['payment_method'] ?? 'cod',
                    'notes' => trim($_POST['notes'] ?? ''),
                    'items' => $cartSummary['items'],
                    'subtotal' => $cartSummary['subtotal'],
                    'tax_total' => $cartSummary['tax_total'],
                    'delivery_charge' => $cartSummary['delivery_charge'],
                    'total_amount' => $cartSummary['total'],
                    'coupon_code' => trim($_POST['coupon_code'] ?? ''),
                    'discount_amount' => (float)($_POST['discount_amount'] ?? 0)
                ];

                $errors = validate_required($orderData, ['customer_name', 'customer_phone', 'delivery_address', 'delivery_city', 'delivery_pincode']);
                if (!empty($errors)) {
                    json_response(['success' => false, 'errors' => $errors], 400);
                }

                // Validate payment method
                $validMethods = ['cod', 'upi', 'qr_code', 'card', 'netbanking'];
                if (!in_array($orderData['payment_method'], $validMethods, true)) {
                    json_response(['success' => false, 'message' => 'Invalid payment method'], 400);
                }

                // Create order
                $orderId = $orderModel->create($orderData);

                // Clear cart
                $cartModel->clear();

                // Get created order with number
                $order = $orderModel->getById($orderId);

                json_response([
                    'success' => true, 
                    'data' => $order, 
                    'message' => 'Order placed successfully',
                    'order_number' => $order['order_number']
                ]);
            } elseif ($action === 'cancel' && isset($_GET['id'])) {
                $order = $orderModel->getById((int)$_GET['id']);
                if (!$order) {
                    json_response(['success' => false, 'message' => 'Order not found'], 404);
                }

                // Check if cancellable
                $cancellableStatuses = ['pending', 'confirmed'];
                if (!in_array($order['status'], $cancellableStatuses, true)) {
                    json_response(['success' => false, 'message' => 'Order cannot be cancelled'], 400);
                }

                $orderModel->updateStatus((int)$_GET['id'], 'cancelled', 'Cancelled by customer');
                json_response(['success' => true, 'message' => 'Order cancelled']);
            }
            break;

        case 'PUT':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'update_status' && isset($_GET['id'])) {
                // Admin: update order status
                $status = $_POST['status'] ?? '';
                $notes = trim($_POST['notes'] ?? '');

                $validStatuses = ['pending', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned'];
                if (!in_array($status, $validStatuses, true)) {
                    json_response(['success' => false, 'message' => 'Invalid status'], 400);
                }

                $orderModel->updateStatus((int)$_GET['id'], $status, $notes);
                json_response(['success' => true, 'message' => 'Order status updated']);
            }
            break;

        default:
            json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    error_log("Orders API Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Server error'], 500);
}