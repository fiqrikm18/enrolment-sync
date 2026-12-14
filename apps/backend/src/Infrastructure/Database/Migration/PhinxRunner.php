<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Migration;

use RuntimeException;
use Symfony\Component\Process\Process;

final readonly class PhinxRunner
{
    public function __construct(private string $projectRoot) {}

    /**
     * @param list<string> $arguments
     */
    public function run(
        array $arguments,
        callable $onOutput,
    ): int {
        $phinxBinary = $this->projectRoot . '/vendor/bin/phinx';
        $configFile = $this->projectRoot . '/config/phinx.php';

        if (!is_file($phinxBinary)) {
            throw new RuntimeException('Phinx executable was not found.');
        }

        $process = new Process([
            PHP_BINARY,
            $phinxBinary,
            ...$arguments,
            '-c',
            $configFile,
        ], $this->projectRoot);

        $process->setTimeout(null);

        $process->run(
            static function (string $type, string $buffer) use ($onOutput): void {
                $onOutput($type, $buffer);
            },
        );

        return $process->getExitCode() ?? 1;
    }
}
