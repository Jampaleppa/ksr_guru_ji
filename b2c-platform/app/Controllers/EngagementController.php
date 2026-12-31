<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;
use B2C\Models\Promotion;
use B2C\Models\ReturnRefund;
use B2C\Models\Review;
use B2C\Services\LoyaltyCouponService;
use B2C\Services\RefundReturnService;
use InvalidArgumentException;
use RuntimeException;

/**
 * B2C Customer Engagement Controller:
 * Coupons, Loyalty & Referrals, Verified-Purchase Reviews, Returns, Support Tickets & Notifications.
 */
final class EngagementController extends BaseController
{
    private LoyaltyCouponService $loyaltyCouponService;
    private RefundReturnService $refundReturnService;
    private Promotion $promotionModel;
    private Review $reviewModel;
    private ReturnRefund $returnRefundModel;

    public function __construct(
        ?LoyaltyCouponService $loyaltyCouponService = null,
        ?RefundReturnService $refundReturnService = null,
        ?Promotion $promotionModel = null,
        ?Review $reviewModel = null,
        ?ReturnRefund $returnRefundModel = null
    ) {
        $this->loyaltyCouponService = $loyaltyCouponService ?? new LoyaltyCouponService();
        $this->refundReturnService = $refundReturnService ?? new RefundReturnService();
        $this->promotionModel = $promotionModel ?? new Promotion();
        $this->reviewModel = $reviewModel ?? new Review();
        $this->returnRefundModel = $returnRefundModel ?? new ReturnRefund();
    }

    public function applyCoupon(): never
    {
        AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'code' => 'required|string|min:2|max:40',
            'subtotal' => 'required|numeric|min:1',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        try {
            $result = $this->loyaltyCouponService->applyCoupon(
                (string) $input['code'],
                (float) $input['subtotal']
            );
            Response::success($result, 'Coupon applied.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'COUPON_INVALID');
        }
    }

    public function getMyLoyalty(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $account = $this->promotionModel->getOrCreateLoyaltyAccount($customerId);
        $transactions = $this->promotionModel->getLoyaltyTransactions((int) $account['id']);
        $referral = $this->promotionModel->getOrCreateReferral($customerId);

        Response::success([
            'loyalty_account' => $account,
            'transactions' => $transactions,
            'referrals' => [$referral],
            'referral_code' => $referral['referral_code'] ?? '',
        ]);
    }

    public function listReviews(): never
    {
        $productId = $this->getQueryInt('product_id');
        if ($productId === null || $productId <= 0) {
            Response::error('product_id is required.', 422, ['product_id' => ['product_id is required.']], 'VALIDATION_ERROR');
        }

        $items = $this->reviewModel->listByProduct($productId);
        $summary = $this->reviewModel->getProductRatingSummary($productId);

        Response::success([
            'items' => $items,
            'average_rating' => $summary['average_rating'] ?? 0.0,
            'total_reviews' => $summary['total_reviews'] ?? 0,
        ]);
    }

    public function createReview(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'product_id' => 'required|integer|min:1',
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:150',
            'comment' => 'required|string|min:3|max:2000',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $productId = (int) $input['product_id'];
        $verifiedOrderId = $this->reviewModel->hasVerifiedPurchase($customerId, $productId);
        if ($verifiedOrderId === null && empty($input['order_id'])) {
            Response::error('Only customers with a verified purchase can review this product.', 403, [], 'VERIFIED_PURCHASE_REQUIRED');
        }

        $orderId = $verifiedOrderId ?? (!empty($input['order_id']) ? (int) $input['order_id'] : null);
        $reviewId = $this->reviewModel->createReview([
            'product_id' => $productId,
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'rating' => (int) $input['rating'],
            'title' => isset($input['title']) ? trim((string) $input['title']) : null,
            'comment' => trim((string) $input['comment']),
        ]);

        AuditLog::record($customerId, 'review.created', 'review', $reviewId, null, [
            'product_id' => $productId,
            'rating' => (int) $input['rating'],
            'verified_purchase' => $verifiedOrderId !== null,
        ]);

        Response::success([
            'review_id' => $reviewId,
            'verified_purchase' => $verifiedOrderId !== null,
        ], 'Review submitted.', 201);
    }

    public function createReturn(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'order_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:500',
            'amount' => 'nullable|numeric|min:0.01',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        try {
            $result = $this->refundReturnService->requestReturn(
                $customerId,
                (int) $input['order_id'],
                (string) $input['reason'],
                isset($input['amount']) && $input['amount'] !== '' ? (float) $input['amount'] : null
            );
            Response::success($result, 'Return and refund request submitted for review.', 201);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'RETURN_REQUEST_FAILED');
        }
    }

    public function listTickets(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        Response::success($this->returnRefundModel->listTickets((int) $authUser['id'], $page, $perPage));
    }

    public function createTicket(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'subject' => 'required|string|min:3|max:200',
            'description' => 'required|string|min:5|max:4000',
            'order_id' => 'nullable|integer|min:1',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $ticketId = $this->returnRefundModel->createTicket(
            $customerId,
            trim((string) $input['subject']),
            trim((string) $input['description']),
            !empty($input['order_id']) ? (int) $input['order_id'] : null
        );

        AuditLog::record($customerId, 'support_ticket.created', 'support_ticket', $ticketId, null, [
            'subject' => trim((string) $input['subject']),
        ]);

        Response::success([
            'ticket' => ['id' => $ticketId, 'subject' => trim((string) $input['subject']), 'status' => 'open'],
        ], 'Support ticket created.', 201);
    }

    public function listNotifications(): never
    {
        $authUser = AuthMiddleware::handle();
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
        $items = $this->returnRefundModel->listNotifications((int) $authUser['id'], $limit);

        $unread = 0;
        foreach ($items as $n) {
            if (empty($n['is_read'])) {
                $unread++;
            }
        }

        Response::success([
            'items' => $items,
            'unread_count' => $unread,
        ]);
    }

    public function markNotificationRead(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $ok = $this->returnRefundModel->markNotificationRead($id, (int) $authUser['id']);
        if (!$ok) {
            Response::error('Notification not found.', 404, [], 'NOTIFICATION_NOT_FOUND');
        }
        Response::success(['notification_id' => $id, 'is_read' => true], 'Notification marked as read.');
    }
}
