<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use Psr\Log\LoggerInterface;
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
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $projectRoot = dirname(__DIR__, 4);
        $config = require $projectRoot . '/config/bootstrap.php';

        $host = $config['app']['host'];
        $port = $config['app']['port'];

        $address = sprintf('%s:%d', $host, $port);

        $this->logger->info('Development server starting', [
            'host' => $host,
            'port' => $port,
        ]);

        $output->writeln(sprintf(
            '<info>Starting server at http://%s</info>',
            $address,
        ));

        $process = new Process([
            PHP_BINARY,
            '-S',
            $address,
            '-t',
            $projectRoot . '/public',
            $projectRoot . '/public/index.php',
        ]);

        $process->setTimeout(null);

        $process->run(
            function (string $type, string $buffer) use ($output): void {
                $output->write($buffer);

                $message = trim($buffer);

                if ($message === '') {
                    return;
                }

                if ($type === Process::ERR) {
                    $this->logger->error('PHP development server', [
                        'output' => $message,
                    ]);

                    return;
                }

                $this->logger->info('PHP development server', [
                    'output' => $message,
                ]);
            }
        );

        $exitCode = $process->getExitCode() ?? Command::FAILURE;

        $this->logger->info('Development server stopped', [
            'exit_code' => $exitCode,
        ]);

        return $exitCode;
    }
}
