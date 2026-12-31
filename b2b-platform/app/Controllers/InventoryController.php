<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Services\InventoryService;
use App\Services\VerificationService;
use RuntimeException;

/**
 * Per-Seller, Per-Warehouse, Per-SKU Inventory Controller
 */
final class InventoryController extends BaseController
{
    private InventoryService $inventoryService;
    private VerificationService $verificationService;

    public function __construct(
        ?InventoryService $inventoryService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->inventoryService = $inventoryService ?? new InventoryService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function getInventory(): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
        $warehouseId = $this->getQueryInt('warehouse_id');
        $productId = $this->getQueryInt('product_id');
        $sku = isset($_GET['sku']) ? trim((string) $_GET['sku']) : null;

        $data = $this->inventoryService->listForBusiness($businessId, $warehouseId, $productId, $sku);
        Response::success($data);
    }

    public function adjustInventory(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $requestedBid = isset($input['business_id']) ? (int) $input['business_id'] : null;
        $businessId = $this->resolveBusinessIdForUser($authUser, $requestedBid);

        $this->verificationService->requireVerifiedBusiness($businessId);

        $v = Validator::make($input, [
            'warehouse_id' => 'required|integer|min:1',
            'product_id' => 'required|integer|min:1',
            'variant_id' => 'nullable|integer|min:1',
            'sku' => 'nullable|string|max:80',
            'delta_qty' => 'required|integer',
            'movement_type' => 'required|in:opening,in,out,adjustment,return,damage',
            'reason' => 'required|string|min:2|max:255',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $deltaQty = (int) $input['delta_qty'];
        if ($deltaQty === 0) {
            Response::error('delta_qty must be non-zero.', 422, ['delta_qty' => ['Quantity change cannot be zero.']], 'VALIDATION_ERROR');
        }

        try {
            $result = $this->inventoryService->adjust(
                $businessId,
                (int) $input['warehouse_id'],
                (int) $input['product_id'],
                isset($input['variant_id']) && $input['variant_id'] !== '' ? (int) $input['variant_id'] : null,
                trim((string) ($input['sku'] ?? '')),
                $deltaQty,
                (string) $input['movement_type'],
                trim((string) $input['reason']),
                (int) $authUser['id']
            );

            Response::success($result, 'Inventory adjusted successfully.');
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 400, [], 'INVENTORY_ADJUSTMENT_FAILED');
        }
    }
}
