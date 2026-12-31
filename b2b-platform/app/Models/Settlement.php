<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Seller Settlements & Payout Release Model
 */
class Settlement extends BaseModel
{
    protected string $table = 'seller_settlements';
    protected bool $softDelete = false;

    public function generateNumber(): string
    {
        return 'STL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function listSettlements(
        ?int $sellerBusinessId = null,
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];

        if ($sellerBusinessId !== null) {
            $where[] = 'ss.seller_business_id = :sid';
            $params[':sid'] = $sellerBusinessId;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'ss.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM seller_settlements ss {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT ss.*, po.po_number, sb.trade_name AS seller_name, sb.legal_name AS seller_legal_name
                FROM seller_settlements ss
                INNER JOIN purchase_orders po ON po.id = ss.purchase_order_id
                INNER JOIN business_profiles sb ON sb.id = ss.seller_business_id
                {$whereSql}
                ORDER BY ss.id DESC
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

    public function createSettlement(array $data): int
    {
        $gross = round((float) $data['gross_amount'], 2);
        $platformFee = round((float) ($data['platform_fee'] ?? round($gross * 0.01, 2)), 2);
        $tds = round((float) ($data['tds_amount'] ?? round($gross * 0.001, 2)), 2);
        $netPayout = isset($data['net_payout'])
            ? round((float) $data['net_payout'], 2)
            : round(max(0.0, $gross - $platformFee - $tds), 2);

        return $this->create([
            'settlement_number' => $data['settlement_number'] ?? $this->generateNumber(),
            'seller_business_id' => (int) $data['seller_business_id'],
            'purchase_order_id' => (int) $data['purchase_order_id'],
            'gross_amount' => $gross,
            'platform_fee' => $platformFee,
            'tds_amount' => $tds,
            'net_payout' => $netPayout,
            'utr_number' => $data['utr_number'] ?? null,
            'status' => $data['status'] ?? 'pending',
        ]);
    }

    public function releaseSettlement(int $settlementId, int $adminUserId, string $referenceNumber): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE seller_settlements
             SET status = 'paid',
                 utr_number = :utr,
                 settled_at = NOW()
             WHERE id = :id AND status IN ('pending', 'scheduled')"
        );
        return $stmt->execute([
            ':utr' => trim($referenceNumber),
            ':id' => $settlementId,
        ]) && $stmt->rowCount() > 0;
    }
}
