<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;

/**
 * Hardened session lifecycle manager enforcing strict cookies, UA binding,
 * idle/absolute expiration, and anti-fixation regeneration.
 */
final class SessionManager
{
    private int $idleTimeout;
    private int $absTimeout;

    public function __construct(?int $idleTimeout = null, ?int $absTimeout = null)
    {
        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'security.php';
        $this->idleTimeout = $idleTimeout ?? (int) $config['session']['idle_timeout'];
        $this->absTimeout = $absTimeout ?? (int) $config['session']['abs_timeout'];
    }

    /**
     * Initialize or resume the PHP session with hardened cookie flags and timeout checks.
     */
    public function start(Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'security.php';
        $secureSetting = strtolower((string) $config['session']['cookie_secure']);
        $isSecure = $secureSetting === 'true' || ($secureSetting === 'auto' && $request->isHttps());

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');
        ini_set('session.cookie_secure', $isSecure ? '1' : '0');

        session_name((string) $config['session']['name']);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        session_start();

        $this->validateSessionIntegrity();
    }

    /**
     * Establish an authenticated session state after primary credential check.
     *
     * @param array<string, mixed> $user
     */
    public function loginUser(array $user, bool $mfaVerified): void
    {
        session_regenerate_id(true);

        $now = time();
        $_SESSION['auth'] = [
            'user_id' => (int) $user['id'],
            'user_uuid' => (string) $user['user_uuid'],
            'role' => (string) $user['role'],
            'full_name' => (string) $user['full_name'],
            'mfa_verified' => $mfaVerified,
            'ua_hash' => AuditLogger::hashUserAgent(),
            'created_at' => $now,
            'last_activity' => $now,
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    /**
     * Mark MFA verification complete and rotate the session identifier.
     */
    public function markMfaVerified(): void
    {
        if (!isset($_SESSION['auth']) || !is_array($_SESSION['auth'])) {
            return;
        }

        session_regenerate_id(true);
        $_SESSION['auth']['mfa_verified'] = true;
        $_SESSION['auth']['last_activity'] = time();
    }

    /**
     * Destroy the current session cleanly and rotate session ID.
     */
    public function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Strict',
                ]
            );
        }

        session_regenerate_id(true);
        session_destroy();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentAuth(): ?array
    {
        $auth = $_SESSION['auth'] ?? null;
        return is_array($auth) ? $auth : null;
    }

    public function setFlash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public function consumeFlash(string $key): ?string
    {
        $msg = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($msg) ? $msg : null;
    }

    private function validateSessionIntegrity(): void
    {
        if (!isset($_SESSION['auth']) || !is_array($_SESSION['auth'])) {
            return;
        }

        $now = time();
        $createdAt = (int) ($_SESSION['auth']['created_at'] ?? 0);
        $lastActivity = (int) ($_SESSION['auth']['last_activity'] ?? 0);
        $expectedUa = (string) ($_SESSION['auth']['ua_hash'] ?? '');

        $expiredAbs = ($now - $createdAt) > $this->absTimeout;
        $expiredIdle = ($now - $lastActivity) > $this->idleTimeout;
        $uaMismatch = !hash_equals($expectedUa, AuditLogger::hashUserAgent());

        if ($expiredAbs || $expiredIdle || $uaMismatch) {
            $_SESSION = [];
            session_regenerate_id(true);
            return;
        }

        $_SESSION['auth']['last_activity'] = $now;
    }
}
