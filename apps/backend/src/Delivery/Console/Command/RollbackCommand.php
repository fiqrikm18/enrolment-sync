<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Infrastructure\Database\Migration\PhinxRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:rollback',
    description: 'Roll back the latest migration batch',
)]
final class RollbackCommand extends Command
{
    public function __construct(
        private readonly PhinxRunner $runner,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $output->writeln('<comment>Rolling back latest migration batch...</comment>');

        return $this->runner->run(
            ['rollback', '-e', 'development'],
            static fn(string $type, string $buffer) => $output->write($buffer),
        );
    }
}
