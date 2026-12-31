<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Multi-Shop Cart & Cart Items Model
 */
class Cart extends BaseModel
{
    protected string $table = 'carts';
    protected bool $softDelete = false;

    public function getOrCreateActiveCart(?int $customerId, ?string $sessionToken = null): array
    {
        if ($customerId !== null) {
            $stmt = $this->db->prepare(
                "SELECT * FROM carts WHERE customer_id = :cid AND status = 'active' ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([':cid' => $customerId]);
            $cart = $stmt->fetch();
            if ($cart !== false) {
                return $cart;
            }
        } elseif ($sessionToken !== null && $sessionToken !== '') {
            $stmt = $this->db->prepare(
                "SELECT * FROM carts WHERE session_token = :tok AND status = 'active' ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([':tok' => $sessionToken]);
            $cart = $stmt->fetch();
            if ($cart !== false) {
                return $cart;
            }
        }

        $id = $this->create([
            'customer_id' => $customerId,
            'session_token' => $sessionToken ?? bin2hex(random_bytes(16)),
            'status' => 'active',
        ]);

        return $this->findById($id) ?? [];
    }

    public function getItemsWithProductState(int $cartId): array
    {
        $sql = "SELECT ci.*,
                       p.name AS product_name, p.sku AS product_sku, p.sale_price AS live_price,
                       p.mrp AS live_mrp, p.tax_rate, p.status AS product_status, p.deleted_at AS product_deleted_at,
                       p.shop_id, p.seller_id,
                       sh.name AS shop_name, sh.status AS shop_status, sh.deleted_at AS shop_deleted_at,
                       sel.business_name AS seller_name, sel.verification_status AS seller_verification_status, sel.status AS seller_status,
                       pv.variant_name, pv.sale_price AS variant_price, pv.is_active AS variant_active, pv.deleted_at AS variant_deleted_at,
                       (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image_url,
                       COALESCE(inv.qty_on_hand - inv.qty_reserved, 0) AS available_stock
                FROM cart_items ci
                LEFT JOIN products p ON p.id = ci.product_id
                LEFT JOIN shops sh ON sh.id = p.shop_id
                LEFT JOIN sellers sel ON sel.id = p.seller_id
                LEFT JOIN product_variants pv ON pv.id = ci.variant_id
                LEFT JOIN inventory inv ON inv.product_id = ci.product_id
                    AND ((ci.variant_id IS NULL AND inv.variant_id IS NULL) OR inv.variant_id = ci.variant_id)
                WHERE ci.cart_id = :cart_id
                ORDER BY sh.id ASC, ci.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':cart_id' => $cartId]);
        return $stmt->fetchAll();
    }

    public function upsertItem(
        int $cartId,
        int $shopId,
        int $productId,
        ?int $variantId,
        int $qty,
        float $unitPrice
    ): int {
        $sql = 'SELECT * FROM cart_items
                WHERE cart_id = :cid AND product_id = :pid AND '
            . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL')
            . ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $params = [':cid' => $cartId, ':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $existing = $stmt->fetch();

        if ($existing !== false) {
            $newQty = max(1, (int) $existing['qty'] + $qty);
            $upd = $this->db->prepare(
                'UPDATE cart_items SET qty = :qty, unit_price_snapshot = :price, updated_at = NOW() WHERE id = :id'
            );
            $upd->execute([
                ':qty' => $newQty,
                ':price' => $unitPrice,
                ':id' => (int) $existing['id'],
            ]);
            return (int) $existing['id'];
        }

        $ins = $this->db->prepare(
            'INSERT INTO cart_items (cart_id, shop_id, product_id, variant_id, qty, unit_price_snapshot, created_at)
             VALUES (:cid, :sid, :pid, :vid, :qty, :price, NOW())'
        );
        $ins->execute([
            ':cid' => $cartId,
            ':sid' => $shopId,
            ':pid' => $productId,
            ':vid' => $variantId,
            ':qty' => max(1, $qty),
            ':price' => $unitPrice,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function updateItemQty(int $cartId, int $itemId, int $qty): bool
    {
        if ($qty <= 0) {
            return $this->removeItem($cartId, $itemId);
        }
        $stmt = $this->db->prepare(
            'UPDATE cart_items SET qty = :qty, updated_at = NOW() WHERE id = :id AND cart_id = :cid'
        );
        return $stmt->execute([':qty' => $qty, ':id' => $itemId, ':cid' => $cartId]);
    }

    public function removeItem(int $cartId, int $itemId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM cart_items WHERE id = :id AND cart_id = :cid');
        return $stmt->execute([':id' => $itemId, ':cid' => $cartId]);
    }

    public function clearCart(int $cartId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM cart_items WHERE cart_id = :cid');
        return $stmt->execute([':cid' => $cartId]);
    }
}
