<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\CsrfGuard;
use App\Middleware\RateLimiter;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PasswordPolicy;
use App\Services\SessionManager;
use App\Services\TotpService;
use InvalidArgumentException;

/**
 * Handles NIST SP 800-63B registration, Argon2id login, brute-force lockouts,
 * TOTP 2FA verification/enrollment, and hardened logout.
 */
final class AuthController
{
    private User $users;
    private SessionManager $session;
    private AuditLogger $audit;

    public function __construct()
    {
        $this->users = new User();
        $this->session = new SessionManager();
        $this->audit = new AuditLogger();
    }

    public function showLogin(Request $request): never
    {
        if (($auth = $this->session->currentAuth()) !== null) {
            if (($auth['mfa_verified'] ?? false) === true) {
                Response::redirect('/dashboard');
            }
            Response::redirect('/mfa-verify');
        }

        Response::view('auth/login', [
            'title' => 'Sign In — Deepfake Shield',
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'error' => $this->session->consumeFlash('error'),
            'success' => $this->session->consumeFlash('success'),
        ]);
    }

    public function login(Request $request): never
    {
        $ip = AuditLogger::resolveClientIp();
        (new RateLimiter())->enforce('web_login:' . $ip, 20, 60);

        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($email === '' || $password === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->session->setFlash('error', 'Invalid credentials.');
            Response::redirect('/login');
        }

        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'security.php';
        $maxAttempts = (int) $config['auth']['max_login_attempts'];
        $lockoutSeconds = (int) $config['auth']['lockout_seconds'];

        $user = $this->users->findByEmail($email);

        if ($user !== null && !empty($user['locked_until'])) {
            $lockedTs = strtotime((string) $user['locked_until'] . ' UTC');
            if ($lockedTs !== false && $lockedTs > time()) {
                $this->users->logAttempt($email, $ip, false);
                $this->audit->log('AUTH_LOGIN_BLOCKED_LOCKED', 'WARN', (int) $user['id'], (string) $user['user_uuid']);
                $this->session->setFlash('error', 'Account temporarily locked due to repeated failed attempts. Retry in 15 minutes.');
                Response::redirect('/login');
            }
        }

        if ($user === null || (int) $user['is_active'] !== 1 || !PasswordPolicy::verify($password, (string) $user['password_hash'])) {
            $this->users->logAttempt($email, $ip, false);
            $failures = $this->users->recentIpFailures($ip, $lockoutSeconds);

            if ($user !== null) {
                $this->users->recordFailedLogin((int) $user['id'], $maxAttempts, $lockoutSeconds);
                $this->audit->log('AUTH_LOGIN_FAILED', 'WARN', (int) $user['id'], (string) $user['user_uuid']);
            } else {
                $this->audit->log('AUTH_LOGIN_FAILED_UNKNOWN', 'INFO', null, null, ['email_hash' => User::hashEmail($email)]);
            }

            // Exponential backoff capped at 1.5s to slow credential stuffing
            usleep(min(1500000, 150000 * (2 ** min($failures, 4))));
            $this->session->setFlash('error', 'Invalid email or passphrase.');
            Response::redirect('/login');
        }

        $this->users->logAttempt($email, $ip, true);
        $this->users->resetLoginFailures((int) $user['id']);

        $totpEnabled = (int) $user['totp_enabled'] === 1;
        $requiresMfa = $totpEnabled || in_array((string) $user['role'], ['analyst', 'admin'], true);

        $this->session->loginUser($user, !$requiresMfa);
        $this->audit->log('AUTH_PRIMARY_SUCCESS', 'INFO', (int) $user['id'], (string) $user['user_uuid'], [
            'mfa_required' => $requiresMfa,
        ]);

        if ($totpEnabled) {
            Response::redirect('/mfa-verify');
        }

        if ($requiresMfa) {
            $this->session->setFlash('info', 'Analyst and Administrator accounts require TOTP Two-Factor Authentication enrollment.');
            Response::redirect('/mfa-setup');
        }

        Response::redirect('/dashboard');
    }

    public function showRegister(Request $request): never
    {
        if (($auth = $this->session->currentAuth()) !== null && ($auth['mfa_verified'] ?? false) === true) {
            Response::redirect('/dashboard');
        }

        Response::view('auth/register', [
            'title' => 'Register Analyst Account — Deepfake Shield',
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'error' => $this->session->consumeFlash('error'),
        ]);
    }

    public function register(Request $request): never
    {
        $ip = AuditLogger::resolveClientIp();
        (new RateLimiter())->enforce('web_register:' . $ip, 10, 60);

        $fullName = trim((string) $request->input('full_name', ''));
        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirm', '');

        if ($fullName === '' || mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 120) {
            $this->session->setFlash('error', 'Full name must be between 2 and 120 characters.');
            Response::redirect('/register');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->session->setFlash('error', 'Please enter a valid email address.');
            Response::redirect('/register');
        }

        if (!hash_equals($password, $confirm)) {
            $this->session->setFlash('error', 'Passphrases do not match.');
            Response::redirect('/register');
        }

        try {
            PasswordPolicy::validate($password, $email, $fullName);
        } catch (InvalidArgumentException $e) {
            $this->session->setFlash('error', $e->getMessage());
            Response::redirect('/register');
        }

        if ($this->users->findByEmail($email) !== null) {
            $this->session->setFlash('error', 'An account with that email address already exists.');
            Response::redirect('/register');
        }

        $userUuid = $this->users->create($fullName, $email, $password, 'user');
        $this->audit->log('AUTH_USER_REGISTERED', 'INFO', null, $userUuid);

        $this->session->setFlash('success', 'Account created. Sign in with your passphrase.');
        Response::redirect('/login');
    }

    public function showMfaVerify(Request $request): never
    {
        $auth = $this->session->currentAuth();
        if ($auth === null) {
            Response::redirect('/login');
        }
        if (($auth['mfa_verified'] ?? false) === true) {
            Response::redirect('/dashboard');
        }

        $user = $this->users->findById((int) $auth['user_id']);
        if ($user === null || (int) $user['totp_enabled'] !== 1) {
            Response::redirect('/mfa-setup');
        }

        Response::view('auth/mfa_verify', [
            'title' => 'Two-Factor Verification — Deepfake Shield',
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'error' => $this->session->consumeFlash('error'),
        ]);
    }

    public function verifyMfa(Request $request): never
    {
        $auth = $this->session->currentAuth();
        if ($auth === null) {
            Response::redirect('/login');
        }

        $ip = AuditLogger::resolveClientIp();
        (new RateLimiter())->enforce('web_mfa:' . $auth['user_id'] . ':' . $ip, 10, 60);

        $user = $this->users->findById((int) $auth['user_id']);
        if ($user === null || empty($user['totp_secret_enc'])) {
            Response::redirect('/mfa-setup');
        }

        $code = trim((string) $request->input('code', ''));
        $recoveryCode = trim((string) $request->input('recovery_code', ''));

        $verified = false;
        $methodUsed = 'totp';

        if ($code !== '') {
            $totp = new TotpService();
            $secret = $totp->decryptSecret((string) $user['totp_secret_enc']);
            $verified = $totp->verifyCode($secret, $code);
        } elseif ($recoveryCode !== '') {
            $methodUsed = 'recovery_code';
            $verified = $this->users->consumeRecoveryCode((int) $user['id'], $recoveryCode);
        }

        if (!$verified) {
            $this->audit->log('AUTH_MFA_FAILED', 'WARN', (int) $user['id'], (string) $user['user_uuid'], [
                'method' => $methodUsed,
            ]);
            $this->session->setFlash('error', 'Invalid authentication or recovery code.');
            Response::redirect('/mfa-verify');
        }

        $this->session->markMfaVerified();
        $this->audit->log('AUTH_MFA_VERIFIED', 'INFO', (int) $user['id'], (string) $user['user_uuid'], [
            'method' => $methodUsed,
        ]);

        Response::redirect('/dashboard');
    }

    public function showMfaSetup(Request $request): never
    {
        $auth = $this->session->currentAuth();
        if ($auth === null) {
            Response::redirect('/login');
        }

        $user = $this->users->findById((int) $auth['user_id']);
        if ($user === null) {
            Response::redirect('/login');
        }

        $totp = new TotpService();
        $secret = $_SESSION['pending_totp_secret'] ?? $totp->generateSecret();
        $_SESSION['pending_totp_secret'] = $secret;

        Response::view('auth/mfa_setup', [
            'title' => 'Configure TOTP 2FA — Deepfake Shield',
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'secret' => $secret,
            'otpauthUri' => $totp->provisioningUri($secret, (string) $user['email']),
            'totpEnabled' => (int) $user['totp_enabled'] === 1,
            'recoveryCodes' => $_SESSION['new_recovery_codes'] ?? null,
            'info' => $this->session->consumeFlash('info'),
            'error' => $this->session->consumeFlash('error'),
        ]);
    }

    public function enableMfa(Request $request): never
    {
        $auth = $this->session->currentAuth();
        if ($auth === null) {
            Response::redirect('/login');
        }

        $pendingSecret = (string) ($_SESSION['pending_totp_secret'] ?? '');
        $code = trim((string) $request->input('code', ''));

        $totp = new TotpService();
        if ($pendingSecret === '' || !$totp->verifyCode($pendingSecret, $code)) {
            $this->session->setFlash('error', 'Invalid 6-digit verification code. Confirm your authenticator clock is synced.');
            Response::redirect('/mfa-setup');
        }

        $recovery = $totp->generateRecoveryCodes(8);
        $this->users->enableTotp((int) $auth['user_id'], $pendingSecret, $recovery['hashes']);
        unset($_SESSION['pending_totp_secret']);
        $_SESSION['new_recovery_codes'] = $recovery['plaintext'];

        $this->session->markMfaVerified();
        $this->audit->log('AUTH_MFA_ENABLED', 'INFO', (int) $auth['user_id'], (string) $auth['user_uuid']);

        Response::view('auth/mfa_setup', [
            'title' => 'Two-Factor Enabled — Deepfake Shield',
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'secret' => null,
            'otpauthUri' => null,
            'totpEnabled' => true,
            'recoveryCodes' => $recovery['plaintext'],
            'info' => 'Two-Factor Authentication enabled. Save these 8 single-use recovery codes securely—they will not be shown again.',
            'error' => null,
        ]);
    }

    public function logout(Request $request): never
    {
        $auth = $this->session->currentAuth();
        if ($auth !== null) {
            $this->audit->log('AUTH_LOGOUT', 'INFO', (int) $auth['user_id'], (string) $auth['user_uuid']);
        }
        $this->session->destroy();
        Response::redirect('/login');
    }
}
