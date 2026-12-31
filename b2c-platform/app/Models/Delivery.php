<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;
use RuntimeException;

/**
 * B2C Delivery Assignments, Tracking Events & 10-Step Seller Order Lifecycle Model
 */
class Delivery extends BaseModel
{
    protected string $table = 'delivery_assignments';
    protected bool $softDelete = false;

    public const LIFECYCLE_STEPS = [
        'placed',
        'confirmed',
        'accepted',
        'packing',
        'ready_for_pickup',
        'picked_up',
        'dispatched',
        'out_for_delivery',
        'delivered',
        'cancelled',
        'returned',
        'refunded',
    ];

    public const TRANSITIONS = [
        'placed' => ['confirmed', 'accepted', 'cancelled'],
        'confirmed' => ['accepted', 'packing', 'cancelled'],
        'accepted' => ['packing', 'ready_for_pickup', 'cancelled'],
        'packing' => ['ready_for_pickup', 'dispatched', 'cancelled'],
        'ready_for_pickup' => ['picked_up', 'dispatched', 'out_for_delivery', 'cancelled'],
        'picked_up' => ['dispatched', 'out_for_delivery', 'delivered'],
        'dispatched' => ['out_for_delivery', 'delivered', 'returned'],
        'out_for_delivery' => ['delivered', 'returned'],
        'delivered' => ['returned', 'refunded'],
        'returned' => ['refunded'],
        'cancelled' => ['refunded'],
        'refunded' => [],
    ];

    public function getSellerOrder(int $sellerOrderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT so.*, o.order_number, o.customer_id, o.shipping_snapshot_json,
                    sh.name AS shop_name, sel.business_name AS seller_name
             FROM seller_orders so
             INNER JOIN orders o ON o.id = so.order_id
             INNER JOIN shops sh ON sh.id = so.shop_id
             INNER JOIN sellers sel ON sel.id = so.seller_id
             WHERE so.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $sellerOrderId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function listSellerOrders(?int $sellerId = null, ?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        if ($sellerId !== null) {
            $where[] = 'so.seller_id = :sid';
            $params[':sid'] = $sellerId;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'so.status = :status';
            $params[':status'] = $status;
        }
        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM seller_orders so {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT so.*, o.order_number, o.payment_method, o.payment_status,
                    sh.name AS shop_name, c.full_name AS customer_name, c.phone AS customer_phone
             FROM seller_orders so
             INNER JOIN orders o ON o.id = so.order_id
             INNER JOIN shops sh ON sh.id = so.shop_id
             INNER JOIN customers c ON c.id = o.customer_id
             {$whereSql}
             ORDER BY so.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function canTransition(string $fromStatus, string $toStatus): bool
    {
        if (!in_array($toStatus, self::LIFECYCLE_STEPS, true)) {
            return false;
        }
        return in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true);
    }

    public function updateSellerOrderStatus(
        int $sellerOrderId,
        string $newStatus,
        ?string $message = null,
        ?string $locationLabel = null
    ): array {
        $so = $this->getSellerOrder($sellerOrderId);
        if ($so === null) {
            throw new RuntimeException('Seller order not found.');
        }

        $current = (string) $so['status'];
        if ($current !== $newStatus && !$this->canTransition($current, $newStatus)) {
            throw new RuntimeException("Invalid status transition from '{$current}' to '{$newStatus}'.");
        }

        $this->db->prepare('UPDATE seller_orders SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute([':status' => $newStatus, ':id' => $sellerOrderId]);

        $this->syncParentOrderStatus((int) $so['order_id']);

        $assignment = $this->getAssignmentBySellerOrder($sellerOrderId);
        if ($assignment !== null) {
            $daStatus = match ($newStatus) {
                'picked_up', 'dispatched' => 'picked_up',
                'out_for_delivery' => 'out_for_delivery',
                'delivered' => 'delivered',
                'cancelled' => 'failed',
                default => null,
            };
            if ($daStatus !== null) {
                $this->db->prepare(
                    'UPDATE delivery_assignments
                     SET status = :status, delivered_at = CASE WHEN :chk = "delivered" THEN NOW() ELSE delivered_at END
                     WHERE id = :id'
                )->execute([':status' => $daStatus, ':chk' => $daStatus, ':id' => (int) $assignment['id']]);
            }

            $this->addTrackingEvent(
                (int) $assignment['id'],
                strtoupper($newStatus),
                $message ?? ("Order status updated to " . str_replace('_', ' ', $newStatus)),
                $locationLabel ?? (string) ($so['shop_name'] ?? 'Gajendragad')
            );
        }

        return $this->getSellerOrder($sellerOrderId) ?? [];
    }

    public function assignRider(
        int $sellerOrderId,
        string $riderName,
        string $riderPhone,
        string $vehicleType = 'two_wheeler',
        ?string $locationLabel = null
    ): int {
        $existing = $this->getAssignmentBySellerOrder($sellerOrderId);
        if ($existing !== null) {
            $this->db->prepare(
                'UPDATE delivery_assignments
                 SET rider_name = :rname, rider_phone = :rphone, vehicle_type = :vtype, status = "assigned"
                 WHERE id = :id'
            )->execute([
                ':rname' => $riderName,
                ':rphone' => $riderPhone,
                ':vtype' => $vehicleType,
                ':id' => (int) $existing['id'],
            ]);
            $assignmentId = (int) $existing['id'];
        } else {
            $assignmentId = $this->create([
                'seller_order_id' => $sellerOrderId,
                'rider_name' => $riderName,
                'rider_phone' => $riderPhone,
                'vehicle_type' => $vehicleType,
                'status' => 'assigned',
            ]);
        }

        $this->addTrackingEvent(
            $assignmentId,
            'RIDER_ASSIGNED',
            "Delivery partner {$riderName} ({$vehicleType}) assigned",
            $locationLabel ?? 'Gajendragad Hub'
        );

        return $assignmentId;
    }

    public function getAssignmentBySellerOrder(int $sellerOrderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM delivery_assignments WHERE seller_order_id = :soid ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':soid' => $sellerOrderId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function addTrackingEvent(
        int $assignmentId,
        string $statusCode,
        string $message,
        ?string $locationLabel = null
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO delivery_tracking (delivery_assignment_id, status_code, message, location_label, created_at)
             VALUES (:da_id, :code, :msg, :loc, NOW())'
        );
        $stmt->execute([
            ':da_id' => $assignmentId,
            ':code' => $statusCode,
            ':msg' => $message,
            ':loc' => $locationLabel,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function getTrackingForOrder(int $orderId): array
    {
        $subStmt = $this->db->prepare(
            'SELECT so.id AS seller_order_id, so.seller_order_number, so.status AS seller_order_status,
                    sh.name AS shop_name,
                    da.id AS assignment_id, da.rider_name, da.rider_phone, da.vehicle_type,
                    da.status AS assignment_status, da.assigned_at, da.delivered_at
             FROM seller_orders so
             INNER JOIN shops sh ON sh.id = so.shop_id
             LEFT JOIN delivery_assignments da ON da.seller_order_id = so.id
             WHERE so.order_id = :oid
             ORDER BY so.id ASC'
        );
        $subStmt->execute([':oid' => $orderId]);
        $rows = $subStmt->fetchAll();

        $evtStmt = $this->db->prepare(
            'SELECT * FROM delivery_tracking WHERE delivery_assignment_id = :da_id ORDER BY id ASC'
        );
        foreach ($rows as &$row) {
            $row['events'] = [];
            if (!empty($row['assignment_id'])) {
                $evtStmt->execute([':da_id' => (int) $row['assignment_id']]);
                $row['events'] = $evtStmt->fetchAll();
            }
        }
        unset($row);

        return $rows;
    }

    private function syncParentOrderStatus(int $orderId): void
    {
        $stmt = $this->db->prepare('SELECT status FROM seller_orders WHERE order_id = :oid');
        $stmt->execute([':oid' => $orderId]);
        $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($statuses === []) {
            return;
        }

        $unique = array_values(array_unique($statuses));
        $parentStatus = $unique[0];
        if (count($unique) > 1) {
            if (in_array('out_for_delivery', $unique, true)) {
                $parentStatus = 'out_for_delivery';
            } elseif (in_array('dispatched', $unique, true)) {
                $parentStatus = 'dispatched';
            } elseif (in_array('packing', $unique, true)) {
                $parentStatus = 'packing';
            } else {
                $parentStatus = 'confirmed';
            }
        }

        $this->db->prepare('UPDATE orders SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute([':status' => $parentStatus, ':id' => $orderId]);
    }
}
