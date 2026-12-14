<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'Enrolment Sync',
    'environment' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var(
        $_ENV['APP_DEBUG'] ?? false,
        FILTER_VALIDATE_BOOLEAN,
    ),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Jakarta',
    'version' => $_ENV['APP_VVERSION'] ?? '1.0.0',
    'host' => $_ENV['APP_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['APP_PORT'] ?? 8080),
];
