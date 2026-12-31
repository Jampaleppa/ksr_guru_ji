<?php
/**
 * Payments API - Payment processing and verification
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Models/Payment.php';
require_once __DIR__ . '/../includes/Models/Order.php';
require_once __DIR__ . '/../includes/Services/WhatsAppService.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    $paymentModel = new \UnifiedSystem\Models\Payment();
    $orderModel = new \UnifiedSystem\Models\Order();
    $whatsappService = new \UnifiedSystem\Services\WhatsAppService();

    switch ($method) {
        case 'GET':
            if ($action === 'status' && isset($_GET['order_id'])) {
                $payment = $paymentModel->getByOrderId((int)$_GET['order_id']);
                json_response(['success' => true, 'data' => $payment]);
            } elseif ($action === 'methods') {
                $methods = [
                    ['id' => 'cod', 'name' => 'Cash on Delivery', 'description' => 'Pay when you receive the order', 'icon' => '💵'],
                    ['id' => 'upi', 'name' => 'UPI', 'description' => 'Pay via UPI ID (Google Pay, PhonePe, Paytm)', 'icon' => '📱'],
                    ['id' => 'qr_code', 'name' => 'QR Code', 'description' => 'Scan QR code to pay', 'icon' => '📷'],
                    ['id' => 'card', 'name' => 'Card', 'description' => 'Credit/Debit card payment', 'icon' => '💳'],
                    ['id' => 'netbanking', 'name' => 'Net Banking', 'description' => 'Pay via internet banking', 'icon' => '🏦']
                ];
                json_response(['success' => true, 'data' => $methods]);
            } elseif ($action === 'upi_config') {
                $config = [
                    'upi_id' => UPI_ID,
                    'merchant_name' => UPI_MERCHANT_NAME,
                    'currency' => CURRENCY_CODE
                ];
                json_response(['success' => true, 'data' => $config]);
            }
            break;

        case 'POST':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'create') {
                $orderId = (int)($_POST['order_id'] ?? 0);
                $paymentMethod = $_POST['payment_method'] ?? 'cod';

                if (!$orderId) {
                    json_response(['success' => false, 'message' => 'Order ID required'], 400);
                }

                $order = $orderModel->getById($orderId);
                if (!$order) {
                    json_response(['success' => false, 'message' => 'Order not found'], 404);
                }

                // Create payment record
                $paymentData = [
                    'order_id' => $orderId,
                    'amount' => $order['total_amount'],
                    'payment_method' => $paymentMethod,
                    'status' => in_array($paymentMethod, ['cod']) ? 'pending' : 'initiated',
                    'transaction_id' => null,
                    'payer_name' => $order['customer_name'],
                    'payer_phone' => $order['customer_phone'],
                    'payer_email' => $order['customer_email'],
                    'metadata' => json_encode([
                        'order_number' => $order['order_number'],
                        'items_count' => $orderModel->getItemCount($orderId)
                    ])
                ];

                $paymentId = $paymentModel->create($paymentData);

                $response = ['success' => true, 'data' => ['payment_id' => $paymentId]];

                // Add payment-specific data
                if ($paymentMethod === 'upi') {
                    $upiString = "upi://pay?pa=" . urlencode(UPI_ID) . 
                                 "&pn=" . urlencode(UPI_MERCHANT_NAME) . 
                                 "&am=" . $order['total_amount'] . 
                                 "&cu=" . CURRENCY_CODE . 
                                 "&tn=" . urlencode("Order " . $order['order_number']);
                    $response['data']['upi_string'] = $upiString;
                    $response['data']['qr_code_url'] = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($upiString);
                } elseif ($paymentMethod === 'qr_code') {
                    $upiString = "upi://pay?pa=" . urlencode(UPI_ID) . 
                                 "&pn=" . urlencode(UPI_MERCHANT_NAME) . 
                                 "&am=" . $order['total_amount'] . 
                                 "&cu=" . CURRENCY_CODE . 
                                 "&tn=" . urlencode("Order " . $order['order_number']);
                    $response['data']['qr_code_url'] = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($upiString);
                }

                json_response($response);
            } elseif ($action === 'verify') {
                $paymentId = (int)($_POST['payment_id'] ?? 0);
                $transactionId = trim($_POST['transaction_id'] ?? '');
                $paymentMethod = $_POST['payment_method'] ?? '';

                if (!$paymentId) {
                    json_response(['success' => false, 'message' => 'Payment ID required'], 400);
                }

                $payment = $paymentModel->getById($paymentId);
                if (!$payment) {
                    json_response(['success' => false, 'message' => 'Payment not found'], 404);
                }

                if ($payment['status'] === 'paid') {
                    json_response(['success' => true, 'message' => 'Payment already verified']);
                }

                // For UPI/QR, verify transaction ID
                if (in_array($paymentMethod, ['upi', 'qr_code'], true)) {
                    if (empty($transactionId)) {
                        json_response(['success' => false, 'message' => 'Transaction ID required for UPI/QR payments'], 400);
                    }
                }

                // Update payment status
                $updateData = [
                    'status' => 'paid',
                    'paid_at' => date('Y-m-d H:i:s')
                ];

                if ($transactionId) {
                    $updateData['transaction_id'] = $transactionId;
                }

                $paymentModel->update($paymentId, $updateData);

                // Update order payment status
                $orderModel->updatePaymentStatus($payment['order_id'], 'paid');

                // Get updated order for notifications
                $order = $orderModel->getById($payment['order_id']);
                $orderItems = $orderModel->getItems($payment['order_id']);

                // Send WhatsApp notifications
                $whatsappResults = [];
                
                // Customer confirmation
                if (!empty($order['customer_phone'])) {
                    $customerResult = $whatsappService->sendOrderConfirmation($order, $orderItems);
                    $whatsappResults['customer'] = $customerResult;
                }

                // Delivery boy notification (if assigned)
                $delivery = $orderModel->getDeliveryInfo($payment['order_id']);
                if ($delivery && !empty($delivery['delivery_boy_phone'])) {
                    $deliveryResult = $whatsappService->sendDeliveryAssignment($delivery, $order, $orderItems);
                    $whatsappResults['delivery_boy'] = $deliveryResult;
                }

                // Admin notification
                $adminResult = $whatsappService->sendAdminNotification($order, $orderItems);
                $whatsappResults['admin'] = $adminResult;

                json_response([
                    'success' => true, 
                    'message' => 'Payment verified successfully',
                    'data' => [
                        'payment_id' => $paymentId,
                        'order_number' => $order['order_number'],
                        'whatsapp_sent' => $whatsappResults
                    ]
                ]);
            } elseif ($action === 'cod_confirm') {
                // Confirm COD payment (when delivery boy collects cash)
                $orderId = (int)($_POST['order_id'] ?? 0);
                $deliveryBoyId = (int)($_POST['delivery_boy_id'] ?? 0);
                $collectedAmount = (float)($_POST['collected_amount'] ?? 0);

                if (!$orderId || !$deliveryBoyId) {
                    json_response(['success' => false, 'message' => 'Order ID and Delivery Boy ID required'], 400);
                }

                $order = $orderModel->getById($orderId);
                if (!$order) {
                    json_response(['success' => false, 'message' => 'Order not found'], 404);
                }

                // Find or create COD payment record
                $payment = $paymentModel->getByOrderId($orderId);
                if (!$payment) {
                    $paymentId = $paymentModel->create([
                        'order_id' => $orderId,
                        'amount' => $order['total_amount'],
                        'payment_method' => 'cod',
                        'status' => 'paid',
                        'paid_at' => date('Y-m-d H:i:s'),
                        'transaction_id' => 'COD_' . $order['order_number'],
                        'payer_name' => $order['customer_name'],
                        'payer_phone' => $order['customer_phone'],
                        'payer_email' => $order['customer_email'],
                        'metadata' => json_encode(['collected_by' => $deliveryBoyId, 'collected_amount' => $collectedAmount])
                    ]);
                } else {
                    $paymentModel->update($payment['id'], [
                        'status' => 'paid',
                        'paid_at' => date('Y-m-d H:i:s'),
                        'transaction_id' => 'COD_' . $order['order_number'],
                        'metadata' => json_encode(['collected_by' => $deliveryBoyId, 'collected_amount' => $collectedAmount])
                    ]);
                }

                $orderModel->updatePaymentStatus($orderId, 'paid');
                $orderModel->updateStatus($orderId, 'delivered', 'COD payment collected');

                // Send notifications
                $orderItems = $orderModel->getItems($orderId);
                
                if (!empty($order['customer_phone'])) {
                    $whatsappService->sendOrderConfirmation($order, $orderItems);
                }

                json_response(['success' => true, 'message' => 'COD payment confirmed']);
            }
            break;

        default:
            json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    error_log("Payments API Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Server error'], 500);
}