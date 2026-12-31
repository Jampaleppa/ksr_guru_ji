<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Database;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;
use B2C\Models\Promotion;
use B2C\Models\ReturnRefund;
use B2C\Services\RefundReturnService;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * B2C Admin Operations Controller
 * Keeps 10M target customer goal strictly separate from live active customers & completed orders.
 */
final class AdminB2cController extends BaseController
{
    public const TARGET_CUSTOMER_GOAL = 10000000;

    private ReturnRefund $returnRefundModel;
    private Promotion $promotionModel;
    private RefundReturnService $refundReturnService;

    public function __construct(
        ?ReturnRefund $returnRefundModel = null,
        ?Promotion $promotionModel = null,
        ?RefundReturnService $refundReturnService = null
    ) {
        $this->returnRefundModel = $returnRefundModel ?? new ReturnRefund();
        $this->promotionModel = $promotionModel ?? new Promotion();
        $this->refundReturnService = $refundReturnService ?? new RefundReturnService();
    }

    public function overview(): never
    {
        AuthMiddleware::handle();
        $pdo = Database::getInstance()->getConnection();

        $activeCustomers = (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $completedOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed') AND deleted_at IS NULL")->fetchColumn();
        $totalOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL")->fetchColumn();
        $gmv = (float) $pdo->query("SELECT COALESCE(SUM(final_payable), 0) FROM orders WHERE status NOT IN ('cancelled', 'refunded') AND deleted_at IS NULL")->fetchColumn();
        $pendingRefunds = (int) $pdo->query("SELECT COUNT(*) FROM refunds WHERE status = 'requested'")->fetchColumn();
        $openTickets = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open', 'in_progress') AND deleted_at IS NULL")->fetchColumn();
        $activeShops = (int) $pdo->query("SELECT COUNT(*) FROM shops WHERE status = 'active' AND deleted_at IS NULL")->fetchColumn();

        $recentOrders = $pdo->query(
            'SELECT o.*, c.full_name AS customer_name
             FROM orders o
             INNER JOIN customers c ON c.id = o.customer_id
             WHERE o.deleted_at IS NULL
             ORDER BY o.id DESC LIMIT 10'
        )->fetchAll();

        $refunds = $this->returnRefundModel->listRefunds(null, 1, 20);
        $tickets = $this->returnRefundModel->listTickets(null, 1, 20);
        $coupons = $this->promotionModel->listCoupons(false);

        Response::success([
            'target_customer_goal' => self::TARGET_CUSTOMER_GOAL,
            'metrics' => [
                'active_customers' => $activeCustomers,
                'completed_orders' => $completedOrders,
                'total_orders' => $totalOrders,
                'gmv' => round($gmv, 2),
                'pending_refunds' => $pendingRefunds,
                'open_tickets' => $openTickets,
                'active_shops' => $activeShops,
            ],
            'recent_orders' => $recentOrders,
            'refunds' => $refunds['items'] ?? [],
            'tickets' => $tickets['items'] ?? [],
            'coupons' => $coupons,
        ]);
    }

    public function listOrders(): never
    {
        AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $offset = ($page - 1) * $perPage;
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $where = ['o.deleted_at IS NULL'];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'o.status = :status';
            $params[':status'] = $status;
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $pdo = Database::getInstance()->getConnection();
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT o.*, c.full_name AS customer_name, c.phone AS customer_phone
             FROM orders o
             INNER JOIN customers c ON c.id = o.customer_id
             {$whereSql}
             ORDER BY o.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        Response::success([
            'items' => $stmt->fetchAll(),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function approveRefund(int $id): never
    {
        $admin = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $decision = (string) ($input['decision'] ?? 'approved');
        $notes = isset($input['notes']) ? trim((string) $input['notes']) : null;

        try {
            $refund = $this->refundReturnService->reviewRefund($id, (int) $admin['id'], $decision, $notes);
            Response::success(['refund' => $refund], "Refund {$decision}.");
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'REFUND_REVIEW_FAILED');
        }
    }

    public function createCoupon(): never
    {
        $admin = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'code' => 'required|string|min:2|max:40',
            'discount_type' => 'required|in:flat,percent',
            'discount_value' => 'required|numeric|min:0.01',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $code = strtoupper(trim((string) $input['code']));
        if ($this->promotionModel->findCouponByCode($code) !== null) {
            Response::error('Coupon code already exists.', 409, ['code' => ['Duplicate coupon code.']], 'DUPLICATE_COUPON');
        }

        $couponId = $this->promotionModel->createCoupon([
            'code' => $code,
            'title' => (string) ($input['title'] ?? $code),
            'discount_type' => (string) $input['discount_type'],
            'discount_value' => (float) $input['discount_value'],
            'min_order_amount' => (float) ($input['min_order_amount'] ?? 0),
            'max_discount' => isset($input['max_discount']) && $input['max_discount'] !== '' ? (float) $input['max_discount'] : null,
            'usage_limit' => isset($input['usage_limit']) && $input['usage_limit'] !== '' ? (int) $input['usage_limit'] : null,
            'valid_to' => !empty($input['expires_at']) ? (string) $input['expires_at'] : null,
            'is_active' => 1,
        ]);

        AuditLog::record((int) $admin['id'], 'admin.coupon_created', 'coupon', $couponId, null, ['code' => $code]);

        Response::success(['coupon' => $this->promotionModel->findCouponByCode($code)], 'Coupon created.', 201);
    }
}
