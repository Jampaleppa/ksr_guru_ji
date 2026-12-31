<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Response;
use B2C\Models\Cart;

/**
 * Shared B2C Base Controller Utilities
 */
abstract class BaseController
{
    protected function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return is_array($_POST) ? $_POST : [];
    }

    protected function getPagination(int $defaultPerPage = 20): array
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? $defaultPerPage)));
        return [$page, $perPage];
    }

    protected function getQueryInt(string $key): ?int
    {
        if (!isset($_GET[$key]) || $_GET[$key] === '') {
            return null;
        }
        return (int) $_GET[$key];
    }

    protected function resolveCart(?int $customerId): array
    {
        $sessionToken = $_SERVER['HTTP_X_CART_SESSION'] ?? ($_COOKIE['ksr_b2c_cart'] ?? null);
        $cart = (new Cart())->getOrCreateActiveCart($customerId, is_string($sessionToken) ? $sessionToken : null);
        if (empty($cart['id'])) {
            Response::error('Failed to initialize cart.', 500, [], 'CART_ERROR');
        }
        return $cart;
    }
}
