<?php

declare(strict_types=1);

use App\Services\EnvLoader;

$rootDir = dirname(__DIR__);

// PSR-4 style autoloader for App\* classes
spl_autoload_register(static function (string $className) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($className, $prefix)) {
        return;
    }

    $relative = substr($className, strlen($prefix));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// Load .env configuration
EnvLoader::load($rootDir . DIRECTORY_SEPARATOR . '.env');

date_default_timezone_set((string) EnvLoader::get('APP_TIMEZONE', 'UTC'));
