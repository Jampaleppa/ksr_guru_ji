<?php
/**
 * WhatsApp Service - Handles WhatsApp notifications
 */

namespace UnifiedSystem\Services;

use UnifiedSystem\Database;
use UnifiedSystem\Models\Order;
use UnifiedSystem\Models\Delivery;

class WhatsAppService
{
    private Database $db;
    private string $apiUrl;
    private string $apiToken;
    private string $businessPhone;
    private bool $enabled;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->apiUrl = WHATSAPP_API_URL ?? '';
        $this->apiToken = WHATSAPP_API_TOKEN ?? '';
        $this->businessPhone = WHATSAPP_BUSINESS_PHONE ?? '';
        $this->enabled = !empty($this->apiUrl) && !empty($this->apiToken);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function sendMessage(string $to, string $message): array
    {
        if (!$this->enabled) {
            return ['success' => false, 'message' => 'WhatsApp not configured'];
        }

        // Clean phone number
        $to = preg_replace('/\D/', '', $to);
        if (strlen($to) === 10) {
            $to = '91' . $to;
        }

        $payload = [
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $message]
        ];

        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiToken,
                'Content-Type: application/json'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Log the notification attempt
        $this->logNotification($to, $message, $httpCode === 200 ? 'sent' : 'failed', $response);

        if ($httpCode === 200) {
            return ['success' => true, 'response' => json_decode($response, true)];
        }

        return ['success' => false, 'message' => $error ?: 'Failed to send', 'http_code' => $httpCode];
    }

    public function sendOrderConfirmation(int $orderId): array
    {
        $orderModel = new Order($this->db);
        $order = $orderModel->getById($orderId);
        
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $items = $orderModel->getItems($orderId);
        
        $message = $this->buildCustomerOrderMessage($order, $items);
        
        return $this->sendMessage($order['customer_phone'], $message);
    }

    public function sendDeliveryBoyAssignment(int $orderId): array
    {
        $deliveryModel = new Delivery($this->db);
        $delivery = $deliveryModel->getByOrder($orderId);
        
        if (!$delivery || !$delivery['delivery_boy_id']) {
            return ['success' => false, 'message' => 'No delivery boy assigned'];
        }

        $orderModel = new Order($this->db);
        $order = $orderModel->getById($orderId);
        
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $message = $this->buildDeliveryBoyMessage($order, $delivery);
        
        return $this->sendMessage($delivery['delivery_boy_phone'], $message);
    }

    public function sendDeliveryUpdate(int $deliveryId, string $status): array
    {
        $deliveryModel = new Delivery($this->db);
        $delivery = $deliveryModel->getById($deliveryId);
        
        if (!$delivery) {
            return ['success' => false, 'message' => 'Delivery not found'];
        }

        // Send to customer
        $orderModel = new Order($this->db);
        $order = $orderModel->getById($delivery['order_id']);
        
        if ($order) {
            $message = $this->buildDeliveryUpdateMessage($order, $delivery, $status);
            $this->sendMessage($order['customer_phone'], $message);
        }

        // Send to delivery boy if status changed to picked_up or out_for_delivery
        if (in_array($status, ['picked_up', 'out_for_delivery']) && $delivery['delivery_boy_phone']) {
            $message = $this->buildDeliveryBoyUpdateMessage($delivery, $status);
            $this->sendMessage($delivery['delivery_boy_phone'], $message);
        }

        return ['success' => true];
    }

    private function buildCustomerOrderMessage(array $order, array $items): string
    {
        $lines = [];
        $lines[] = "🛍️ *Order Confirmed - KSR GURU JI*";
        $lines[] = "";
        $lines[] = "📋 *Order ID:* {$order['order_number']}";
        $lines[] = "📅 *Date:* " . date('d M Y, h:i A', strtotime($order['created_at']));
        $lines[] = "";
        $lines[] = "📦 *Items:*";

        foreach ($items as $index => $item) {
            $lines[] = ($index + 1) . ". {$item['name']} x{$item['quantity']} - " . money($item['price'] * $item['quantity']);
        }

        $lines[] = "";
        $lines[] = "💰 *Subtotal:* " . money($order['subtotal']);
        $lines[] = "🧾 *Tax:* " . money($order['tax_amount']);
        $lines[] = "🚚 *Delivery:* " . money($order['delivery_charge']);
        $lines[] = "💵 *Total:* " . money($order['total_amount']);
        $lines[] = "";
        $lines[] = "💳 *Payment:* " . ucfirst(str_replace('_', ' ', $order['payment_method']));
        $lines[] = "📍 *Delivery to:* {$order['delivery_address']}";
        
        if ($order['delivery_latitude'] && $order['delivery_longitude']) {
            $lines[] = "🗺️ *Location:* https://maps.google.com/?q={$order['delivery_latitude']},{$order['delivery_longitude']}";
        }

        $lines[] = "";
        $lines[] = "✅ *Status:* " . ucfirst($order['status']);
        
        if ($order['payment_status'] === 'paid') {
            $lines[] = "💚 *Payment:* Paid";
        } else {
            $lines[] = "⏳ *Payment:* Pending";
        }

        $lines[] = "";
        $lines[] = "Thank you for ordering from KSR GURU JI!";
        $lines[] = "For support, reply to this message or call us.";

        return implode("\n", $lines);
    }

    private function buildDeliveryBoyMessage(array $order, array $delivery): string
    {
        $lines = [];
        $lines[] = "🚚 *New Delivery Assignment - KSR GURU JI*";
        $lines[] = "";
        $lines[] = "📋 *Order:* {$order['order_number']}";
        $lines[] = "👤 *Customer:* {$order['customer_name']}";
        $lines[] = "📞 *Phone:* {$order['customer_phone']}";
        $lines[] = "";
        $lines[] = "📍 *Delivery Address:*";
        $lines[] = "{$order['delivery_address']}";
        
        if ($order['delivery_latitude'] && $order['delivery_longitude']) {
            $lines[] = "";
            $lines[] = "🗺️ *Google Maps:* https://maps.google.com/?q={$order['delivery_latitude']},{$order['delivery_longitude']}";
            $lines[] = "📍 *Coordinates:* {$order['delivery_latitude']}, {$order['delivery_longitude']}";
        }

        $lines[] = "";
        $lines[] = "💰 *Amount to Collect:* " . money($order['total_amount']);
        $lines[] = "💳 *Payment Mode:* " . ucfirst(str_replace('_', ' ', $order['payment_method']));
        
        if ($order['payment_method'] === 'cod') {
            $lines[] = "⚠️ *CASH ON DELIVERY - Collect payment from customer*";
        }

        $lines[] = "";
        $itemCount = $delivery['item_count'] ?? 'Multiple';
        $lines[] = "📦 *Items:* {$itemCount} items";
        $lines[] = "";
        $lines[] = "Please pick up from store and deliver ASAP.";
        $lines[] = "Update status in delivery app after pickup/delivery.";

        return implode("\n", $lines);
    }

    private function buildDeliveryUpdateMessage(array $order, array $delivery, string $status): string
    {
        $statusLabels = [
            'picked_up' => '📦 Picked Up',
            'out_for_delivery' => '🚚 Out for Delivery',
            'delivered' => '✅ Delivered',
            'failed' => '❌ Delivery Failed',
            'returned' => '🔄 Returned'
        ];

        $label = $statusLabels[$status] ?? ucfirst($status);

        $lines = [];
        $lines[] = "{$label} - KSR GURU JI";
        $lines[] = "";
        $lines[] = "📋 *Order:* {$order['order_number']}";
        $lines[] = "📅 *Time:* " . date('d M Y, h:i A');
        
        if ($status === 'delivered') {
            $lines[] = "";
            $lines[] = "Your order has been delivered successfully!";
            $lines[] = "Thank you for shopping with KSR GURU JI.";
        } elseif ($status === 'out_for_delivery') {
            $lines[] = "";
            $lines[] = "Your order is out for delivery and will reach you soon.";
        } elseif ($status === 'failed') {
            $lines[] = "";
            $lines[] = "Delivery attempt failed. Our team will contact you to reschedule.";
        }

        return implode("\n", $lines);
    }

    private function buildDeliveryBoyUpdateMessage(array $delivery, string $status): string
    {
        $statusLabels = [
            'picked_up' => '📦 Order Picked Up',
            'out_for_delivery' => '🚚 Out for Delivery'
        ];

        $label = $statusLabels[$status] ?? ucfirst($status);

        $lines = [];
        $lines[] = "{$label} - KSR GURU JI";
        $lines[] = "";
        $lines[] = "📋 *Order:* {$delivery['order_number']}";
        $lines[] = "👤 *Customer:* {$delivery['customer_name']}";
        $lines[] = "📞 *Phone:* {$delivery['customer_phone']}";
        $lines[] = "";
        $lines[] = "Please update the delivery app with the current status.";

        return implode("\n", $lines);
    }

    private function logNotification(string $to, string $message, string $status, string $response = ''): void
    {
        $this->db->insert('unified_notifications', [
            'type' => 'whatsapp',
            'recipient' => $to,
            'subject' => 'Order Notification',
            'message' => $message,
            'status' => $status,
            'response' => $response,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }
}