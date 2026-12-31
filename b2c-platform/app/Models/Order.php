<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Parent Orders, Seller-Wise Sub-Orders & Order Items Model
 */
class Order extends BaseModel
{
    protected string $table = 'orders';

    public function generateOrderNumber(): string
    {
        return 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateSellerOrderNumber(): string
    {
        return 'SUB-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function findByIdempotencyKey(string $key): ?array
    {
        return $this->findOneBy(['idempotency_key' => $key]);
    }

    public function createParentOrder(array $orderData): int
    {
        if (empty($orderData['order_number'])) {
            $orderData['order_number'] = $this->generateOrderNumber();
        }
        return $this->create($orderData);
    }

    public function createSellerOrder(array $subData, array $items): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO seller_orders
                (order_id, seller_order_number, seller_id, shop_id, seller_subtotal, platform_fee, delivery_fee, discount_amount, tax_amount, final_payable, status, created_at)
             VALUES
                (:order_id, :sub_num, :seller_id, :shop_id, :subtotal, :platform_fee, :delivery_fee, :discount, :tax, :final_payable, :status, NOW())'
        );
        $stmt->execute([
            ':order_id' => (int) $subData['order_id'],
            ':sub_num' => $subData['seller_order_number'] ?? $this->generateSellerOrderNumber(),
            ':seller_id' => (int) $subData['seller_id'],
            ':shop_id' => (int) $subData['shop_id'],
            ':subtotal' => round((float) $subData['seller_subtotal'], 2),
            ':platform_fee' => round((float) ($subData['platform_fee'] ?? 0), 2),
            ':delivery_fee' => round((float) ($subData['delivery_fee'] ?? 0), 2),
            ':discount' => round((float) ($subData['discount_amount'] ?? 0), 2),
            ':tax' => round((float) ($subData['tax_amount'] ?? 0), 2),
            ':final_payable' => round((float) $subData['final_payable'], 2),
            ':status' => (string) ($subData['status'] ?? 'placed'),
        ]);
        $sellerOrderId = (int) $this->db->lastInsertId();

        if ($items !== []) {
            $itemStmt = $this->db->prepare(
                'INSERT INTO order_items
                    (order_id, seller_order_id, product_id, variant_id, sku, product_name, qty, unit_price, tax_rate, tax_amount, line_total)
                 VALUES
                    (:order_id, :seller_order_id, :product_id, :variant_id, :sku, :product_name, :qty, :unit_price, :tax_rate, :tax_amount, :line_total)'
            );
            foreach ($items as $item) {
                $itemStmt->execute([
                    ':order_id' => (int) $subData['order_id'],
                    ':seller_order_id' => $sellerOrderId,
                    ':product_id' => (int) $item['product_id'],
                    ':variant_id' => isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                    ':sku' => (string) $item['sku'],
                    ':product_name' => (string) $item['product_name'],
                    ':qty' => (int) $item['qty'],
                    ':unit_price' => round((float) $item['unit_price'], 2),
                    ':tax_rate' => round((float) ($item['tax_rate'] ?? 0), 2),
                    ':tax_amount' => round((float) ($item['tax_amount'] ?? 0), 2),
                    ':line_total' => round((float) $item['line_total'], 2),
                ]);
            }
        }

        return $sellerOrderId;
    }

    public function findWithDetails(int $orderId, ?int $customerId = null): ?array
    {
        $sql = 'SELECT * FROM orders WHERE id = :id AND deleted_at IS NULL';
        $params = [':id' => $orderId];
        if ($customerId !== null) {
            $sql .= ' AND customer_id = :cid';
            $params[':cid'] = $customerId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $order = $stmt->fetch();
        if ($order === false) {
            return null;
        }

        $subStmt = $this->db->prepare(
            'SELECT so.*, sh.name AS shop_name, sel.business_name AS seller_name
             FROM seller_orders so
             INNER JOIN shops sh ON sh.id = so.shop_id
             INNER JOIN sellers sel ON sel.id = so.seller_id
             WHERE so.order_id = :oid
             ORDER BY so.id ASC'
        );
        $subStmt->execute([':oid' => $orderId]);
        $sellerOrders = $subStmt->fetchAll();

        $itemStmt = $this->db->prepare('SELECT * FROM order_items WHERE seller_order_id = :soid ORDER BY id ASC');
        foreach ($sellerOrders as &$so) {
            $itemStmt->execute([':soid' => (int) $so['id']]);
            $so['items'] = $itemStmt->fetchAll();
        }
        unset($so);

        $order['seller_orders'] = $sellerOrders;
        return $order;
    }

    public function listForCustomer(int $customerId, int $page = 1, int $perPage = 20): array
    {
        return $this->paginate(['customer_id' => $customerId], $page, $perPage, 'id DESC');
    }
}
