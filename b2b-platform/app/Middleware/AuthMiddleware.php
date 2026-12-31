<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Auth;
use App\Helpers\Response;

/**
 * Ensures request has a valid authenticated session or Bearer token.
 */
final class AuthMiddleware
{
    public static function handle(): array
    {
        $user = Auth::user();
        if ($user === null) {
            Response::error('Authentication required.', 401, [], 'UNAUTHORIZED');
        }

        return $user;
    }
}
