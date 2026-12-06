<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Services\EnvLoader;

/**
 * Enforces HTTP security headers and production PHP error isolation.
 */
final class SecurityHeaders
{
    public static function apply(Request $request): void
    {
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');
        @ini_set('log_errors', '1');

        $storageRoot = EnvLoader::get('STORAGE_ROOT', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage');
        @ini_set('error_log', $storageRoot . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php_errors.log');

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }

        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none';");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if ($request->isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
