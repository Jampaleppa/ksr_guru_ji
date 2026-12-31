<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Response;

/**
 * Role-Based Access Control Middleware
 */
final class RoleMiddleware
{
    /**
     * @param array<int, string> $allowedRoles
     */
    public static function handle(array $allowedRoles): array
    {
        $user = AuthMiddleware::handle();
        $userRoles = $user['roles'] ?? [];

        if ($allowedRoles === []) {
            return $user;
        }

        foreach ($allowedRoles as $role) {
            if (in_array($role, $userRoles, true)) {
                return $user;
            }
        }

        Response::error(
            'Forbidden: insufficient role permissions.',
            403,
            ['required_roles' => $allowedRoles],
            'FORBIDDEN'
        );
    }
}
