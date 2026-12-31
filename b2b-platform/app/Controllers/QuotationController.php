<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Services\InventoryService;
use App\Services\VerificationService;

/**
 * Seller Quotation & Quote-to-PO Acceptance Controller
 */
final class QuotationController extends BaseController
{
    private Quotation $quotationModel;
    private Rfq $rfqModel;
    private PurchaseOrder $poModel;
    private VerificationService $verificationService;
    private InventoryService $inventoryService;

    public function __construct(
        ?Quotation $quotationModel = null,
        ?Rfq $rfqModel = null,
        ?PurchaseOrder $poModel = null,
        ?VerificationService $verificationService = null,
        ?InventoryService $inventoryService = null
    ) {
        $this->quotationModel = $quotationModel ?? new Quotation();
        $this->rfqModel = $rfqModel ?? new Rfq();
        $this->poModel = $poModel ?? new PurchaseOrder();
        $this->verificationService = $verificationService ?? new VerificationService();
        $this->inventoryService = $inventoryService ?? new InventoryService();
    }

    public function createQuotation(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $sellerBusinessId = $this->resolveBusinessIdForUser(
            $authUser,
            isset($input['seller_business_id']) ? (int) $input['seller_business_id'] : (isset($input['business_id']) ? (int) $input['business_id'] : null)
        );

        $this->verificationService->requireVerifiedBusiness($sellerBusinessId);

        $v = Validator::make($input, [
            'rfq_id' => 'nullable|integer|min:1',
            'buyer_business_id' => 'nullable|integer|min:1',
            'valid_until' => 'nullable|string|max:20',
            'payment_terms' => 'nullable|string|max:150',
            'shipping_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $rfqId = !empty($input['rfq_id']) ? (int) $input['rfq_id'] : null;
        $buyerBusinessId = !empty($input['buyer_business_id']) ? (int) $input['buyer_business_id'] : 0;

        if ($rfqId !== null) {
            $rfq = $this->rfqModel->findById($rfqId);
            if ($rfq === null) {
                Response::error('RFQ not found.', 404, [], 'RFQ_NOT_FOUND');
            }
            $buyerBusinessId = (int) $rfq['buyer_business_id'];
        }

        if ($buyerBusinessId <= 0) {
            Response::error('buyer_business_id or valid rfq_id is required.', 422, [], 'VALIDATION_ERROR');
        }

        $items = (array) ($input['items'] ?? []);
        $subtotal = 0.0;
        $gstTotal = 0.0;

        foreach ($items as $idx => $item) {
            if (!is_array($item) || empty($item['item_name']) || (int) ($item['qty'] ?? 0) < 1 || (float) ($item['unit_price'] ?? 0) <= 0) {
                Response::error("Quotation item at index {$idx} requires item_name, qty >= 1, and unit_price > 0.", 422, [], 'VALIDATION_ERROR');
            }
            $lineSub = round((int) $item['qty'] * (float) $item['unit_price'], 2);
            $lineGst = round($lineSub * ((float) ($item['gst_rate'] ?? 0) / 100), 2);
            $subtotal += $lineSub;
            $gstTotal += $lineGst;
        }

        $shipping = round((float) ($input['shipping_amount'] ?? 0), 2);
        $totalAmount = round($subtotal + $gstTotal + $shipping, 2);

        $quotationId = Database::getInstance()->transaction(function () use (
            $rfqId,
            $sellerBusinessId,
            $buyerBusinessId,
            $subtotal,
            $gstTotal,
            $shipping,
            $totalAmount,
            $input,
            $items
        ): int {
            $qid = $this->quotationModel->createWithItems([
                'rfq_id' => $rfqId,
                'seller_business_id' => $sellerBusinessId,
                'buyer_business_id' => $buyerBusinessId,
                'subtotal' => round($subtotal, 2),
                'gst_amount' => round($gstTotal, 2),
                'shipping_amount' => $shipping,
                'total_amount' => $totalAmount,
                'valid_until' => !empty($input['valid_until']) ? trim((string) $input['valid_until']) : date('Y-m-d', strtotime('+7 days')),
                'payment_terms' => isset($input['payment_terms']) ? trim((string) $input['payment_terms']) : 'Net 15',
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
                'status' => 'submitted',
            ], $items);

            if ($rfqId !== null) {
                $this->rfqModel->updateSupplierStatus($rfqId, $sellerBusinessId, 'quoted');
            }

            return $qid;
        });

        $quotation = $this->quotationModel->findWithDetails($quotationId);
        AuditLog::record((int) $authUser['id'], $sellerBusinessId, 'quotation.submitted', 'quotation', $quotationId, null, [
            'quotation_number' => $quotation['quotation_number'] ?? null,
            'rfq_id' => $rfqId,
            'total_amount' => $totalAmount,
        ]);

        Response::success([
            'quotation' => $quotation,
            'items' => $quotation['items'] ?? [],
        ], 'Quotation submitted successfully.', 201);
    }

    public function getQuotation(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $quotation = $this->quotationModel->findWithDetails($id);
        if ($quotation === null) {
            Response::error('Quotation not found.', 404, [], 'QUOTATION_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $canView = $this->verificationService->userHasBusinessAccess($userId, (int) $quotation['buyer_business_id'], $roles)
            || $this->verificationService->userHasBusinessAccess($userId, (int) $quotation['seller_business_id'], $roles);

        if (!$canView) {
            Response::error('Forbidden: you do not have access to this quotation.', 403, [], 'TENANT_FORBIDDEN');
        }

        Response::success([
            'quotation' => $quotation,
            'items' => $quotation['items'] ?? [],
        ]);
    }

    public function acceptQuotation(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $quotation = $this->quotationModel->findWithDetails($id);
        if ($quotation === null) {
            Response::error('Quotation not found.', 404, [], 'QUOTATION_NOT_FOUND');
        }

        $buyerBusinessId = $this->resolveBusinessIdForUser($authUser, (int) $quotation['buyer_business_id']);
        if (($quotation['status'] ?? '') !== 'submitted') {
            Response::error('Only submitted quotations can be accepted.', 422, [], 'INVALID_QUOTATION_STATUS');
        }

        $input = $this->getJsonBody();
        $sellerBusinessId = (int) $quotation['seller_business_id'];
        $this->verificationService->requireVerifiedBusiness($sellerBusinessId);

        $poItems = [];
        foreach ($quotation['items'] ?? [] as $item) {
            $poItems[] = [
                'product_id' => (int) ($item['product_id'] ?? 0),
                'variant_id' => null,
                'sku' => (string) ($item['product_sku'] ?? ('QUO-' . $item['id'])),
                'product_name' => (string) $item['item_name'],
                'hsn_code' => $item['hsn_code'] ?? null,
                'qty' => (int) $item['qty'],
                'unit_price' => (float) $item['unit_price'],
                'gst_rate' => (float) ($item['gst_rate'] ?? 0),
                'gst_amount' => (float) ($item['gst_amount'] ?? 0),
                'line_total' => (float) $item['line_total'],
            ];
        }

        $poId = Database::getInstance()->transaction(function () use ($id, $quotation, $buyerBusinessId, $sellerBusinessId, $authUser, $input, $poItems): int {
            $this->quotationModel->markAccepted($id);

            if (!empty($quotation['rfq_id'])) {
                $rfqId = (int) $quotation['rfq_id'];
                $this->quotationModel->rejectOtherQuotesForRfq($rfqId, $id);
                $this->rfqModel->update($rfqId, ['status' => 'awarded']);
            }

            $newPoId = $this->poModel->createWithItems([
                'buyer_business_id' => $buyerBusinessId,
                'seller_business_id' => $sellerBusinessId,
                'quotation_id' => $id,
                'created_by' => (int) $authUser['id'],
                'shipping_address_id' => !empty($input['delivery_address_id']) ? (int) $input['delivery_address_id'] : null,
                'subtotal' => (float) $quotation['subtotal'],
                'gst_amount' => (float) $quotation['gst_amount'],
                'shipping_amount' => (float) $quotation['shipping_amount'],
                'total_amount' => (float) $quotation['total_amount'],
                'payment_mode' => (string) ($input['payment_mode'] ?? 'prepaid'),
                'status' => 'accepted',
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : ('Generated from ' . $quotation['quotation_number']),
            ], $poItems);

            $this->inventoryService->reserveForPurchaseOrder($sellerBusinessId, $newPoId, $poItems);

            return $newPoId;
        });

        $po = $this->poModel->findWithDetails($poId);
        AuditLog::record((int) $authUser['id'], $buyerBusinessId, 'quotation.accepted', 'quotation', $id, null, [
            'purchase_order_id' => $poId,
            'po_number' => $po['po_number'] ?? null,
        ]);

        Response::success([
            'quotation' => $this->quotationModel->findWithDetails($id),
            'purchase_order' => $po,
        ], 'Quotation accepted and Purchase Order generated.', 201);
    }
}
