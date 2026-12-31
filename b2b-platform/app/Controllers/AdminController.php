<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\RoleMiddleware;
use App\Models\BusinessProfile;

/**
 * Admin Verification & Governance Controller (RBAC + AuditLog)
 */
final class AdminController extends BaseController
{
    private const ADMIN_ROLES = ['admin', 'super_admin', 'verifier'];

    private BusinessProfile $businessModel;

    public function __construct(?BusinessProfile $businessModel = null)
    {
        $this->businessModel = $businessModel ?? new BusinessProfile();
    }

    public function listBusinesses(): never
    {
        RoleMiddleware::handle(self::ADMIN_ROLES);
        [$page, $perPage] = $this->getPagination();
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        if ($status !== null && $status !== '' && !in_array($status, ['pending', 'under_review', 'approved', 'rejected', 'suspended'], true)) {
            Response::error('Invalid verification status filter.', 422, ['status' => ['Unsupported status.']], 'VALIDATION_ERROR');
        }

        $result = $this->businessModel->listByStatus($status, $page, $perPage);
        Response::success($result);
    }

    public function approveBusiness(int $id): never
    {
        $admin = RoleMiddleware::handle(self::ADMIN_ROLES);
        $input = $this->getJsonBody();
        $notes = isset($input['notes']) ? trim((string) $input['notes']) : 'Approved by compliance team';

        $this->transitionBusinessStatus($id, 'approved', (int) $admin['id'], $notes, 'admin.business_approved');
    }

    public function rejectBusiness(int $id): never
    {
        $admin = RoleMiddleware::handle(self::ADMIN_ROLES);
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'reason' => 'required|string|min:3|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Rejection reason is required.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $reason = trim((string) $input['reason']);
        $this->transitionBusinessStatus($id, 'rejected', (int) $admin['id'], $reason, 'admin.business_rejected');
    }

    public function suspendBusiness(int $id): never
    {
        $admin = RoleMiddleware::handle(self::ADMIN_ROLES);
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'reason' => 'required|string|min:3|max:500',
        ]);
        if ($v->fails()) {
            Response::error('Suspension reason is required.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $reason = trim((string) $input['reason']);
        $this->transitionBusinessStatus($id, 'suspended', (int) $admin['id'], $reason, 'admin.business_suspended');
    }

    private function transitionBusinessStatus(
        int $businessId,
        string $newStatus,
        int $adminId,
        string $notes,
        string $auditAction
    ): never {
        $existing = $this->businessModel->findById($businessId);
        if ($existing === null) {
            Response::error('Business profile not found.', 404, [], 'BUSINESS_NOT_FOUND');
        }

        Database::getInstance()->transaction(function () use ($businessId, $newStatus, $adminId, $notes, $existing, $auditAction): void {
            $this->businessModel->updateVerificationStatus($businessId, $newStatus, $adminId, $notes);

            AuditLog::record(
                $adminId,
                $businessId,
                $auditAction,
                'business_profile',
                $businessId,
                [
                    'verification_status' => $existing['verification_status'] ?? null,
                    'status' => $existing['status'] ?? null,
                ],
                [
                    'verification_status' => $newStatus,
                    'notes' => $notes,
                ]
            );
        });

        Response::success(
            ['business' => $this->businessModel->findById($businessId)],
            "Business status updated to {$newStatus}."
        );
    }
}
