<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Purchase Order, Line Items & Approval Workflow Model
 */
class PurchaseOrder extends BaseModel
{
    protected string $table = 'purchase_orders';

    public const VALID_STATUSES = [
        'draft',
        'submitted',
        'pending_approval',
        'approved',
        'accepted',
        'confirmed',
        'processing',
        'partially_shipped',
        'partially_fulfilled',
        'shipped',
        'dispatched',
        'delivered',
        'completed',
        'rejected',
        'cancelled',
        'on_hold',
        'disputed',
        'returned',
    ];

    public const STATUS_TRANSITIONS = [
        'draft' => ['submitted', 'pending_approval', 'cancelled'],
        'submitted' => ['accepted', 'approved', 'rejected', 'cancelled', 'on_hold'],
        'pending_approval' => ['approved', 'accepted', 'rejected', 'cancelled'],
        'approved' => ['accepted', 'processing', 'cancelled', 'on_hold'],
        'accepted' => ['processing', 'dispatched', 'partially_fulfilled', 'cancelled', 'on_hold'],
        'confirmed' => ['processing', 'dispatched', 'cancelled'],
        'processing' => ['dispatched', 'shipped', 'partially_shipped', 'partially_fulfilled', 'cancelled', 'on_hold'],
        'partially_shipped' => ['dispatched', 'shipped', 'delivered', 'partially_fulfilled'],
        'partially_fulfilled' => ['dispatched', 'delivered', 'completed', 'disputed'],
        'shipped' => ['delivered', 'disputed', 'returned'],
        'dispatched' => ['delivered', 'disputed', 'returned'],
        'delivered' => ['completed', 'disputed', 'returned'],
        'on_hold' => ['submitted', 'accepted', 'processing', 'cancelled'],
        'disputed' => ['completed', 'returned', 'cancelled'],
        'completed' => ['returned'],
        'rejected' => [],
        'cancelled' => [],
        'returned' => [],
    ];

    public function generateNumber(): string
    {
        return 'PO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createWithItems(array $poData, array $items): int
    {
        if (empty($poData['po_number'])) {
            $poData['po_number'] = $this->generateNumber();
        }
        if (empty($poData['status'])) {
            $poData['status'] = 'submitted';
        }

        $poId = $this->create($poData);

        if ($items !== []) {
            $stmt = $this->db->prepare(
                'INSERT INTO purchase_order_items
                    (purchase_order_id, product_id, variant_id, sku, product_name, hsn_code, qty, unit_price, gst_rate, gst_amount, line_total)
                 VALUES
                    (:po_id, :product_id, :variant_id, :sku, :product_name, :hsn_code, :qty, :unit_price, :gst_rate, :gst_amount, :line_total)'
            );
            foreach ($items as $item) {
                $stmt->execute([
                    ':po_id' => $poId,
                    ':product_id' => (int) $item['product_id'],
                    ':variant_id' => isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                    ':sku' => (string) $item['sku'],
                    ':product_name' => (string) $item['product_name'],
                    ':hsn_code' => $item['hsn_code'] ?? null,
                    ':qty' => (int) $item['qty'],
                    ':unit_price' => (float) $item['unit_price'],
                    ':gst_rate' => (float) ($item['gst_rate'] ?? 0),
                    ':gst_amount' => (float) ($item['gst_amount'] ?? 0),
                    ':line_total' => (float) $item['line_total'],
                ]);
            }
        }

        return $poId;
    }

    public function findWithDetails(int $poId): ?array
    {
        $sql = 'SELECT po.*,
                       bb.trade_name AS buyer_name, bb.legal_name AS buyer_legal_name, bb.gstin AS buyer_gstin,
                       sb.trade_name AS seller_name, sb.legal_name AS seller_legal_name, sb.gstin AS seller_gstin
                FROM purchase_orders po
                INNER JOIN business_profiles bb ON bb.id = po.buyer_business_id
                INNER JOIN business_profiles sb ON sb.id = po.seller_business_id
                WHERE po.id = :id AND po.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $poId]);
        $po = $stmt->fetch();
        if ($po === false) {
            return null;
        }

        $po['items'] = $this->getItems($poId);
        $po['approvals'] = $this->getApprovals($poId);
        return $po;
    }

    public function getItems(int $poId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM purchase_order_items WHERE purchase_order_id = :po_id ORDER BY id ASC'
        );
        $stmt->execute([':po_id' => $poId]);
        return $stmt->fetchAll();
    }

    public function getApprovals(int $poId): array
    {
        $stmt = $this->db->prepare(
            'SELECT pa.*, u.full_name AS approver_name, u.email AS approver_email
             FROM purchase_approvals pa
             INNER JOIN users u ON u.id = pa.approver_user_id
             WHERE pa.purchase_order_id = :po_id
             ORDER BY pa.id DESC'
        );
        $stmt->execute([':po_id' => $poId]);
        return $stmt->fetchAll();
    }

    public function recordApproval(
        int $poId,
        int $approverUserId,
        string $decision,
        ?string $comments = null,
        int $level = 1
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO purchase_approvals
                (purchase_order_id, approver_user_id, approval_level, status, comments, acted_at, created_at)
             VALUES
                (:po_id, :uid, :lvl, :status, :comments, NOW(), NOW())'
        );
        $stmt->execute([
            ':po_id' => $poId,
            ':uid' => $approverUserId,
            ':lvl' => $level,
            ':status' => $decision,
            ':comments' => $comments,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function canTransition(string $fromStatus, string $toStatus): bool
    {
        if (!in_array($toStatus, self::VALID_STATUSES, true)) {
            return false;
        }
        $allowed = self::STATUS_TRANSITIONS[$fromStatus] ?? [];
        return in_array($toStatus, $allowed, true);
    }

    public function transitionStatus(int $poId, string $newStatus): bool
    {
        $po = $this->findById($poId);
        if ($po === null) {
            throw new RuntimeException('Purchase order not found.');
        }

        $current = (string) $po['status'];
        if ($current === $newStatus) {
            return true;
        }

        if (!$this->canTransition($current, $newStatus)) {
            throw new RuntimeException("Invalid PO status transition from '{$current}' to '{$newStatus}'.");
        }

        return $this->update($poId, ['status' => $newStatus]);
    }

    public function listForBusiness(
        ?int $businessId = null,
        string $role = 'buyer',
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['po.deleted_at IS NULL'];
        $params = [];

        if ($businessId !== null) {
            if ($role === 'seller') {
                $where[] = 'po.seller_business_id = :bid';
            } elseif ($role === 'all') {
                $where[] = '(po.buyer_business_id = :bid1 OR po.seller_business_id = :bid2)';
                $params[':bid1'] = $businessId;
                $params[':bid2'] = $businessId;
            } else {
                $where[] = 'po.buyer_business_id = :bid';
            }
            if ($role !== 'all') {
                $params[':bid'] = $businessId;
            }
        }

        if ($status !== null && $status !== '') {
            $where[] = 'po.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM purchase_orders po {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT po.*,
                       bb.trade_name AS buyer_name,
                       sb.trade_name AS seller_name,
                       (SELECT COUNT(*) FROM purchase_order_items poi WHERE poi.purchase_order_id = po.id) AS items_count
                FROM purchase_orders po
                INNER JOIN business_profiles bb ON bb.id = po.buyer_business_id
                INNER JOIN business_profiles sb ON sb.id = po.seller_business_id
                {$whereSql}
                ORDER BY po.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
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
}
