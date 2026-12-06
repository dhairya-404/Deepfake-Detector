<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Models\ApiKey;
use App\Services\AuditLogger;

/**
 * Authenticates external /api/v1/* requests via SHA-256 Bearer keys + sliding-window rate limits.
 */
final class ApiAuthMiddleware
{
    /** @var array<string, mixed>|null */
    public static ?array $actor = null;

    public static function handle(Request $request): void
    {
        $token = $request->bearerToken();
        if ($token === null) {
            Response::json(['error' => 'Missing Bearer API token.'], 401);
        }

        $record = (new ApiKey())->verifyBearer($token);
        if ($record === null) {
            (new AuditLogger())->log('API_KEY_INVALID', 'WARN', null, null, [
                'path' => $request->path(),
            ]);
            Response::json(['error' => 'Invalid or revoked API token.'], 401);
        }

        $rateLimit = (int) $record['rate_limit_per_min'];
        (new RateLimiter())->enforce('api:' . $record['api_key_id'], $rateLimit, 60);

        self::$actor = $record;
    }
}
