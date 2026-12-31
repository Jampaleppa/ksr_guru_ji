<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Seller Quotation & Line Items Model
 */
class Quotation extends BaseModel
{
    protected string $table = 'quotations';

    public function generateNumber(): string
    {
        return 'QUO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createWithItems(array $quotationData, array $items): int
    {
        if (empty($quotationData['quotation_number'])) {
            $quotationData['quotation_number'] = $this->generateNumber();
        }

        $quotationId = $this->create($quotationData);

        if ($items !== []) {
            $stmt = $this->db->prepare(
                'INSERT INTO quotation_items
                    (quotation_id, rfq_item_id, product_id, item_name, qty, unit_price, gst_rate, gst_amount, line_total, lead_time_days)
                 VALUES
                    (:quotation_id, :rfq_item_id, :product_id, :item_name, :qty, :unit_price, :gst_rate, :gst_amount, :line_total, :lead_time_days)'
            );
            foreach ($items as $item) {
                $qty = (int) $item['qty'];
                $unitPrice = (float) $item['unit_price'];
                $gstRate = (float) ($item['gst_rate'] ?? 0);
                $subtotal = round($qty * $unitPrice, 2);
                $gstAmount = isset($item['gst_amount']) ? (float) $item['gst_amount'] : round($subtotal * ($gstRate / 100), 2);
                $lineTotal = isset($item['line_total']) ? (float) $item['line_total'] : round($subtotal + $gstAmount, 2);

                $stmt->execute([
                    ':quotation_id' => $quotationId,
                    ':rfq_item_id' => isset($item['rfq_item_id']) ? (int) $item['rfq_item_id'] : null,
                    ':product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                    ':item_name' => (string) $item['item_name'],
                    ':qty' => $qty,
                    ':unit_price' => $unitPrice,
                    ':gst_rate' => $gstRate,
                    ':gst_amount' => $gstAmount,
                    ':line_total' => $lineTotal,
                    ':lead_time_days' => (int) ($item['lead_time_days'] ?? 2),
                ]);
            }
        }

        return $quotationId;
    }

    public function findWithDetails(int $quotationId): ?array
    {
        $sql = 'SELECT q.*,
                       sb.trade_name AS seller_name, sb.legal_name AS seller_legal_name, sb.gstin AS seller_gstin,
                       bb.trade_name AS buyer_name, bb.legal_name AS buyer_legal_name, bb.gstin AS buyer_gstin
                FROM quotations q
                INNER JOIN business_profiles sb ON sb.id = q.seller_business_id
                INNER JOIN business_profiles bb ON bb.id = q.buyer_business_id
                WHERE q.id = :id AND q.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $quotationId]);
        $quotation = $stmt->fetch();
        if ($quotation === false) {
            return null;
        }

        $quotation['items'] = $this->getItems($quotationId);
        return $quotation;
    }

    public function getItems(int $quotationId): array
    {
        $stmt = $this->db->prepare(
            'SELECT qi.*, p.sku AS product_sku, p.hsn_code
             FROM quotation_items qi
             LEFT JOIN products p ON p.id = qi.product_id
             WHERE qi.quotation_id = :qid
             ORDER BY qi.id ASC'
        );
        $stmt->execute([':qid' => $quotationId]);
        return $stmt->fetchAll();
    }

    public function getByRfq(int $rfqId): array
    {
        $stmt = $this->db->prepare(
            'SELECT q.*, bp.trade_name AS seller_name
             FROM quotations q
             INNER JOIN business_profiles bp ON bp.id = q.seller_business_id
             WHERE q.rfq_id = :rfq_id AND q.deleted_at IS NULL
             ORDER BY q.total_amount ASC'
        );
        $stmt->execute([':rfq_id' => $rfqId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['items'] = $this->getItems((int) $row['id']);
        }
        unset($row);
        return $rows;
    }

    public function markAccepted(int $quotationId): bool
    {
        return $this->update($quotationId, ['status' => 'accepted']);
    }

    public function rejectOtherQuotesForRfq(int $rfqId, int $acceptedQuotationId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE quotations
             SET status = 'rejected', updated_at = NOW()
             WHERE rfq_id = :rfq_id AND id <> :qid AND status IN ('draft', 'submitted') AND deleted_at IS NULL"
        );
        return $stmt->execute([
            ':rfq_id' => $rfqId,
            ':qid' => $acceptedQuotationId,
        ]);
    }
}
