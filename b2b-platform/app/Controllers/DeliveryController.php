<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\PurchaseOrder;
use App\Models\ReturnDispute;
use App\Models\Shipment;
use App\Services\LogisticsService;
use App\Services\VerificationService;

/**
 * Shipments, Logistics Suitability, Goods Receipts, Returns & Disputes Controller
 */
final class DeliveryController extends BaseController
{
    private Shipment $shipmentModel;
    private PurchaseOrder $poModel;
    private ReturnDispute $returnDisputeModel;
    private LogisticsService $logisticsService;
    private VerificationService $verificationService;

    public function __construct(
        ?Shipment $shipmentModel = null,
        ?PurchaseOrder $poModel = null,
        ?ReturnDispute $returnDisputeModel = null,
        ?LogisticsService $logisticsService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->shipmentModel = $shipmentModel ?? new Shipment();
        $this->poModel = $poModel ?? new PurchaseOrder();
        $this->returnDisputeModel = $returnDisputeModel ?? new ReturnDispute();
        $this->logisticsService = $logisticsService ?? new LogisticsService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function listShipments(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $role = isset($_GET['role']) && in_array($_GET['role'], ['buyer', 'seller', 'all'], true)
            ? (string) $_GET['role']
            : 'all';
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->shipmentModel->listForBusiness($businessId, $role, $status, $page, $perPage);
        $result['delivery_partners'] = $this->shipmentModel->getDeliveryPartners();
        Response::success($result);
    }

    public function getShipment(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $shipment = $this->shipmentModel->findWithDetails($id);
        if ($shipment === null) {
            Response::error('Shipment not found.', 404, [], 'SHIPMENT_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $canView = $this->verificationService->userHasBusinessAccess($userId, (int) $shipment['buyer_business_id'], $roles)
            || $this->verificationService->userHasBusinessAccess($userId, (int) $shipment['seller_business_id'], $roles);

        if (!$canView) {
            Response::error('Forbidden: you do not have access to this shipment.', 403, [], 'TENANT_FORBIDDEN');
        }

        Response::success([
            'shipment' => $shipment,
            'items' => $shipment['items'] ?? [],
            'assignment' => $shipment['assignments'][0] ?? null,
            'goods_receipts' => $shipment['goods_receipts'] ?? [],
        ]);
    }

    public function createShipment(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'purchase_order_id' => 'required|integer|min:1',
            'warehouse_id' => 'nullable|integer|min:1',
            'delivery_partner_id' => 'nullable|integer|min:1',
            'vehicle_type' => 'nullable|string|max:50',
            'total_weight_kg' => 'required|numeric|min:0.1',
            'distance_km' => 'nullable|numeric|min:0',
            'tracking_number' => 'nullable|string|max:100',
            'carrier_name' => 'nullable|string|max:120',
            'items' => 'nullable|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $poId = (int) $input['purchase_order_id'];
        $po = $this->poModel->findWithDetails($poId);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $sellerBusinessId = $this->resolveBusinessIdForUser($authUser, (int) $po['seller_business_id']);
        $this->verificationService->requireVerifiedBusiness($sellerBusinessId);

        $vehicleType = (string) ($input['vehicle_type'] ?? 'mini_truck');
        $weightKg = (float) $input['total_weight_kg'];
        $distanceKm = (float) ($input['distance_km'] ?? 0);
        $dimensions = is_array($input['dimensions_cm'] ?? null) ? $input['dimensions_cm'] : null;

        $suitability = $this->logisticsService->validateVehicleSuitability($vehicleType, $weightKg, $distanceKm, $dimensions);
        if (!$suitability['suitable']) {
            Response::error(
                'Selected vehicle is not suitable for this shipment load.',
                422,
                ['vehicle_suitability' => $suitability['reasons'], 'recommended_vehicle' => $suitability['recommended_vehicle']],
                'UNSUITABLE_VEHICLE'
            );
        }

        $shipItems = (array) ($input['items'] ?? []);
        if ($shipItems === []) {
            foreach ($po['items'] ?? [] as $poi) {
                $shipItems[] = [
                    'purchase_order_item_id' => (int) $poi['id'],
                    'qty_shipped' => (int) $poi['qty'],
                ];
            }
        } else {
            foreach ($shipItems as &$si) {
                $si['purchase_order_item_id'] = (int) ($si['purchase_order_item_id'] ?? $si['po_item_id'] ?? 0);
                $si['qty_shipped'] = (int) ($si['qty_shipped'] ?? 1);
            }
            unset($si);
        }

        $partnerId = !empty($input['delivery_partner_id']) ? (int) $input['delivery_partner_id'] : null;

        $shipmentId = Database::getInstance()->transaction(function () use ($poId, $input, $shipItems, $partnerId): int {
            $sid = $this->shipmentModel->createWithItems([
                'purchase_order_id' => $poId,
                'warehouse_id' => !empty($input['warehouse_id']) ? (int) $input['warehouse_id'] : null,
                'tracking_number' => isset($input['tracking_number']) ? trim((string) $input['tracking_number']) : null,
                'carrier_name' => isset($input['carrier_name']) ? trim((string) $input['carrier_name']) : null,
                'eway_bill_number' => isset($input['eway_bill_number']) ? trim((string) $input['eway_bill_number']) : null,
                'status' => 'dispatched',
                'dispatched_at' => date('Y-m-d H:i:s'),
            ], $shipItems);

            if ($partnerId !== null) {
                $this->shipmentModel->assignDeliveryPartner($sid, $partnerId);
            }

            if ($this->poModel->canTransition((string) ($this->poModel->findById($poId)['status'] ?? ''), 'dispatched')) {
                $this->poModel->transitionStatus($poId, 'dispatched');
            }

            return $sid;
        });

        $shipment = $this->shipmentModel->findWithDetails($shipmentId);
        AuditLog::record((int) $authUser['id'], $sellerBusinessId, 'shipment.dispatched', 'shipment', $shipmentId, null, [
            'po_id' => $poId,
            'vehicle_type' => $vehicleType,
            'total_weight_kg' => $weightKg,
        ]);

        Response::success([
            'shipment' => $shipment,
            'assignment' => $shipment['assignments'][0] ?? null,
            'vehicle_validation' => $suitability,
        ], 'Shipment created and dispatched.', 201);
    }

    public function createGoodsReceipt(int $shipmentId): never
    {
        $authUser = AuthMiddleware::handle();
        $shipment = $this->shipmentModel->findWithDetails($shipmentId);
        if ($shipment === null) {
            Response::error('Shipment not found.', 404, [], 'SHIPMENT_NOT_FOUND');
        }

        $buyerBusinessId = $this->resolveBusinessIdForUser($authUser, (int) $shipment['buyer_business_id']);
        $input = $this->getJsonBody();

        $rawCondition = (string) ($input['condition_status'] ?? $input['status'] ?? 'accepted');
        $grnStatus = match ($rawCondition) {
            'good', 'accepted' => 'accepted',
            'partial_damage', 'partially_accepted' => 'partially_accepted',
            'rejected' => 'rejected',
            default => 'accepted',
        };
        $remarks = isset($input['remarks']) ? trim((string) $input['remarks']) : (isset($input['received_qty_notes']) ? trim((string) $input['received_qty_notes']) : null);

        $grnId = Database::getInstance()->transaction(function () use ($shipment, $shipmentId, $authUser, $grnStatus, $remarks): int {
            $gid = $this->shipmentModel->createGoodsReceipt(
                (int) $shipment['purchase_order_id'],
                $shipmentId,
                (int) $authUser['id'],
                $grnStatus,
                $remarks
            );

            $this->shipmentModel->update($shipmentId, [
                'status' => $grnStatus === 'rejected' ? 'returned' : 'delivered',
                'delivered_at' => date('Y-m-d H:i:s'),
            ]);

            $poId = (int) $shipment['purchase_order_id'];
            $po = $this->poModel->findById($poId);
            if ($po !== null && $this->poModel->canTransition((string) $po['status'], 'delivered')) {
                $this->poModel->transitionStatus($poId, 'delivered');
            }

            return $gid;
        });

        AuditLog::record((int) $authUser['id'], $buyerBusinessId, 'goods_receipt.created', 'goods_receipt', $grnId, null, [
            'shipment_id' => $shipmentId,
            'status' => $grnStatus,
        ]);

        Response::success([
            'goods_receipt_id' => $grnId,
            'status' => $grnStatus,
            'shipment' => $this->shipmentModel->findWithDetails($shipmentId),
        ], 'Goods receipt recorded.', 201);
    }

    public function createReturn(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'purchase_order_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:3|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $po = $this->poModel->findById((int) $input['purchase_order_id']);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $buyerBusinessId = $this->resolveBusinessIdForUser($authUser, (int) $po['buyer_business_id']);
        $returnId = $this->returnDisputeModel->createReturn([
            'purchase_order_id' => (int) $po['id'],
            'buyer_business_id' => $buyerBusinessId,
            'seller_business_id' => (int) $po['seller_business_id'],
            'reason' => trim((string) $input['reason']),
            'status' => 'requested',
        ]);

        AuditLog::record((int) $authUser['id'], $buyerBusinessId, 'return.requested', 'return', $returnId, null, [
            'purchase_order_id' => (int) $po['id'],
            'reason' => trim((string) $input['reason']),
        ]);

        Response::success(['return' => ['id' => $returnId, 'purchase_order_id' => (int) $po['id'], 'status' => 'requested']], 'Return request submitted.', 201);
    }

    public function listDisputes(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->returnDisputeModel->listDisputes($businessId, $status, $page, $perPage);
        Response::success($result);
    }

    public function createDispute(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'purchase_order_id' => 'required|integer|min:1',
            'category' => 'required|in:quality,short_delivery,damaged,pricing,delayed_dispatch,other',
            'description' => 'required|string|min:5|max:2000',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $po = $this->poModel->findById((int) $input['purchase_order_id']);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $isBuyer = $this->verificationService->userHasBusinessAccess($userId, (int) $po['buyer_business_id'], $roles);
        $isSeller = $this->verificationService->userHasBusinessAccess($userId, (int) $po['seller_business_id'], $roles);

        if (!$isBuyer && !$isSeller) {
            Response::error('Forbidden: you do not have access to this purchase order.', 403, [], 'TENANT_FORBIDDEN');
        }

        $raisedBy = $isBuyer ? (int) $po['buyer_business_id'] : (int) $po['seller_business_id'];
        $against = $isBuyer ? (int) $po['seller_business_id'] : (int) $po['buyer_business_id'];

        $disputeId = $this->returnDisputeModel->createDispute([
            'purchase_order_id' => (int) $po['id'],
            'raised_by_business_id' => $raisedBy,
            'against_business_id' => $against,
            'category' => (string) $input['category'],
            'description' => trim((string) $input['description']),
            'status' => 'open',
        ]);

        AuditLog::record($userId, $raisedBy, 'dispute.created', 'dispute', $disputeId, null, [
            'purchase_order_id' => (int) $po['id'],
            'category' => (string) $input['category'],
        ]);

        Response::success(['dispute' => $this->returnDisputeModel->findById($disputeId)], 'Dispute raised successfully.', 201);
    }
}
