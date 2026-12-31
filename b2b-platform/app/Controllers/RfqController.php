<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Rfq;
use App\Services\VerificationService;

/**
 * Request for Quotation (RFQ) Controller
 */
final class RfqController extends BaseController
{
    private Rfq $rfqModel;
    private VerificationService $verificationService;

    public function __construct(?Rfq $rfqModel = null, ?VerificationService $verificationService = null)
    {
        $this->rfqModel = $rfqModel ?? new Rfq();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function createRfq(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $businessId = $this->resolveBusinessIdForUser(
            $authUser,
            isset($input['business_id']) ? (int) $input['business_id'] : null
        );

        $v = Validator::make($input, [
            'title' => 'required|string|min:3|max:200',
            'required_by_date' => 'nullable|string|max:20',
            'delivery_address_id' => 'nullable|integer|min:1',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array',
            'supplier_ids' => 'nullable|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $items = (array) ($input['items'] ?? []);
        foreach ($items as $idx => $item) {
            if (!is_array($item) || empty($item['item_name']) || (int) ($item['requested_qty'] ?? 0) < 1) {
                Response::error("RFQ item at index {$idx} requires item_name and requested_qty >= 1.", 422, [], 'VALIDATION_ERROR');
            }
        }

        $supplierIds = array_values(array_filter(array_map('intval', (array) ($input['supplier_ids'] ?? []))));

        $rfqId = Database::getInstance()->transaction(function () use ($input, $items, $supplierIds, $businessId, $authUser): int {
            return $this->rfqModel->createWithItems([
                'buyer_business_id' => $businessId,
                'created_by' => (int) $authUser['id'],
                'title' => trim((string) $input['title']),
                'delivery_address_id' => !empty($input['delivery_address_id']) ? (int) $input['delivery_address_id'] : null,
                'required_by_date' => !empty($input['required_by_date']) ? trim((string) $input['required_by_date']) : null,
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
                'status' => 'open',
            ], $items, $supplierIds);
        });

        $rfq = $this->rfqModel->findWithDetails($rfqId);
        AuditLog::record((int) $authUser['id'], $businessId, 'rfq.created', 'rfq', $rfqId, null, [
            'rfq_number' => $rfq['rfq_number'] ?? null,
            'items_count' => count($items),
            'suppliers_count' => count($supplierIds),
        ]);

        Response::success([
            'rfq' => $rfq,
            'items' => $rfq['items'] ?? [],
            'suppliers' => $rfq['suppliers'] ?? [],
        ], 'RFQ created successfully.', 201);
    }

    public function listRfqs(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $role = isset($_GET['role']) && in_array($_GET['role'], ['buyer', 'seller'], true) ? (string) $_GET['role'] : 'buyer';
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->rfqModel->listForBusiness($businessId, $role, $status, $page, $perPage);
        Response::success($result);
    }

    public function getRfq(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $rfq = $this->rfqModel->findWithDetails($id);
        if ($rfq === null) {
            Response::error('RFQ not found.', 404, [], 'RFQ_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $hasBuyerAccess = $this->verificationService->userHasBusinessAccess($userId, (int) $rfq['buyer_business_id'], $roles);
        $hasSupplierAccess = false;
        foreach ($rfq['suppliers'] ?? [] as $sup) {
            if ($this->verificationService->userHasBusinessAccess($userId, (int) $sup['supplier_business_id'], $roles)) {
                $hasSupplierAccess = true;
                break;
            }
        }

        if (!$hasBuyerAccess && !$hasSupplierAccess) {
            Response::error('Forbidden: you do not have access to this RFQ.', 403, [], 'TENANT_FORBIDDEN');
        }

        Response::success([
            'rfq' => $rfq,
            'items' => $rfq['items'] ?? [],
            'suppliers' => $rfq['suppliers'] ?? [],
            'quotations' => $rfq['quotations'] ?? [],
        ]);
    }
}
