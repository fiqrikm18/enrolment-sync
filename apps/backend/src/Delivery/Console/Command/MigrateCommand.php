<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Infrastructure\Database\Migration\PhinxRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:migrate',
    description: 'Run pending database migrations',
)]
final class MigrateCommand extends Command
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
        $output->writeln('<info>Running database migrations...</info>');

        return $this->runner->run(
            ['migrate', '-e', 'development'],
            static fn(string $type, string $buffer) => $output->write($buffer),
        );
    }
}
