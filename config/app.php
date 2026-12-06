<?php

declare(strict_types=1);

use App\Services\EnvLoader;

return [
    'name' => EnvLoader::get('APP_NAME', 'Deepfake Shield'),
    'env' => EnvLoader::get('APP_ENV', 'production'),
    'debug' => EnvLoader::getBool('APP_DEBUG', false),
    'url' => rtrim((string) EnvLoader::get('APP_URL', 'http://localhost'), '/'),
    'timezone' => EnvLoader::get('APP_TIMEZONE', 'UTC'),
    'root_path' => dirname(__DIR__),
    'storage_root' => EnvLoader::get('STORAGE_ROOT', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage'),
    'ffprobe_path' => EnvLoader::get('FFPROBE_PATH', 'C:\\ffmpeg\\bin\\ffprobe.exe'),
    'ffmpeg_path' => EnvLoader::get('FFMPEG_PATH', 'C:\\ffmpeg\\bin\\ffmpeg.exe'),
    'limits' => [
        'image' => EnvLoader::getInt('MAX_IMAGE_BYTES', 15 * 1024 * 1024),
        'video' => EnvLoader::getInt('MAX_VIDEO_BYTES', 150 * 1024 * 1024),
        'audio' => EnvLoader::getInt('MAX_AUDIO_BYTES', 25 * 1024 * 1024),
    ],
    'ai_bridge' => [
        'host' => EnvLoader::get('FASTAPI_HOST', '127.0.0.1'),
        'port' => EnvLoader::getInt('FASTAPI_PORT', 8000),
        'timeout' => EnvLoader::getInt('FASTAPI_TIMEOUT_SECONDS', 120),
        'hmac_secret' => EnvLoader::get('INTERNAL_HMAC_SECRET', ''),
        'max_skew_seconds' => EnvLoader::getInt('HMAC_MAX_CLOCK_SKEW_SECONDS', 30),
    ],
];
