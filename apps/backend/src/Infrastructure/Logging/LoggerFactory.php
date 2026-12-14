<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use InvalidArgumentException;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;

final class LoggerFactory
{
    public static function create(array $config): LoggerInterface
    {
        $logging = $config['logging'];

        $level = Logger::toMonologLevel($logging['level']);

        $logDirectory = dirname(__DIR__, 3) . '/' . $logging['path'];

        if (!is_dir($logDirectory) && !mkdir($logDirectory, 0o775, true) && !is_dir($logDirectory)) {
            throw new InvalidArgumentException(
                sprintf('Unable to create log directory: %s', $logDirectory),
            );
        }

        $handler = new RotatingFileHandler(
            filename: $logDirectory . '/app.log',
            maxFiles: $logging['max_files'],
            level: $level,
        );

        $handler->setFormatter(new LineFormatter(
            format: "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
            dateFormat: 'Y-m-d H:i:s',
            allowInlineLineBreaks: true,
            ignoreEmptyContextAndExtra: true,
        ));

        $logger = new Logger('enrolment-sync');
        $logger->pushHandler($handler);

        return $logger;
    }
}
