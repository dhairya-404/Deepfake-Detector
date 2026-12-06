<?php

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\MediaStreamController;
use App\Controllers\ScanController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfGuard;
use App\Middleware\RoleMiddleware;
use App\Services\SessionManager;

return static function (Router $router): void {
    $csrf = static fn (Request $req) => CsrfGuard::verify($req);
    $auth = static fn (Request $req) => AuthMiddleware::handle($req);
    $analystOrAdmin = RoleMiddleware::requireRoles(['analyst', 'admin']);
    $adminOnly = RoleMiddleware::requireRoles(['admin']);

    $router->get('/', static function (): never {
        $current = (new SessionManager())->currentAuth();
        if ($current !== null && ($current['mfa_verified'] ?? false) === true) {
            Response::redirect('/dashboard');
        }
        Response::redirect('/login');
    });

    // Authentication & TOTP MFA
    $router->get('/login', static fn (Request $r) => (new AuthController())->showLogin($r));
    $router->post('/login', static fn (Request $r) => (new AuthController())->login($r), [$csrf]);
    $router->get('/register', static fn (Request $r) => (new AuthController())->showRegister($r));
    $router->post('/register', static fn (Request $r) => (new AuthController())->register($r), [$csrf]);
    $router->get('/mfa-verify', static fn (Request $r) => (new AuthController())->showMfaVerify($r));
    $router->post('/mfa-verify', static fn (Request $r) => (new AuthController())->verifyMfa($r), [$csrf]);
    $router->get('/mfa-setup', static fn (Request $r) => (new AuthController())->showMfaSetup($r));
    $router->post('/mfa-setup', static fn (Request $r) => (new AuthController())->enableMfa($r), [$csrf]);
    $router->post('/logout', static fn (Request $r) => (new AuthController())->logout($r), [$csrf]);

    // Forensic Workbench & Scan Lifecycle
    $router->get('/dashboard', static fn (Request $r) => (new ScanController())->dashboard($r), [$auth]);
    $router->get('/history', static fn (Request $r) => (new ScanController())->history($r), [$auth]);
    $router->post('/scans/upload', static fn (Request $r) => (new ScanController())->upload($r), [$auth, $csrf]);
    $router->get('/scans/{jobUuid}/status', static fn (Request $r, array $p) => (new ScanController())->status($r, $p), [$auth]);
    $router->get('/scans/{jobUuid}', static fn (Request $r, array $p) => (new ScanController())->report($r, $p), [$auth]);
    $router->post('/scans/{jobUuid}/annotate', static fn (Request $r, array $p) => (new ScanController())->annotate($r, $p), [$auth, $analystOrAdmin, $csrf]);
    $router->get('/scans/{jobUuid}/certificate', static fn (Request $r, array $p) => (new ScanController())->downloadCertificate($r, $p), [$auth]);

    // Authenticated Media & Forensic Artifact Streaming
    $router->get('/stream/{type}/{jobUuid}', static fn (Request $r, array $p) => (new MediaStreamController())->stream($r, $p), [$auth]);

    // Admin Telemetry, RBAC & API Key Management
    $router->get('/admin', static fn (Request $r) => (new AdminController())->index($r), [$auth, $adminOnly]);
    $router->post('/admin/api-keys', static fn (Request $r) => (new AdminController())->createApiKey($r), [$auth, $adminOnly, $csrf]);
    $router->post('/admin/api-keys/revoke', static fn (Request $r) => (new AdminController())->revokeApiKey($r), [$auth, $adminOnly, $csrf]);
    $router->post('/admin/users/update', static fn (Request $r) => (new AdminController())->updateUser($r), [$auth, $adminOnly, $csrf]);
};
