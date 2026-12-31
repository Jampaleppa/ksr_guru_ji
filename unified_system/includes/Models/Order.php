<?php
/**
 * Order Model - Handles order operations
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Order
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function create(array $data): ?int
    {
        return $this->db->transaction(function ($db) use ($data) {
            // Generate order number
            $orderNumber = generate_order_number();
            
            // Calculate totals from cart
            $cartModel = new Cart($db);
            $cartSummary = $cartModel->getSummary();
            
            if ($cartSummary['unique_items'] === 0) {
                throw new \Exception('Cart is empty');
            }

            // Validate stock
            $validation = $cartModel->validateStock();
            if (!$validation['valid']) {
                throw new \Exception(implode(', ', $validation['errors']));
            }

            // Calculate totals
            $subtotal = $cartSummary['subtotal'];
            $taxTotal = $cartSummary['tax_total'];
            $deliveryCharge = $cartSummary['delivery_charge'];
            $discount = $data['discount_amount'] ?? 0;
            $total = $subtotal + $taxTotal + $deliveryCharge - $discount;

            // Insert order
            $orderId = $db->insert('unified_orders', [
                'order_number' => $orderNumber,
                'user_id' => $data['user_id'] ?? null,
                'guest_email' => $data['guest_email'] ?? null,
                'guest_phone' => $data['guest_phone'] ?? null,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'delivery_address' => $data['delivery_address'],
                'delivery_latitude' => $data['delivery_latitude'] ?? null,
                'delivery_longitude' => $data['delivery_longitude'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'payment_method' => $data['payment_method'],
                'payment_status' => 'pending',
                'subtotal' => $subtotal,
                'tax_amount' => $taxTotal,
                'delivery_charge' => $deliveryCharge,
                'discount_amount' => $discount,
                'total_amount' => $total,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            // Insert order items
            foreach ($cartSummary['items'] as $item) {
                $db->insert('unified_order_items', [
                    'order_id' => $orderId,
                    'product_id' => $item['id'],
                    'product_name' => $item['name'],
                    'product_sku' => $item['sku'],
                    'product_image' => $item['image'] ?? null,
                    'unit_price' => $item['price'],
                    'quantity' => $item['quantity'],
                    'tax_percent' => $item['tax_percent'],
                    'tax_amount' => $item['tax_amount'],
                    'subtotal' => $item['price'] * $item['quantity'],
                    'total' => ($item['price'] * $item['quantity']) + $item['tax_amount']
                ]);

                // Decrease stock
                $db->query(
                    "UPDATE unified_products SET stock_quantity = GREATEST(0, stock_quantity - ?) WHERE id = ?",
                    [$item['quantity'], $item['id']]
                );
            }

            // Clear cart
            $cartModel->clear();

            // Log status change
            $db->insert('unified_order_status_log', [
                'order_id' => $orderId,
                'old_status' => null,
                'new_status' => 'pending',
                'changed_by' => $data['user_id'] ?? null,
                'notes' => 'Order placed',
                'created_at' => date('Y-m-d H:i:s')
            ]);

            return $orderId;
        });
    }

    public function getById(int $id): ?array
    {
        $order = $this->db->fetch(
            "SELECT o.*, u.name as user_name, u.email as user_email
             FROM unified_orders o
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.id = ?",
            [$id]
        );

        if (!$order) {
            return null;
        }

        $order['items'] = $this->getItems($id);
        $order['status_log'] = $this->getStatusLog($id);
        $order['payments'] = $this->getPayments($id);
        $order['delivery'] = $this->getDelivery($id);

        return $order;
    }

    public function getByOrderNumber(string $orderNumber): ?array
    {
        $order = $this->db->fetch(
            "SELECT * FROM unified_orders WHERE order_number = ?",
            [$orderNumber]
        );

        if (!$order) {
            return null;
        }

        return $this->getById($order['id']);
    }

    public function getItems(int $orderId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_order_items WHERE order_id = ? ORDER BY id ASC",
            [$orderId]
        );
    }

    public function getStatusLog(int $orderId): array
    {
        return $this->db->fetchAll(
            "SELECT osl.*, u.name as changed_by_name
             FROM unified_order_status_log osl
             LEFT JOIN users u ON osl.changed_by = u.id
             WHERE osl.order_id = ?
             ORDER BY osl.created_at DESC",
            [$orderId]
        );
    }

    public function getPayments(int $orderId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_payments WHERE order_id = ? ORDER BY created_at DESC",
            [$orderId]
        );
    }

    public function getDelivery(int $orderId): ?array
    {
        return $this->db->fetch(
            "SELECT d.*, u.name as delivery_boy_name, u.phone as delivery_boy_phone
             FROM unified_deliveries d
             LEFT JOIN users u ON d.delivery_boy_id = u.id
             WHERE d.order_id = ?",
            [$orderId]
        );
    }

    public function getAll(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['user_id'])) {
            $where[] = "user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['status'])) {
            $where[] = "status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['payment_status'])) {
            $where[] = "payment_status = ?";
            $params[] = $filters['payment_status'];
        }

        if (!empty($filters['date_from'])) {
            $where[] = "DATE(created_at) >= ?";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[] = "DATE(created_at) <= ?";
            $params[] = $filters['date_to'];
        }

        if (!empty($filters['search'])) {
            $where[] = "(order_number LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        if (!empty($filters['delivery_boy_id'])) {
            $where[] = "id IN (SELECT order_id FROM unified_deliveries WHERE delivery_boy_id = ?)";
            $params[] = $filters['delivery_boy_id'];
        }

        $whereClause = implode(' AND ', $where);

        // Count total
        $total = (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM unified_orders WHERE {$whereClause}",
            $params
        );

        // Pagination
        $offset = ($page - 1) * $perPage;

        $orders = $this->db->fetchAll(
            "SELECT o.*, 
                    (SELECT COUNT(*) FROM unified_order_items WHERE order_id = o.id) as item_count
             FROM unified_orders o
             WHERE {$whereClause}
             ORDER BY o.created_at DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'data' => $orders,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int)ceil($total / $perPage)
            ]
        ];
    }

    public function updateStatus(int $orderId, string $newStatus, ?int $changedBy = null, string $notes = ''): bool
    {
        $validStatuses = ['pending', 'confirmed', 'processing', 'packed', 'ready_for_pickup', 'out_for_delivery', 'delivered', 'cancelled', 'returned'];
        
        if (!in_array($newStatus, $validStatuses, true)) {
            return false;
        }

        return $this->db->transaction(function ($db) use ($orderId, $newStatus, $changedBy, $notes) {
            $oldOrder = $db->fetch("SELECT status FROM unified_orders WHERE id = ?", [$orderId]);
            if (!$oldOrder) {
                throw new \Exception('Order not found');
            }

            $oldStatus = $oldOrder['status'];
            
            if ($oldStatus === $newStatus) {
                return true;
            }

            $updateData = ['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')];
            
            // Set timestamps based on status
            if ($newStatus === 'delivered') {
                $updateData['delivered_at'] = date('Y-m-d H:i:s');
            } elseif ($newStatus === 'cancelled') {
                $updateData['cancelled_at'] = date('Y-m-d H:i:s');
            }

            $db->update('unified_orders', $updateData, 'id = ?', [$orderId]);

            // Log status change
            $db->insert('unified_order_status_log', [
                'order_id' => $orderId,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'changed_by' => $changedBy,
                'notes' => $notes,
                'created_at' => date('Y-m-d H:i:s')
            ]);

            // If delivered, update delivery record
            if ($newStatus === 'delivered') {
                $db->update('unified_deliveries', [
                    'status' => 'delivered',
                    'delivered_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'order_id = ?', [$orderId]);
            }

            return true;
        });
    }

    public function updatePaymentStatus(int $orderId, string $paymentStatus, string $transactionId = ''): bool
    {
        $validStatuses = ['pending', 'paid', 'failed', 'refunded', 'partial'];
        
        if (!in_array($paymentStatus, $validStatuses, true)) {
            return false;
        }

        return $this->db->transaction(function ($db) use ($orderId, $paymentStatus, $transactionId) {
            $updateData = [
                'payment_status' => $paymentStatus,
                'updated_at' => date('Y-m-d H:i:s')
            ];

            if ($paymentStatus === 'paid') {
                $updateData['paid_at'] = date('Y-m-d H:i:s');
            }

            $db->update('unified_orders', $updateData, 'id = ?', [$orderId]);

            // Update payment record if transaction ID provided
            if ($transactionId) {
                $db->update('unified_payments', [
                    'status' => $paymentStatus,
                    'transaction_id' => $transactionId,
                    'paid_at' => $paymentStatus === 'paid' ? date('Y-m-d H:i:s') : null,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'order_id = ? AND transaction_id = ?', [$orderId, $transactionId]);
            }

            return true;
        });
    }

    public function assignDelivery(int $orderId, int $deliveryBoyId, string $notes = ''): bool
    {
        return $this->db->transaction(function ($db) use ($orderId, $deliveryBoyId, $notes) {
            // Check if delivery already exists
            $existing = $db->fetch("SELECT id FROM unified_deliveries WHERE order_id = ?", [$orderId]);
            
            if ($existing) {
                $db->update('unified_deliveries', [
                    'delivery_boy_id' => $deliveryBoyId,
                    'status' => 'assigned',
                    'assigned_at' => date('Y-m-d H:i:s'),
                    'notes' => $notes,
                    'updated_at' => date('Y-m-d H:i:s')
                ], 'order_id = ?', [$orderId]);
            } else {
                $order = $db->fetch("SELECT * FROM unified_orders WHERE id = ?", [$orderId]);
                
                $db->insert('unified_deliveries', [
                    'order_id' => $orderId,
                    'delivery_boy_id' => $deliveryBoyId,
                    'delivery_address' => $order['delivery_address'],
                    'delivery_latitude' => $order['delivery_latitude'],
                    'delivery_longitude' => $order['delivery_longitude'],
                    'delivery_instructions' => $order['delivery_instructions'],
                    'status' => 'assigned',
                    'assigned_at' => date('Y-m-d H:i:s'),
                    'notes' => $notes,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }

            // Update order status
            $db->update('unified_orders', [
                'status' => 'ready_for_pickup',
                'updated_at' => date('Y-m-d H:i:s')
            ], 'id = ?', [$orderId]);

            // Log status change
            $db->insert('unified_order_status_log', [
                'order_id' => $orderId,
                'old_status' => 'confirmed',
                'new_status' => 'ready_for_pickup',
                'changed_by' => $deliveryBoyId,
                'notes' => 'Assigned to delivery boy',
                'created_at' => date('Y-m-d H:i:s')
            ]);

            return true;
        });
    }

    public function getDeliveryInfo(int $orderId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM unified_deliveries WHERE order_id = ?",
            [$orderId]
        );
    }

    public function getHistory(?int $userId = null, ?string $email = null): array
    {
        $sql = "SELECT * FROM unified_orders WHERE 1=1";
        $params = [];

        if ($userId) {
            $sql .= " AND user_id = ?";
            $params[] = $userId;
        } elseif ($email) {
            $sql .= " AND (guest_email = ? OR customer_email = ?)";
            $params[] = $email;
            $params[] = $email;
        } else {
            return [];
        }

        $sql .= " ORDER BY created_at DESC";

        return $this->db->fetchAll($sql, $params);
    }

    public function getStats(): array
    {
        $stats = [];
        
        $stats['total'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders");
        $stats['pending'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status = 'pending'");
        $stats['confirmed'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status = 'confirmed'");
        $stats['processing'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status IN ('processing', 'packed', 'ready_for_pickup')");
        $stats['out_for_delivery'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status = 'out_for_delivery'");
        $stats['delivered'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status = 'delivered'");
        $stats['cancelled'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE status = 'cancelled'");
        
        $stats['total_revenue'] = (float)$this->db->fetchColumn("SELECT COALESCE(SUM(total_amount), 0) FROM unified_orders WHERE payment_status = 'paid'");
        $stats['today_orders'] = (int)$this->db->fetchColumn("SELECT COUNT(*) FROM unified_orders WHERE DATE(created_at) = CURDATE()");
        $stats['today_revenue'] = (float)$this->db->fetchColumn("SELECT COALESCE(SUM(total_amount), 0) FROM unified_orders WHERE DATE(created_at) = CURDATE() AND payment_status = 'paid'");
        
        return $stats;
    }

    public function getRevenueByPeriod(string $period = 'day', int $days = 30): array
    {
        $dateFormat = match($period) {
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            default => '%Y-%m-%d'
        };

        $interval = match($period) {
            'day' => "INTERVAL {$days} DAY",
            'week' => "INTERVAL {$days} WEEK",
            'month' => "INTERVAL {$days} MONTH",
            default => "INTERVAL {$days} DAY"
        };

        return $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, ?) as period, 
                    COUNT(*) as orders, 
                    COALESCE(SUM(total_amount), 0) as revenue
             FROM unified_orders 
             WHERE created_at >= DATE_SUB(NOW(), {$interval})
             AND payment_status = 'paid'
             GROUP BY period
             ORDER BY period ASC",
            [$dateFormat]
        );
    }

    public function getTopProducts(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT oi.product_id, oi.product_name, 
                    SUM(oi.quantity) as total_quantity,
                    SUM(oi.total) as total_revenue,
                    COUNT(DISTINCT oi.order_id) as order_count
             FROM unified_order_items oi
             JOIN unified_orders o ON oi.order_id = o.id
             WHERE o.payment_status = 'paid'
             GROUP BY oi.product_id, oi.product_name
             ORDER BY total_quantity DESC
             LIMIT ?",
            [$limit]
        );
    }
}