<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Auth;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Models\Cart;
use B2C\Models\Product;
use B2C\Services\CartValidationService;

/**
 * B2C Multi-Shop Cart & 10-Point Validation Controller
 */
final class CartController extends BaseController
{
    private Cart $cartModel;
    private Product $productModel;
    private CartValidationService $validationService;

    public function __construct(
        ?Cart $cartModel = null,
        ?Product $productModel = null,
        ?CartValidationService $validationService = null
    ) {
        $this->cartModel = $cartModel ?? new Cart();
        $this->productModel = $productModel ?? new Product();
        $this->validationService = $validationService ?? new CartValidationService($this->cartModel);
    }

    public function getCart(): never
    {
        $customerId = Auth::id();
        $cart = $this->resolveCart($customerId);
        $validation = $this->validationService->validateCart((int) $cart['id'], $customerId);

        Response::success(array_merge(['cart' => $cart], $validation));
    }

    public function addItem(): never
    {
        $customerId = Auth::id();
        $cart = $this->resolveCart($customerId);
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'product_id' => 'required|integer|min:1',
            'variant_id' => 'nullable|integer|min:1',
            'qty' => 'required|integer|min:1|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $productId = (int) $input['product_id'];
        $variantId = !empty($input['variant_id']) ? (int) $input['variant_id'] : null;
        $qty = (int) $input['qty'];

        $product = $this->productModel->findWithDetails($productId);
        if ($product === null || ($product['status'] ?? '') !== 'active') {
            Response::error('Product is not available.', 404, [], 'PRODUCT_UNAVAILABLE');
        }

        $unitPrice = (float) ($product['sale_price'] ?? 0);
        if ($variantId !== null) {
            foreach ($product['variants'] ?? [] as $var) {
                if ((int) $var['id'] === $variantId && (float) ($var['sale_price'] ?? 0) > 0) {
                    $unitPrice = (float) $var['sale_price'];
                    break;
                }
            }
        }

        $itemId = $this->cartModel->upsertItem(
            (int) $cart['id'],
            (int) $product['shop_id'],
            $productId,
            $variantId,
            $qty,
            $unitPrice
        );

        $validation = $this->validationService->validateCart((int) $cart['id'], $customerId);
        Response::success([
            'cart' => $cart,
            'item_id' => $itemId,
            'validation' => $validation,
        ], 'Item added to cart.', 201);
    }

    public function updateItem(int $itemId): never
    {
        $customerId = Auth::id();
        $cart = $this->resolveCart($customerId);
        $input = $this->getJsonBody();

        $qty = (int) ($input['qty'] ?? 0);
        $this->cartModel->updateItemQty((int) $cart['id'], $itemId, $qty);
        $validation = $this->validationService->validateCart((int) $cart['id'], $customerId);

        Response::success([
            'cart' => $cart,
            'validation' => $validation,
        ], 'Cart updated.');
    }

    public function removeItem(int $itemId): never
    {
        $customerId = Auth::id();
        $cart = $this->resolveCart($customerId);
        $this->cartModel->removeItem((int) $cart['id'], $itemId);
        $validation = $this->validationService->validateCart((int) $cart['id'], $customerId);

        Response::success([
            'cart' => $cart,
            'validation' => $validation,
        ], 'Item removed from cart.');
    }

    public function validate(): never
    {
        $customerId = Auth::id();
        $cart = $this->resolveCart($customerId);
        $input = $this->getJsonBody();
        $couponCode = isset($input['coupon_code']) ? trim((string) $input['coupon_code']) : null;

        $validation = $this->validationService->validateCart((int) $cart['id'], $customerId, $couponCode);
        Response::success($validation);
    }
}
