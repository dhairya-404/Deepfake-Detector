<?php

declare(strict_types=1);

use App\Controllers\ApiV1Controller;
use App\Core\Request;
use App\Core\Router;
use App\Middleware\ApiAuthMiddleware;

return static function (Router $router): void {
    $apiAuth = static fn (Request $req) => ApiAuthMiddleware::handle($req);

    $router->get('/api/v1/health', static fn (Request $r) => (new ApiV1Controller())->health($r), [$apiAuth]);
    $router->get('/api/v1/scans', static fn (Request $r) => (new ApiV1Controller())->listScans($r), [$apiAuth]);
    $router->post('/api/v1/scans', static fn (Request $r) => (new ApiV1Controller())->submitScan($r), [$apiAuth]);
    $router->get('/api/v1/scans/{jobUuid}', static fn (Request $r, array $p) => (new ApiV1Controller())->getScan($r, $p), [$apiAuth]);
};
