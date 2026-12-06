<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuditLogger;
use App\Services\SessionManager;

/**
 * Deny-by-default Role-Based Access Control middleware.
 */
final class RoleMiddleware
{
    /**
     * @param array<int, string> $allowedRoles
     */
    public static function requireRoles(array $allowedRoles): callable
    {
        return static function (Request $request) use ($allowedRoles): void {
            $auth = (new SessionManager())->currentAuth();
            $role = is_array($auth) ? (string) ($auth['role'] ?? '') : '';

            if ($auth === null || !in_array($role, $allowedRoles, true)) {
                $uid = is_array($auth) ? (int) ($auth['user_id'] ?? 0) : null;
                (new AuditLogger())->log('RBAC_ACCESS_DENIED', 'WARN', $uid ?: null, null, [
                    'path' => $request->path(),
                    'required_roles' => $allowedRoles,
                    'actual_role' => $role,
                ]);

                if ($request->expectsJson()) {
                    Response::json(['error' => 'Forbidden: insufficient role privileges.'], 403);
                }
                Response::html('<h1>403 Forbidden - Insufficient Privileges</h1>', 403);
            }
        };
    }
}
