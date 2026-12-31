<?php
/**
 * Cart API - Shopping cart management
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Models/Cart.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    $cartModel = new \UnifiedSystem\Models\Cart();

    switch ($method) {
        case 'GET':
            if ($action === 'count') {
                $count = $cartModel->getCount();
                json_response(['success' => true, 'data' => ['count' => $count]]);
            } elseif ($action === 'summary') {
                $summary = $cartModel->getSummary();
                json_response(['success' => true, 'data' => $summary]);
            } else {
                $items = $cartModel->getItems();
                json_response(['success' => true, 'data' => ['items' => $items]]);
            }
            break;

        case 'POST':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'add') {
                $productId = (int)($_POST['product_id'] ?? 0);
                $quantity = max(1, (int)($_POST['quantity'] ?? 1));

                if (!$productId) {
                    json_response(['success' => false, 'message' => 'Product ID required'], 400);
                }

                $result = $cartModel->add($productId, $quantity);
                json_response(['success' => $result['success'], 'data' => $result['cart'] ?? null, 'message' => $result['message']]);
            } elseif ($action === 'update') {
                $productId = (int)($_POST['product_id'] ?? 0);
                $quantity = max(0, (int)($_POST['quantity'] ?? 1));

                if (!$productId) {
                    json_response(['success' => false, 'message' => 'Product ID required'], 400);
                }

                $result = $cartModel->update($productId, $quantity);
                json_response(['success' => $result['success'], 'data' => $result['cart'] ?? null, 'message' => $result['message']]);
            } elseif ($action === 'clear') {
                $result = $cartModel->clear();
                json_response(['success' => true, 'data' => $result['cart'], 'message' => 'Cart cleared']);
            }
            break;

        case 'DELETE':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'remove' && isset($_GET['product_id'])) {
                $result = $cartModel->remove((int)$_GET['product_id']);
                json_response(['success' => $result['success'], 'data' => $result['cart'] ?? null, 'message' => $result['message']]);
            }
            break;

        default:
            json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    error_log("Cart API Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Server error'], 500);
}