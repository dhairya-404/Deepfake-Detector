<?php

declare(strict_types=1);

use App\Services\EnvLoader;

return [
    'host' => EnvLoader::get('DB_HOST', '127.0.0.1'),
    'port' => EnvLoader::getInt('DB_PORT', 3306),
    'database' => EnvLoader::get('DB_NAME', 'deepfake_shield'),
    'username' => EnvLoader::get('DB_USER', 'deepfake_app'),
    'password' => EnvLoader::get('DB_PASS', ''),
    'charset' => EnvLoader::get('DB_CHARSET', 'utf8mb4'),
];
