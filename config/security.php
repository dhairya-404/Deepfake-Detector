<?php

declare(strict_types=1);

use App\Services\EnvLoader;

return [
    'app_key' => EnvLoader::get('APP_KEY', ''),
    'totp_enc_key' => EnvLoader::get('TOTP_ENC_KEY', ''),
    'session' => [
        'name' => EnvLoader::get('SESSION_NAME', 'DFS_SID'),
        'idle_timeout' => EnvLoader::getInt('SESSION_IDLE_TIMEOUT', 1800),
        'abs_timeout' => EnvLoader::getInt('SESSION_ABS_TIMEOUT', 43200),
        'cookie_secure' => EnvLoader::get('SESSION_COOKIE_SECURE', 'auto'),
    ],
    'auth' => [
        'min_password_length' => 12,
        'max_password_length' => 128,
        'argon2_memory_cost' => 65536,
        'argon2_time_cost' => 4,
        'argon2_threads' => 2,
        'max_login_attempts' => EnvLoader::getInt('LOGIN_MAX_ATTEMPTS', 5),
        'lockout_seconds' => EnvLoader::getInt('LOGIN_LOCKOUT_SECONDS', 900),
    ],
    'api' => [
        'default_rate_limit_per_min' => EnvLoader::getInt('API_DEFAULT_RATE_LIMIT_PER_MIN', 60),
    ],
];
