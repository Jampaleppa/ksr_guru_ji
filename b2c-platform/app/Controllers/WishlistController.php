<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Database;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;

/**
 * B2C Customer Wishlist Controller
 */
final class WishlistController extends BaseController
{
    public function getWishlist(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $wishlistId = $this->getOrCreateWishlistId($customerId);

        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            "SELECT wi.id, wi.product_id, wi.variant_id, wi.created_at,
                    p.name AS product_name, p.sale_price, p.mrp,
                    sh.name AS shop_name,
                    (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC LIMIT 1) AS image_url
             FROM wishlist_items wi
             INNER JOIN products p ON p.id = wi.product_id
             INNER JOIN shops sh ON sh.id = p.shop_id
             WHERE wi.wishlist_id = :wid AND p.deleted_at IS NULL
             ORDER BY wi.id DESC"
        );
        $stmt->execute([':wid' => $wishlistId]);

        Response::success(['items' => $stmt->fetchAll()]);
    }

    public function addItem(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'product_id' => 'required|integer|min:1',
            'variant_id' => 'nullable|integer|min:1',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $wishlistId = $this->getOrCreateWishlistId($customerId);
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO wishlist_items (wishlist_id, product_id, variant_id, created_at)
             VALUES (:wid, :pid, :vid, NOW())
             ON DUPLICATE KEY UPDATE product_id = VALUES(product_id)'
        );
        $stmt->execute([
            ':wid' => $wishlistId,
            ':pid' => (int) $input['product_id'],
            ':vid' => !empty($input['variant_id']) ? (int) $input['variant_id'] : null,
        ]);

        Response::success(['added' => true, 'product_id' => (int) $input['product_id']], 'Added to wishlist.', 201);
    }

    public function removeItem(int $itemId): never
    {
        $authUser = AuthMiddleware::handle();
        $wishlistId = $this->getOrCreateWishlistId((int) $authUser['id']);
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('DELETE FROM wishlist_items WHERE id = :id AND wishlist_id = :wid');
        $stmt->execute([':id' => $itemId, ':wid' => $wishlistId]);

        Response::success(['removed' => true], 'Removed from wishlist.');
    }

    private function getOrCreateWishlistId(int $customerId): int
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SELECT id FROM wishlists WHERE customer_id = :cid ORDER BY id ASC LIMIT 1');
        $stmt->execute([':cid' => $customerId]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $ins = $pdo->prepare('INSERT INTO wishlists (customer_id, name, created_at) VALUES (:cid, "Saved Items", NOW())');
        $ins->execute([':cid' => $customerId]);
        return (int) $pdo->lastInsertId();
    }
}
