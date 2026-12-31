<?php
/**
 * Delivery Model - Handles delivery operations
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Delivery
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetch(
            "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.total_amount, o.payment_method,
                    u.name as delivery_boy_name, u.phone as delivery_boy_phone
             FROM unified_deliveries d
             JOIN unified_orders o ON d.order_id = o.id
             LEFT JOIN users u ON d.delivery_boy_id = u.id
             WHERE d.id = ?",
            [$id]
        );
    }

    public function getByOrder(int $orderId): ?array
    {
        return $this->db->fetch(
            "SELECT d.*, u.name as delivery_boy_name, u.phone as delivery_boy_phone
             FROM unified_deliveries d
             LEFT JOIN users u ON d.delivery_boy_id = u.id
             WHERE d.order_id = ?",
            [$orderId]
        );
    }

    public function getAssignedTo(int $deliveryBoyId, string $status = ''): array
    {
        $where = ["delivery_boy_id = ?"];
        $params = [$deliveryBoyId];

        if ($status) {
            $where[] = "status = ?";
            $params[] = $status;
        }

        return $this->db->fetchAll(
            "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.delivery_address, o.total_amount
             FROM unified_deliveries d
             JOIN unified_orders o ON d.order_id = o.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY d.assigned_at DESC",
            $params
        );
    }

    public function getAll(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = "d.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['delivery_boy_id'])) {
            $where[] = "d.delivery_boy_id = ?";
            $params[] = $filters['delivery_boy_id'];
        }

        if (!empty($filters['date_from'])) {
            $where[] = "DATE(d.assigned_at) >= ?";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[] = "DATE(d.assigned_at) <= ?";
            $params[] = $filters['date_to'];
        }

        $whereClause = implode(' AND ', $where);

        $total = (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM unified_deliveries d WHERE {$whereClause}",
            $params
        );

        $offset = ($page - 1) * $perPage;

        $deliveries = $this->db->fetchAll(
            "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.delivery_address, o.total_amount,
                    u.name as delivery_boy_name, u.phone as delivery_boy_phone
             FROM unified_deliveries d
             JOIN unified_orders o ON d.order_id = o.id
             LEFT JOIN users u ON d.delivery_boy_id = u.id
             WHERE {$whereClause}
             ORDER BY d.assigned_at DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'data' => $deliveries,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int)ceil($total / $perPage)
            ]
        ];
    }

    public function updateStatus(int $deliveryId, string $status, ?string $notes = null): bool
    {
        $validStatuses = ['assigned', 'picked_up', 'out_for_delivery', 'delivered', 'failed', 'returned'];
        
        if (!in_array($status, $validStatuses, true)) {
            return false;
        }

        $updateData = [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s')
        ];

        if ($notes) {
            $updateData['notes'] = $notes;
        }

        if ($status === 'picked_up') {
            $updateData['picked_up_at'] = date('Y-m-d H:i:s');
        } elseif ($status === 'out_for_delivery') {
            $updateData['out_for_delivery_at'] = date('Y-m-d H:i:s');
        } elseif ($status === 'delivered') {
            $updateData['delivered_at'] = date('Y-m-d H:i:s');
        } elseif ($status === 'failed') {
            $updateData['failed_at'] = date('Y-m-d H:i:s');
        }

        return $this->db->update('unified_deliveries', $updateData, 'id = ?', [$deliveryId]) > 0;
    }

    public function addTracking(int $deliveryId, float $latitude, float $longitude, string $status = '', string $notes = ''): int
    {
        return $this->db->insert('unified_delivery_tracking', [
            'delivery_id' => $deliveryId,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'status' => $status,
            'notes' => $notes,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    public function getTracking(int $deliveryId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_delivery_tracking WHERE delivery_id = ? ORDER BY created_at ASC",
            [$deliveryId]
        );
    }

    public function getDeliveryBoyStats(int $deliveryBoyId, string $dateFrom = '', string $dateTo = ''): array
    {
        $where = ["delivery_boy_id = ?"];
        $params = [$deliveryBoyId];

        if ($dateFrom) {
            $where[] = "DATE(assigned_at) >= ?";
            $params[] = $dateFrom;
        }

        if ($dateTo) {
            $where[] = "DATE(assigned_at) <= ?";
            $params[] = $dateTo;
        }

        $whereClause = implode(' AND ', $where);

        $stats = [];
        $stats['total'] = (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM unified_deliveries WHERE {$whereClause}",
            $params
        );

        foreach (['assigned', 'picked_up', 'out_for_delivery', 'delivered', 'failed', 'returned'] as $status) {
            $stats[$status] = (int)$this->db->fetchColumn(
                "SELECT COUNT(*) FROM unified_deliveries WHERE {$whereClause} AND status = ?",
                array_merge($params, [$status])
            );
        }

        $stats['on_time_rate'] = $stats['total'] > 0 
            ? round(($stats['delivered'] / $stats['total']) * 100, 2) 
            : 0;

        return $stats;
    }

    public function getAvailableDeliveryBoys(): array
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.name, u.phone, u.email,
                    (SELECT COUNT(*) FROM unified_deliveries d 
                     WHERE d.delivery_boy_id = u.id 
                     AND d.status IN ('assigned', 'picked_up', 'out_for_delivery')) as active_deliveries
             FROM users u
             WHERE u.role = 'delivery_boy' AND u.is_active = 1
             ORDER BY active_deliveries ASC, u.name ASC"
        );
    }

    public function autoAssign(int $orderId): ?int
    {
        $boys = $this->getAvailableDeliveryBoys();
        
        if (empty($boys)) {
            return null;
        }

        // Assign to the boy with least active deliveries
        $selectedBoy = $boys[0];
        
        $this->db->update('unified_deliveries', [
            'delivery_boy_id' => $selectedBoy['id'],
            'status' => 'assigned',
            'assigned_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ], 'order_id = ?', [$orderId]);

        return $selectedBoy['id'];
    }
}