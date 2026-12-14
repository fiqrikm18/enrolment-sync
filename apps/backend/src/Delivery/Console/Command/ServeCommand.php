<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'serve',
    description: 'Start the local development server',
)]
final class ServeCommand extends Command
{
    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $projectRoot = dirname(__DIR__, 4);
        $config = require $projectRoot . '/config/bootstrap.php';

        $host = $config['app']['host'] ?? null;
        $port = $config['app']['port'] ?? null;

        if (
            !is_string($host)
            || $host === ''
            || !is_int($port)
            || $port < 1
            || $port > 65535
        ) {
            throw new RuntimeException('Invalid development server configuration.');
        }

        $output->writeln(sprintf(
            '<info>Starting server at http://%s:%d</info>',
            $host,
            $port,
        ));

        $process = new Process([
            PHP_BINARY,
            '-S',
            sprintf('%s:%d', $host, $port),
            '-t',
            $projectRoot . '/public',
            $projectRoot . '/public/index.php',
        ]);

        $process->setTimeout(null);

        $process->run(
            static function (string $type, string $buffer) use ($output): void {
                $output->write($buffer);
            }
        );

        return $process->getExitCode() ?? Command::FAILURE;
    }
}
