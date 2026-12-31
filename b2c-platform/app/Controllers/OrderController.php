<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Database;
use B2C\Helpers\Response;
use B2C\Middleware\AuthMiddleware;
use B2C\Models\Order;

/**
 * B2C Customer Orders & Delivery Tracking Controller
 */
final class OrderController extends BaseController
{
    private Order $orderModel;

    public function __construct(?Order $orderModel = null)
    {
        $this->orderModel = $orderModel ?? new Order();
    }

    public function listOrders(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $result = $this->orderModel->listForCustomer((int) $authUser['id'], $page, $perPage);
        Response::success($result);
    }

    public function getOrder(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $order = $this->orderModel->findWithDetails($id, (int) $authUser['id']);
        if ($order === null) {
            Response::error('Order not found.', 404, [], 'ORDER_NOT_FOUND');
        }

        $pdo = Database::getInstance()->getConnection();
        $payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1');
        $payStmt->execute([':oid' => $id]);
        $payment = $payStmt->fetch() ?: null;

        Response::success([
            'order' => $order,
            'seller_orders' => $order['seller_orders'] ?? [],
            'payment' => $payment,
        ]);
    }
}
