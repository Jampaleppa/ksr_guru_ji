<?php
declare(strict_types=1);

namespace B2C\Services;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Database;
use B2C\Models\Cart;
use B2C\Models\Order;
use B2C\Models\Payment;
use PDO;
use RuntimeException;

/**
 * B2C Idempotent Checkout & Multi-Shop Seller Order Split Service
 */
final class CheckoutService
{
    private Cart $cartModel;
    private Order $orderModel;
    private Payment $paymentModel;
    private CartValidationService $cartValidationService;

    public function __construct(
        ?Cart $cartModel = null,
        ?Order $orderModel = null,
        ?Payment $paymentModel = null,
        ?CartValidationService $cartValidationService = null
    ) {
        $this->cartModel = $cartModel ?? new Cart();
        $this->orderModel = $orderModel ?? new Order();
        $this->paymentModel = $paymentModel ?? new Payment();
        $this->cartValidationService = $cartValidationService ?? new CartValidationService($this->cartModel);
    }

    public function checkout(
        int $customerId,
        int $addressId,
        string $paymentMethod,
        string $idempotencyKey,
        ?string $couponCode = null,
        ?string $notes = null
    ): array {
        $existingOrder = $this->orderModel->findByIdempotencyKey($idempotencyKey);
        if ($existingOrder !== null) {
            $details = $this->orderModel->findWithDetails((int) $existingOrder['id'], $customerId);
            return [
                'order' => $details,
                'seller_orders' => $details['seller_orders'] ?? [],
                'payment' => $this->paymentModel->findByIdempotencyKey($idempotencyKey),
                'idempotent_replay' => true,
            ];
        }

        $cart = $this->cartModel->getOrCreateActiveCart($customerId);
        $cartId = (int) $cart['id'];

        $pdo = Database::getInstance()->getConnection();
        $addrStmt = $pdo->prepare(
            'SELECT * FROM customer_addresses WHERE id = :id AND customer_id = :cid AND deleted_at IS NULL LIMIT 1'
        );
        $addrStmt->execute([':id' => $addressId, ':cid' => $customerId]);
        $address = $addrStmt->fetch();
        if ($address === false) {
            throw new RuntimeException('Selected delivery address not found.');
        }

        $coupon = null;
        if ($couponCode !== null && trim($couponCode) !== '') {
            $cStmt = $pdo->prepare(
                "SELECT * FROM coupons WHERE code = :code AND is_active = 1 AND (expires_at IS NULL OR expires_at >= NOW()) LIMIT 1"
            );
            $cStmt->execute([':code' => strtoupper(trim($couponCode))]);
            $coupon = $cStmt->fetch() ?: null;
        }

        $rawItems = $this->cartModel->getItemsWithProductState($cartId);
        $eval = $this->cartValidationService->evaluateItems($rawItems, $couponCode, $coupon);

        if ($eval['valid_items'] === []) {
            throw new RuntimeException('Your cart has no valid items available for checkout.');
        }
        if ($eval['unavailable_items'] !== []) {
            throw new RuntimeException('Some items in your cart are unavailable. Please review and remove them before checkout.');
        }

        $summary = $eval['summary'];
        $shopGroups = $eval['shop_groups'];
        $validItems = $eval['valid_items'];

        // UPI/bank_transfer remain pending until gateway/webhook verification; COD is pending_cod
        $initialPaymentStatus = 'pending';

        return Database::getInstance()->transaction(function (PDO $tx) use (
            $customerId,
            $cartId,
            $address,
            $paymentMethod,
            $idempotencyKey,
            $notes,
            $summary,
            $shopGroups,
            $validItems,
            $initialPaymentStatus
        ): array {
            $this->cartValidationService->reserveInventoryForItems($tx, $validItems);

            $orderId = $this->orderModel->createParentOrder([
                'customer_id' => $customerId,
                'idempotency_key' => $idempotencyKey,
                'shipping_address_snapshot' => json_encode($address, JSON_UNESCAPED_UNICODE),
                'subtotal' => $summary['subtotal'],
                'platform_fee' => $summary['platform_fee'],
                'delivery_fee' => $summary['delivery_fee'],
                'discount_amount' => $summary['discount'],
                'tax_amount' => $summary['tax'],
                'final_payable' => $summary['final_payable'],
                'payment_method' => $paymentMethod,
                'payment_status' => $initialPaymentStatus,
                'status' => 'placed',
                'notes' => $notes,
            ]);

            foreach ($shopGroups as $group) {
                $this->orderModel->createSellerOrder([
                    'order_id' => $orderId,
                    'seller_id' => $group['seller_id'],
                    'shop_id' => $group['shop_id'],
                    'seller_subtotal' => $group['seller_subtotal'],
                    'platform_fee' => $group['platform_fee'],
                    'delivery_fee' => $group['delivery_fee'],
                    'discount_amount' => $group['discount_amount'],
                    'tax_amount' => $group['tax_amount'],
                    'final_payable' => $group['final_payable'],
                    'status' => 'placed',
                ], $group['items']);
            }

            $paymentId = $this->paymentModel->createPayment([
                'order_id' => $orderId,
                'customer_id' => $customerId,
                'idempotency_key' => $idempotencyKey,
                'amount' => $summary['final_payable'],
                'currency' => 'INR',
                'payment_method' => $paymentMethod,
                'status' => $initialPaymentStatus,
            ], [
                'gateway_name' => $paymentMethod,
                'amount' => $summary['final_payable'],
                'status' => 'initiated',
            ]);

            $this->cartModel->clearCart($cartId);

            AuditLog::record($customerId, 'order.placed', 'order', $orderId, null, [
                'final_payable' => $summary['final_payable'],
                'shop_count' => count($shopGroups),
                'payment_method' => $paymentMethod,
            ]);

            $details = $this->orderModel->findWithDetails($orderId, $customerId);
            return [
                'order' => $details,
                'seller_orders' => $details['seller_orders'] ?? [],
                'payment' => $this->paymentModel->findById($paymentId),
                'idempotent_replay' => false,
            ];
        });
    }
}
