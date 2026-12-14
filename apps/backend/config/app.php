<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'Enrolment Sync',
    'version' => $_ENV['APP_VERSION'] ?? '1.0.0',
    'environment' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var(
        $_ENV['APP_DEBUG'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    ),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Pacific/Auckland',
];
