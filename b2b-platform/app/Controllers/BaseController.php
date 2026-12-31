<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Response;
use App\Models\BusinessProfile;
use App\Services\VerificationService;

/**
 * Shared Base Controller Utilities (JSON parsing, pagination, tenant resolution)
 */
abstract class BaseController
{
    protected function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return is_array($_POST) ? $_POST : [];
    }

    protected function getPagination(int $defaultPerPage = 20): array
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? $defaultPerPage)));
        return [$page, $perPage];
    }

    protected function getQueryInt(string $key): ?int
    {
        if (!isset($_GET[$key]) || $_GET[$key] === '') {
            return null;
        }
        return (int) $_GET[$key];
    }

    /**
     * Resolve and authorize the tenant business_id for the authenticated user.
     */
    protected function resolveBusinessIdForUser(array $authUser, ?int $requestedBusinessId = null): int
    {
        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $verificationService = new VerificationService();

        if ($requestedBusinessId !== null && $requestedBusinessId > 0) {
            if (!$verificationService->userHasBusinessAccess($userId, $requestedBusinessId, $roles)) {
                Response::error('Forbidden: you do not have access to this business.', 403, [], 'TENANT_FORBIDDEN');
            }
            return $requestedBusinessId;
        }

        if (!empty($authUser['business_id'])) {
            $bid = (int) $authUser['business_id'];
            if ($verificationService->userHasBusinessAccess($userId, $bid, $roles)) {
                return $bid;
            }
        }

        $businessModel = new BusinessProfile();
        $business = $businessModel->findByUserId($userId);
        if ($business === null) {
            Response::error('No business profile linked to your account. Please register a business first.', 404, [], 'BUSINESS_NOT_FOUND');
        }

        return (int) $business['id'];
    }
}
