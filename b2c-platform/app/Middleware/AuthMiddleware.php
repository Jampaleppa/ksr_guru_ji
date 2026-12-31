<?php
declare(strict_types=1);

namespace B2C\Middleware;

use B2C\Helpers\Auth;
use B2C\Helpers\Response;

/**
 * Ensures B2C request has a valid authenticated customer session or Bearer token.
 */
final class AuthMiddleware
{
    public static function handle(): array
    {
        $customer = Auth::customer();
        if ($customer === null) {
            Response::error('Authentication required.', 401, [], 'UNAUTHORIZED');
        }
        return $customer;
    }
}
