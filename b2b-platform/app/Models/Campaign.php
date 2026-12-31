<?php
declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;
use PDO;

/**
 * B2B Sponsored Campaigns & Advertising Metrics Model
 */
class Campaign extends BaseModel
{
    protected string $table = 'sponsored_campaigns';

    public const METRIC_COLUMNS = [
        'impression' => 'impressions',
        'impressions' => 'impressions',
        'click' => 'clicks',
        'clicks' => 'clicks',
        'lead' => 'leads',
        'leads' => 'leads',
        'rfq' => 'rfq_count',
        'rfq_count' => 'rfq_count',
        'order' => 'orders_count',
        'orders_count' => 'orders_count',
    ];

    public function createCampaign(array $data): int
    {
        return $this->create([
            'seller_business_id' => (int) $data['seller_business_id'],
            'product_id' => isset($data['product_id']) && $data['product_id'] !== '' ? (int) $data['product_id'] : null,
            'category_id' => isset($data['category_id']) && $data['category_id'] !== '' ? (int) $data['category_id'] : null,
            'campaign_name' => (string) $data['campaign_name'],
            'placement' => (string) ($data['placement'] ?? 'catalogue_top'),
            'budget' => round((float) $data['budget'], 2),
            'spend' => round((float) ($data['spend'] ?? 0.0), 2),
            'start_date' => (string) $data['start_date'],
            'end_date' => (string) $data['end_date'],
            'status' => (string) ($data['status'] ?? 'active'),
        ]);
    }

    public function listForSeller(
        int $sellerBusinessId,
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['sc.deleted_at IS NULL', 'sc.seller_business_id = :sid'];
        $params = [':sid' => $sellerBusinessId];

        if ($status !== null && $status !== '') {
            $where[] = 'sc.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM sponsored_campaigns sc {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT sc.*,
                       p.name AS product_name, p.sku AS product_sku,
                       c.name AS category_name,
                       1 AS is_sponsored
                FROM sponsored_campaigns sc
                LEFT JOIN products p ON p.id = sc.product_id
                LEFT JOIN categories c ON c.id = sc.category_id
                {$whereSql}
                ORDER BY sc.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['is_sponsored'] = true;
            $item['disclosure_label'] = 'Sponsored';
        }
        unset($item);

        return [
            'items' => $items,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function recordMetric(int $campaignId, string $metric, float $spendDelta = 0.0): bool
    {
        $key = strtolower(trim($metric));
        if (!isset(self::METRIC_COLUMNS[$key])) {
            throw new InvalidArgumentException("Unsupported campaign metric: {$metric}");
        }

        $col = self::METRIC_COLUMNS[$key];
        $spendDelta = max(0.0, round($spendDelta, 2));

        $sql = "UPDATE sponsored_campaigns
                SET {$col} = {$col} + 1,
                    spend = LEAST(budget, spend + :spend_delta),
                    updated_at = NOW()
                WHERE id = :id AND deleted_at IS NULL";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':spend_delta' => $spendDelta,
            ':id' => $campaignId,
        ]);
    }

    public function listActiveSponsored(?int $categoryId = null, int $limit = 10): array
    {
        $where = [
            'sc.deleted_at IS NULL',
            "sc.status = 'active'",
            'CURDATE() BETWEEN sc.start_date AND sc.end_date',
            'sc.spend < sc.budget',
            "bp.verification_status = 'approved'",
            "bp.status = 'active'",
        ];
        $params = [];

        if ($categoryId !== null) {
            $where[] = '(sc.category_id = :cid OR p.category_id = :cid2)';
            $params[':cid'] = $categoryId;
            $params[':cid2'] = $categoryId;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $sql = "SELECT sc.*,
                       bp.trade_name AS seller_name,
                       p.name AS product_name, p.sku AS product_sku,
                       c.name AS category_name
                FROM sponsored_campaigns sc
                INNER JOIN business_profiles bp ON bp.id = sc.seller_business_id
                LEFT JOIN products p ON p.id = sc.product_id
                LEFT JOIN categories c ON c.id = sc.category_id
                {$whereSql}
                ORDER BY sc.id DESC
                LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['is_sponsored'] = true;
            $item['disclosure_label'] = 'Sponsored';
        }
        unset($item);

        return $items;
    }
}
