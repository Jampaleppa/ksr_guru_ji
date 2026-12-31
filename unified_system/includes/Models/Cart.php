<?php
/**
 * Cart Model - Handles cart operations (session + database)
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Cart
{
    private Database $db;
    private const SESSION_KEY = 'unified_cart';

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function getSessionCart(): array
    {
        return $_SESSION[self::SESSION_KEY] ?? [];
    }

    private function setSessionCart(array $cart): void
    {
        $_SESSION[self::SESSION_KEY] = $cart;
    }

    public function getItems(): array
    {
        $sessionCart = $this->getSessionCart();
        if (empty($sessionCart)) {
            return [];
        }

        $productIds = array_keys($sessionCart);
        if (empty($productIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $products = $this->db->fetchAll(
            "SELECT * FROM unified_products WHERE id IN ({$placeholders}) AND is_active = 1",
            $productIds
        );

        $items = [];
        foreach ($products as $product) {
            $qty = $sessionCart[$product['id']] ?? 0;
            if ($qty > 0) {
                $items[] = array_merge($product, [
                    'quantity' => $qty,
                    'subtotal' => $product['price'] * $qty,
                    'tax_amount' => ($product['price'] * $qty) * ($product['tax_percent'] / 100)
                ]);
            }
        }

        return $items;
    }

    public function getSummary(): array
    {
        $items = $this->getItems();
        
        $subtotal = 0;
        $taxTotal = 0;
        $itemCount = 0;
        
        foreach ($items as $item) {
            $subtotal += $item['price'] * $item['quantity'];
            $taxTotal += $item['tax_amount'];
            $itemCount += $item['quantity'];
        }

        $deliveryCharge = $subtotal >= FREE_DELIVERY_THRESHOLD ? 0 : DEFAULT_DELIVERY_CHARGE;
        $total = $subtotal + $taxTotal + $deliveryCharge;

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'delivery_charge' => $deliveryCharge,
            'total' => $total,
            'item_count' => $itemCount,
            'unique_items' => count($items)
        ];
    }

    public function add(int $productId, int $quantity = 1): array
    {
        $product = $this->db->fetch(
            "SELECT id, stock_quantity FROM unified_products WHERE id = ? AND is_active = 1",
            [$productId]
        );

        if (!$product) {
            return ['success' => false, 'message' => 'Product not found'];
        }

        $cart = $this->getSessionCart();
        $currentQty = $cart[$productId] ?? 0;
        $newQty = $currentQty + $quantity;

        if ($newQty > $product['stock_quantity']) {
            return ['success' => false, 'message' => 'Insufficient stock'];
        }

        $cart[$productId] = $newQty;
        $this->setSessionCart($cart);

        return ['success' => true, 'cart' => $this->getSummary()];
    }

    public function update(int $productId, int $quantity): array
    {
        if ($quantity < 0) {
            return ['success' => false, 'message' => 'Invalid quantity'];
        }

        $product = $this->db->fetch(
            "SELECT id, stock_quantity FROM unified_products WHERE id = ? AND is_active = 1",
            [$productId]
        );

        if (!$product) {
            return ['success' => false, 'message' => 'Product not found'];
        }

        if ($quantity > $product['stock_quantity']) {
            return ['success' => false, 'message' => 'Insufficient stock'];
        }

        $cart = $this->getSessionCart();
        
        if ($quantity === 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = $quantity;
        }

        $this->setSessionCart($cart);

        return ['success' => true, 'cart' => $this->getSummary()];
    }

    public function remove(int $productId): array
    {
        $cart = $this->getSessionCart();
        unset($cart[$productId]);
        $this->setSessionCart($cart);

        return ['success' => true, 'cart' => $this->getSummary()];
    }

    public function clear(): array
    {
        $this->setSessionCart([]);
        return ['success' => true, 'cart' => $this->getSummary()];
    }

    public function getCount(): int
    {
        $cart = $this->getSessionCart();
        return array_sum($cart);
    }

    public function hasItems(): bool
    {
        return !empty($this->getSessionCart());
    }

    public function validateStock(): array
    {
        $items = $this->getItems();
        $errors = [];

        foreach ($items as $item) {
            if ($item['quantity'] > $item['stock_quantity']) {
                $errors[] = "{$item['name']}: Only {$item['stock_quantity']} in stock";
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    // Save cart to database for logged-in users
    public function saveToDatabase(int $userId): bool
    {
        $cart = $this->getSessionCart();
        if (empty($cart)) {
            return true;
        }

        return $this->db->transaction(function ($db) use ($userId, $cart) {
            // Clear existing cart
            $db->delete('unified_cart', 'user_id = ?', [$userId]);

            // Insert new cart items
            foreach ($cart as $productId => $quantity) {
                $db->insert('unified_cart', [
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }

            return true;
        });
    }

    // Load cart from database for logged-in users
    public function loadFromDatabase(int $userId): array
    {
        $cartItems = $this->db->fetchAll(
            "SELECT product_id, quantity FROM unified_cart WHERE user_id = ?",
            [$userId]
        );

        $cart = [];
        foreach ($cartItems as $item) {
            $cart[$item['product_id']] = $item['quantity'];
        }

        $this->setSessionCart($cart);
        return $this->getSummary();
    }

    // Merge session cart with database cart
    public function mergeWithDatabase(int $userId): array
    {
        $sessionCart = $this->getSessionCart();
        $dbCartItems = $this->db->fetchAll(
            "SELECT product_id, quantity FROM unified_cart WHERE user_id = ?",
            [$userId]
        );

        foreach ($dbCartItems as $item) {
            $productId = $item['product_id'];
            $dbQty = $item['quantity'];
            $sessionQty = $sessionCart[$productId] ?? 0;
            
            // Take the maximum quantity
            $sessionCart[$productId] = max($dbQty, $sessionQty);
        }

        $this->setSessionCart($sessionCart);
        return $this->saveToDatabase($userId) ? $this->getSummary() : ['success' => false];
    }
}