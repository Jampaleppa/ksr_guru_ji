<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Services\InventoryService;
use App\Services\PricingService;
use App\Services\VerificationService;
use RuntimeException;

/**
 * Purchase Order Lifecycle, Approval & Stock Reservation Controller
 */
final class PurchaseOrderController extends BaseController
{
    private PurchaseOrder $poModel;
    private Product $productModel;
    private Invoice $invoiceModel;
    private Shipment $shipmentModel;
    private PricingService $pricingService;
    private InventoryService $inventoryService;
    private VerificationService $verificationService;

    public function __construct(
        ?PurchaseOrder $poModel = null,
        ?Product $productModel = null,
        ?Invoice $invoiceModel = null,
        ?Shipment $shipmentModel = null,
        ?PricingService $pricingService = null,
        ?InventoryService $inventoryService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->poModel = $poModel ?? new PurchaseOrder();
        $this->productModel = $productModel ?? new Product();
        $this->invoiceModel = $invoiceModel ?? new Invoice();
        $this->shipmentModel = $shipmentModel ?? new Shipment();
        $this->pricingService = $pricingService ?? new PricingService();
        $this->inventoryService = $inventoryService ?? new InventoryService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function createPo(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $buyerBusinessId = $this->resolveBusinessIdForUser(
            $authUser,
            isset($input['buyer_business_id']) ? (int) $input['buyer_business_id'] : (isset($input['business_id']) ? (int) $input['business_id'] : null)
        );

        $v = Validator::make($input, [
            'seller_business_id' => 'required|integer|min:1',
            'delivery_address_id' => 'nullable|integer|min:1',
            'payment_mode' => 'nullable|in:prepaid,credit_net_15,credit_net_30,credit_net_45,cod',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $sellerBusinessId = (int) $input['seller_business_id'];
        $this->verificationService->requireVerifiedBusiness($sellerBusinessId);

        $poItems = [];
        $subtotal = 0.0;
        $gstTotal = 0.0;

        foreach ((array) ($input['items'] ?? []) as $idx => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['qty'] ?? 0);
            if ($productId <= 0 || $qty < 1) {
                Response::error("PO item at index {$idx} requires product_id and qty >= 1.", 422, [], 'VALIDATION_ERROR');
            }

            $product = $this->productModel->findWithDetails($productId);
            if ($product === null || (int) $product['business_id'] !== $sellerBusinessId) {
                Response::error("Product #{$productId} not found for seller.", 404, [], 'PRODUCT_NOT_FOUND');
            }

            $variantId = isset($item['variant_id']) && $item['variant_id'] !== '' ? (int) $item['variant_id'] : null;
            $quote = $this->pricingService->calculateQuote($productId, $qty, $variantId);
            $unitPrice = isset($item['unit_price']) && (float) $item['unit_price'] > 0
                ? (float) $item['unit_price']
                : (float) ($quote['calculated']['unit_price'] ?? 0);
            $gstRate = isset($item['gst_rate']) ? (float) $item['gst_rate'] : (float) ($product['gst_rate'] ?? 0);

            $lineSub = round($unitPrice * $qty, 2);
            $lineGst = round($lineSub * ($gstRate / 100), 2);
            $lineTotal = round($lineSub + $lineGst, 2);

            $subtotal += $lineSub;
            $gstTotal += $lineGst;

            $poItems[] = [
                'product_id' => $productId,
                'variant_id' => $variantId,
                'sku' => (string) $product['sku'],
                'product_name' => (string) $product['name'],
                'hsn_code' => $product['hsn_code'] ?? null,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'gst_rate' => $gstRate,
                'gst_amount' => $lineGst,
                'line_total' => $lineTotal,
            ];
        }

        $shipping = round((float) ($input['shipping_amount'] ?? 0), 2);
        $totalAmount = round($subtotal + $gstTotal + $shipping, 2);

        try {
            $poId = Database::getInstance()->transaction(function () use (
                $buyerBusinessId,
                $sellerBusinessId,
                $authUser,
                $input,
                $subtotal,
                $gstTotal,
                $shipping,
                $totalAmount,
                $poItems
            ): int {
                $id = $this->poModel->createWithItems([
                    'buyer_business_id' => $buyerBusinessId,
                    'seller_business_id' => $sellerBusinessId,
                    'created_by' => (int) $authUser['id'],
                    'shipping_address_id' => !empty($input['delivery_address_id']) ? (int) $input['delivery_address_id'] : null,
                    'subtotal' => round($subtotal, 2),
                    'gst_amount' => round($gstTotal, 2),
                    'shipping_amount' => $shipping,
                    'total_amount' => $totalAmount,
                    'payment_mode' => (string) ($input['payment_mode'] ?? 'prepaid'),
                    'status' => 'submitted',
                    'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
                ], $poItems);

                $this->inventoryService->reserveForPurchaseOrder($sellerBusinessId, $id, $poItems);
                return $id;
            });

            $po = $this->poModel->findWithDetails($poId);
            AuditLog::record((int) $authUser['id'], $buyerBusinessId, 'po.created', 'purchase_order', $poId, null, [
                'po_number' => $po['po_number'] ?? null,
                'total_amount' => $totalAmount,
            ]);

            Response::success([
                'purchase_order' => $po,
                'items' => $po['items'] ?? [],
            ], 'Purchase order created.', 201);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 400, [], 'PO_CREATION_FAILED');
        }
    }

    public function listPos(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $role = isset($_GET['role']) && in_array($_GET['role'], ['buyer', 'seller', 'all'], true)
            ? (string) $_GET['role']
            : 'buyer';
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->poModel->listForBusiness($businessId, $role, $status, $page, $perPage);
        Response::success($result);
    }

    public function getPo(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $po = $this->poModel->findWithDetails($id);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $this->authorizePoParticipant($authUser, $po);

        $invoice = $this->invoiceModel->findByPurchaseOrder($id);
        $shipments = $this->shipmentModel->listForBusiness(null, 'all', null, 1, 50);
        $poShipments = array_values(array_filter(
            $shipments['items'] ?? [],
            static fn (array $s): bool => (int) ($s['purchase_order_id'] ?? 0) === $id
        ));

        Response::success([
            'purchase_order' => $po,
            'items' => $po['items'] ?? [],
            'approvals' => $po['approvals'] ?? [],
            'invoices' => $invoice ? [$invoice] : [],
            'shipments' => $poShipments,
        ]);
    }

    public function approvePo(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $po = $this->poModel->findWithDetails($id);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $this->authorizePoParticipant($authUser, $po);

        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'decision' => 'required|in:approved,rejected',
            'comments' => 'nullable|string|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $decision = (string) $input['decision'];
        $comments = isset($input['comments']) ? trim((string) $input['comments']) : null;

        try {
            Database::getInstance()->transaction(function () use ($id, $po, $authUser, $decision, $comments): void {
                $this->poModel->recordApproval($id, (int) $authUser['id'], $decision, $comments);
                $this->poModel->transitionStatus($id, $decision);
                if ($decision === 'rejected') {
                    $this->inventoryService->releaseForPurchaseOrder($id);
                }
            });

            AuditLog::record((int) $authUser['id'], (int) $po['buyer_business_id'], 'po.' . $decision, 'purchase_order', $id, null, [
                'decision' => $decision,
                'comments' => $comments,
            ]);

            $updated = $this->poModel->findWithDetails($id);
            Response::success([
                'purchase_order' => $updated,
                'approval' => $updated['approvals'][0] ?? null,
            ], "Purchase order {$decision}.");
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'INVALID_PO_TRANSITION');
        }
    }

    public function updatePoStatus(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $po = $this->poModel->findWithDetails($id);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $this->authorizePoParticipant($authUser, $po);

        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'status' => 'required|in:' . implode(',', PurchaseOrder::VALID_STATUSES),
            'notes' => 'nullable|string|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $newStatus = (string) $input['status'];

        try {
            Database::getInstance()->transaction(function () use ($id, $newStatus): void {
                $this->poModel->transitionStatus($id, $newStatus);
                if (in_array($newStatus, ['cancelled', 'rejected'], true)) {
                    $this->inventoryService->releaseForPurchaseOrder($id);
                }
            });

            AuditLog::record((int) $authUser['id'], (int) $po['seller_business_id'], 'po.status_updated', 'purchase_order', $id, [
                'status' => $po['status'],
            ], [
                'status' => $newStatus,
                'notes' => $input['notes'] ?? null,
            ]);

            Response::success(['purchase_order' => $this->poModel->findWithDetails($id)], "PO status updated to {$newStatus}.");
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'INVALID_PO_TRANSITION');
        }
    }

    public function cancelPo(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $po = $this->poModel->findWithDetails($id);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $this->authorizePoParticipant($authUser, $po);
        $input = $this->getJsonBody();
        $reason = trim((string) ($input['reason'] ?? 'Cancelled by user'));

        try {
            $releasedCount = Database::getInstance()->transaction(function () use ($id): int {
                $this->poModel->transitionStatus($id, 'cancelled');
                return $this->inventoryService->releaseForPurchaseOrder($id);
            });

            AuditLog::record((int) $authUser['id'], (int) $po['buyer_business_id'], 'po.cancelled', 'purchase_order', $id, [
                'status' => $po['status'],
            ], [
                'status' => 'cancelled',
                'reason' => $reason,
                'released_reservations' => $releasedCount,
            ]);

            Response::success([
                'purchase_order' => $this->poModel->findWithDetails($id),
                'released_reservations' => $releasedCount,
            ], 'Purchase order cancelled and reserved stock released.');
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'CANCEL_FAILED');
        }
    }

    private function authorizePoParticipant(array $authUser, array $po): void
    {
        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $ok = $this->verificationService->userHasBusinessAccess($userId, (int) $po['buyer_business_id'], $roles)
            || $this->verificationService->userHasBusinessAccess($userId, (int) $po['seller_business_id'], $roles);
        if (!$ok) {
            Response::error('Forbidden: you do not have access to this purchase order.', 403, [], 'TENANT_FORBIDDEN');
        }
    }
}
