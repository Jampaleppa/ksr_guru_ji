<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * GST Tax Invoice & Invoice Items Model
 */
class Invoice extends BaseModel
{
    protected string $table = 'invoices';

    public function generateNumber(): string
    {
        return 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function findByPurchaseOrder(int $poId): ?array
    {
        $row = $this->findOneBy(['purchase_order_id' => $poId]);
        if ($row === null) {
            return null;
        }
        $row['items'] = $this->getItems((int) $row['id']);
        return $row;
    }

    public function createWithItems(array $invoiceData, array $items): int
    {
        if (empty($invoiceData['invoice_number'])) {
            $invoiceData['invoice_number'] = $this->generateNumber();
        }
        if (empty($invoiceData['invoice_date'])) {
            $invoiceData['invoice_date'] = date('Y-m-d');
        }

        $invoiceId = $this->create($invoiceData);

        if ($items !== []) {
            $stmt = $this->db->prepare(
                'INSERT INTO invoice_items
                    (invoice_id, product_id, description, hsn_code, qty, unit_price, gst_rate, tax_amount, line_total)
                 VALUES
                    (:invoice_id, :product_id, :description, :hsn_code, :qty, :unit_price, :gst_rate, :tax_amount, :line_total)'
            );
            foreach ($items as $item) {
                $stmt->execute([
                    ':invoice_id' => $invoiceId,
                    ':product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                    ':description' => (string) $item['description'],
                    ':hsn_code' => $item['hsn_code'] ?? null,
                    ':qty' => (int) $item['qty'],
                    ':unit_price' => (float) $item['unit_price'],
                    ':gst_rate' => (float) ($item['gst_rate'] ?? 0),
                    ':tax_amount' => (float) ($item['tax_amount'] ?? 0),
                    ':line_total' => (float) $item['line_total'],
                ]);
            }
        }

        return $invoiceId;
    }

    public function findWithDetails(int $invoiceId): ?array
    {
        $sql = 'SELECT i.*,
                       po.po_number,
                       sb.trade_name AS seller_name, sb.legal_name AS seller_legal_name, sb.gstin AS seller_gstin,
                       bb.trade_name AS buyer_name, bb.legal_name AS buyer_legal_name, bb.gstin AS buyer_gstin
                FROM invoices i
                INNER JOIN purchase_orders po ON po.id = i.purchase_order_id
                INNER JOIN business_profiles sb ON sb.id = i.seller_business_id
                INNER JOIN business_profiles bb ON bb.id = i.buyer_business_id
                WHERE i.id = :id AND i.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $invoiceId]);
        $inv = $stmt->fetch();
        if ($inv === false) {
            return null;
        }

        $inv['items'] = $this->getItems($invoiceId);
        return $inv;
    }

    public function getItems(int $invoiceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM invoice_items WHERE invoice_id = :inv_id ORDER BY id ASC'
        );
        $stmt->execute([':inv_id' => $invoiceId]);
        return $stmt->fetchAll();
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

        $where = ['i.deleted_at IS NULL'];
        $params = [];

        if ($businessId !== null) {
            if ($role === 'seller') {
                $where[] = 'i.seller_business_id = :bid';
            } elseif ($role === 'all') {
                $where[] = '(i.buyer_business_id = :bid1 OR i.seller_business_id = :bid2)';
                $params[':bid1'] = $businessId;
                $params[':bid2'] = $businessId;
            } else {
                $where[] = 'i.buyer_business_id = :bid';
            }
            if ($role !== 'all') {
                $params[':bid'] = $businessId;
            }
        }

        if ($status !== null && $status !== '') {
            $where[] = 'i.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM invoices i {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT i.*, po.po_number,
                       sb.trade_name AS seller_name,
                       bb.trade_name AS buyer_name
                FROM invoices i
                INNER JOIN purchase_orders po ON po.id = i.purchase_order_id
                INNER JOIN business_profiles sb ON sb.id = i.seller_business_id
                INNER JOIN business_profiles bb ON bb.id = i.buyer_business_id
                {$whereSql}
                ORDER BY i.id DESC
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
