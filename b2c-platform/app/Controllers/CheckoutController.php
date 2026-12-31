<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;
use B2C\Services\CheckoutService;
use RuntimeException;

/**
 * B2C Idempotent Checkout Controller
 */
final class CheckoutController extends BaseController
{
    private CheckoutService $checkoutService;

    public function __construct(?CheckoutService $checkoutService = null)
    {
        $this->checkoutService = $checkoutService ?? new CheckoutService();
    }

    public function checkout(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $idempotencyKey = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? $input['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            Response::error('idempotency_key is required for checkout.', 422, ['idempotency_key' => ['Idempotency key is required.']], 'VALIDATION_ERROR');
        }

        $v = Validator::make($input, [
            'address_id' => 'required|integer|min:1',
            'payment_method' => 'required|in:upi,cod,bank_transfer,card,netbanking',
            'coupon_code' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:1000',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        try {
            $result = $this->checkoutService->checkout(
                $customerId,
                (int) $input['address_id'],
                (string) $input['payment_method'],
                $idempotencyKey,
                isset($input['coupon_code']) ? trim((string) $input['coupon_code']) : null,
                isset($input['notes']) ? trim((string) $input['notes']) : null
            );

            Response::success($result, !empty($result['idempotent_replay']) ? 'Order already placed (idempotent replay).' : 'Order placed successfully.', !empty($result['idempotent_replay']) ? 200 : 201);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'CHECKOUT_FAILED');
        }
    }
}
