<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\SecurityHeaders;
use App\Services\JsonLogger;
use App\Services\SessionManager;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$request = Request::capture();
SecurityHeaders::apply($request);

try {
    if (!$request->isApiRequest()) {
        (new SessionManager())->start($request);
    }

    $router = new Router();
    $registerWeb = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'web.php';
    $registerApi = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'api.php';

    $registerWeb($router);
    $registerApi($router);

    $router->dispatch($request);
} catch (Throwable $e) {
    (new JsonLogger())->error('Unhandled application exception', [
        'exception' => $e::class,
        'message' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine(),
    ]);

    if ($request->expectsJson()) {
        Response::json(['error' => 'An unexpected internal error occurred.'], 500);
    }

    Response::html('<h1>500 - Internal Server Error</h1>', 500);
}
