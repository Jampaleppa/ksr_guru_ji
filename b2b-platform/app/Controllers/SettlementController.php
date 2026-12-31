<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Models\PurchaseOrder;
use App\Models\Settlement;

/**
 * Seller Settlements & Payout Release Controller (Admin RBAC + AuditLog)
 */
final class SettlementController extends BaseController
{
    private const ADMIN_ROLES = ['admin', 'super_admin', 'verifier'];

    private Settlement $settlementModel;
    private PurchaseOrder $poModel;

    public function __construct(?Settlement $settlementModel = null, ?PurchaseOrder $poModel = null)
    {
        $this->settlementModel = $settlementModel ?? new Settlement();
        $this->poModel = $poModel ?? new PurchaseOrder();
    }

    public function listSettlements(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), self::ADMIN_ROLES) !== [];
        $sellerBusinessId = $isAdmin
            ? $this->getQueryInt('seller_business_id')
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->settlementModel->listSettlements($sellerBusinessId, $status, $page, $perPage);
        Response::success($result);
    }

    public function createSettlement(): never
    {
        $admin = RoleMiddleware::handle(self::ADMIN_ROLES);
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'seller_business_id' => 'required|integer|min:1',
            'purchase_order_id' => 'required|integer|min:1',
            'gross_amount' => 'required|numeric|min:0.01',
            'platform_fee' => 'nullable|numeric|min:0',
            'tds_amount' => 'nullable|numeric|min:0',
            'net_payout' => 'nullable|numeric|min:0',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $po = $this->poModel->findById((int) $input['purchase_order_id']);
        if ($po === null || (int) $po['seller_business_id'] !== (int) $input['seller_business_id']) {
            Response::error('Purchase order not found for the specified seller.', 404, [], 'PO_NOT_FOUND');
        }

        $settlementId = $this->settlementModel->createSettlement($input);
        $settlement = $this->settlementModel->findById($settlementId);

        AuditLog::record(
            (int) $admin['id'],
            (int) $input['seller_business_id'],
            'settlement.created',
            'seller_settlement',
            $settlementId,
            null,
            $settlement
        );

        Response::success(['settlement' => $settlement], 'Seller settlement created.', 201);
    }

    public function releaseSettlement(int $id): never
    {
        $admin = RoleMiddleware::handle(self::ADMIN_ROLES);
        $existing = $this->settlementModel->findById($id);
        if ($existing === null) {
            Response::error('Settlement not found.', 404, [], 'SETTLEMENT_NOT_FOUND');
        }

        $input = $this->getJsonBody();
        $ref = trim((string) ($input['utr_number'] ?? $input['reference_number'] ?? ''));
        if ($ref === '') {
            Response::error('utr_number or reference_number is required.', 422, ['utr_number' => ['UTR/Reference number is required.']], 'VALIDATION_ERROR');
        }

        $released = Database::getInstance()->transaction(function () use ($id, $admin, $ref, $existing): bool {
            $ok = $this->settlementModel->releaseSettlement($id, (int) $admin['id'], $ref);
            if ($ok) {
                AuditLog::record(
                    (int) $admin['id'],
                    (int) $existing['seller_business_id'],
                    'settlement.released',
                    'seller_settlement',
                    $id,
                    ['status' => $existing['status'], 'utr_number' => $existing['utr_number'] ?? null],
                    ['status' => 'paid', 'utr_number' => $ref]
                );
            }
            return $ok;
        });

        if (!$released) {
            Response::error('Settlement could not be released (already paid or on hold).', 422, [], 'SETTLEMENT_RELEASE_FAILED');
        }

        Response::success(['settlement' => $this->settlementModel->findById($id)], 'Settlement payout released.');
    }
}
