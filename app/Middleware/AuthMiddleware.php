<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\SessionManager;

/**
 * Enforces an authenticated web session with completed MFA verification.
 */
final class AuthMiddleware
{
    public static function handle(Request $request): void
    {
        $auth = (new SessionManager())->currentAuth();
        if ($auth === null) {
            if ($request->expectsJson()) {
                Response::json(['error' => 'Authentication required.'], 401);
            }
            Response::redirect('/login');
        }

        if (($auth['mfa_verified'] ?? false) !== true) {
            if ($request->expectsJson()) {
                Response::json(['error' => 'Two-factor authentication verification required.'], 401);
            }
            Response::redirect('/mfa-verify');
        }
    }
}
