<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Infrastructure\Database\Migration\PhinxRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:create',
    description: 'Create a new database migration',
)]
final class CreateMigrationCommand extends Command
{
    public function __construct(
        private readonly PhinxRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'name',
            InputArgument::REQUIRED,
            'Migration class name',
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $name = (string) $input->getArgument('name');

        if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $output->writeln(
                '<error>Migration name must be PascalCase alphanumeric.</error>',
            );

            return Command::INVALID;
        }

        return $this->runner->run(
            ['create', $name],
            static fn(string $type, string $buffer) => $output->write($buffer),
        );
    }
}
