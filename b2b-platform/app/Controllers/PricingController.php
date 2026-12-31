<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Product;
use App\Services\PricingService;
use App\Services\VerificationService;
use InvalidArgumentException;

/**
 * Wholesale Pricing, Quantity Tiers, MOQ & Packaging Controller
 */
final class PricingController extends BaseController
{
    private Product $productModel;
    private PricingService $pricingService;
    private VerificationService $verificationService;

    public function __construct(
        ?Product $productModel = null,
        ?PricingService $pricingService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->productModel = $productModel ?? new Product();
        $this->pricingService = $pricingService ?? new PricingService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function getPrices(int $productId): never
    {
        $product = $this->productModel->findWithDetails($productId);
        if ($product === null) {
            Response::error('Product not found.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        if (($product['supplier_verification_status'] ?? '') !== 'approved') {
            $authUser = Auth::user();
            $hasAccess = $authUser !== null && $this->verificationService->userHasBusinessAccess(
                (int) $authUser['id'],
                (int) $product['business_id'],
                (array) ($authUser['roles'] ?? [])
            );
            if (!$hasAccess) {
                Response::error('Product pricing not available.', 404, [], 'PRODUCT_NOT_FOUND');
            }
        }

        $qty = max(1, (int) ($_GET['qty'] ?? 1));
        $variantId = $this->getQueryInt('variant_id');
        $quote = $this->pricingService->calculateQuote($productId, $qty, $variantId);

        Response::success($quote);
    }

    public function upsertPriceTiers(int $productId): never
    {
        $authUser = AuthMiddleware::handle();
        $product = $this->productModel->findById($productId);
        if ($product === null) {
            Response::error('Product not found.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        $businessId = $this->resolveBusinessIdForUser($authUser, (int) $product['business_id']);
        $this->verificationService->requireVerifiedBusiness($businessId);

        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'base_price' => 'required|numeric|min:0.01',
            'mrp' => 'nullable|numeric|min:0',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'moq' => 'nullable|integer|min:1',
            'min_order_qty' => 'nullable|integer|min:1',
            'qty_step' => 'nullable|integer|min:1',
            'tiers' => 'nullable|array',
            'packaging_rules' => 'nullable|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $moqQty = (int) ($input['min_order_qty'] ?? $input['moq'] ?? 1);
        $moqData = [
            'min_order_qty' => max(1, $moqQty),
            'qty_step' => max(1, (int) ($input['qty_step'] ?? 1)),
            'min_order_value' => isset($input['min_order_value']) && $input['min_order_value'] !== ''
                ? (float) $input['min_order_value']
                : null,
        ];

        $priceData = [
            'variant_id' => isset($input['variant_id']) && $input['variant_id'] !== '' ? (int) $input['variant_id'] : null,
            'base_price' => (float) $input['base_price'],
            'mrp' => isset($input['mrp']) && $input['mrp'] !== '' ? (float) $input['mrp'] : null,
            'gst_rate' => (float) ($input['gst_rate'] ?? $product['gst_rate'] ?? 0),
            'tax_inclusive' => (int) ($input['tax_inclusive'] ?? 0),
            'currency' => (string) ($input['currency'] ?? 'INR'),
        ];

        try {
            $result = $this->pricingService->upsertPricing(
                $productId,
                $businessId,
                $priceData,
                (array) ($input['tiers'] ?? []),
                $moqData,
                (array) ($input['packaging_rules'] ?? [])
            );

            AuditLog::record(
                (int) $authUser['id'],
                $businessId,
                'pricing.upserted',
                'wholesale_price',
                (int) $result['wholesale_price_id'],
                null,
                [
                    'product_id' => $productId,
                    'base_price' => $priceData['base_price'],
                    'moq' => $moqData['min_order_qty'],
                    'tier_count' => count((array) ($input['tiers'] ?? [])),
                ]
            );

            Response::success($result, 'Wholesale pricing and tiers updated.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422, [], 'INVALID_PRICING_TIERS');
        }
    }
}
