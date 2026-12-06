<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuditLogger;

/**
 * Synchronizer-token CSRF protection for state-changing web requests.
 */
final class CsrfGuard
{
    /**
     * Return (or lazily initialize) the per-session 256-bit CSRF token.
     */
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Render a hidden HTML form input containing the active CSRF token.
     */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . Response::e(self::token()) . '">';
    }

    /**
     * Middleware verifying the CSRF token on POST/PUT/DELETE requests.
     */
    public static function verify(Request $request): void
    {
        if (!in_array($request->method(), ['POST', 'PUT', 'DELETE'], true)) {
            return;
        }

        $sessionToken = $_SESSION['csrf_token'] ?? '';
        $submitted = $request->header('X-CSRF-TOKEN', '');
        if ($submitted === '') {
            $rawField = $request->input('_csrf_token', '');
            $submitted = is_string($rawField) ? $rawField : '';
        }

        if (!is_string($sessionToken) || $sessionToken === '' || $submitted === '' || !hash_equals($sessionToken, $submitted)) {
            $uid = isset($_SESSION['auth']['user_id']) ? (int) $_SESSION['auth']['user_id'] : null;
            (new AuditLogger())->log('CSRF_VALIDATION_FAILED', 'WARN', $uid, null, [
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            if ($request->expectsJson()) {
                Response::json(['error' => 'Invalid or missing CSRF token.'], 403);
            }

            Response::html('<h1>403 Forbidden - Invalid Security Token</h1>', 403);
        }
    }
}
