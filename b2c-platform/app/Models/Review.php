<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Product Reviews & Verified-Purchase Rating Aggregation Model
 */
class Review extends BaseModel
{
    protected string $table = 'reviews';

    public function listByProduct(int $productId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, c.full_name AS customer_name
             FROM reviews r
             INNER JOIN customers c ON c.id = r.customer_id
             WHERE r.product_id = :pid AND r.is_approved = 1 AND r.deleted_at IS NULL
             ORDER BY r.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':pid', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getProductRatingSummary(int $productId): array
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS review_count, COALESCE(ROUND(AVG(rating), 2), 0) AS avg_rating
             FROM reviews
             WHERE product_id = :pid AND is_approved = 1 AND deleted_at IS NULL'
        );
        $stmt->execute([':pid' => $productId]);
        $row = $stmt->fetch();
        return [
            'product_id' => $productId,
            'review_count' => (int) ($row['review_count'] ?? 0),
            'avg_rating' => (float) ($row['avg_rating'] ?? 0),
        ];
    }

    public function hasVerifiedPurchase(int $customerId, int $productId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT o.id
             FROM orders o
             INNER JOIN order_items oi ON oi.order_id = o.id
             WHERE o.customer_id = :cid
               AND oi.product_id = :pid
               AND o.status IN ('delivered', 'confirmed', 'placed', 'out_for_delivery')
               AND o.deleted_at IS NULL
             ORDER BY o.id DESC
             LIMIT 1"
        );
        $stmt->execute([':cid' => $customerId, ':pid' => $productId]);
        $orderId = $stmt->fetchColumn();
        return $orderId !== false ? (int) $orderId : null;
    }

    public function createReview(array $data): int
    {
        return $this->create([
            'product_id' => (int) $data['product_id'],
            'customer_id' => (int) $data['customer_id'],
            'order_id' => isset($data['order_id']) ? (int) $data['order_id'] : null,
            'rating' => max(1, min(5, (int) $data['rating'])),
            'title' => $data['title'] ?? null,
            'comment' => $data['comment'] ?? null,
            'is_approved' => (int) ($data['is_approved'] ?? 1),
        ]);
    }
}
