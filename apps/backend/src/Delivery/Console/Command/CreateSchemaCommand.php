<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Application\Schema\SchemaCreatorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(
    name: 'create-schema',
    description: 'Create the database and apply all migrations',
)]
final class CreateSchemaCommand extends Command
{
    public function __construct(
        private readonly SchemaCreatorInterface $creator,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        try {
            $result = $this->creator->create();
        } catch (Throwable $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return Command::FAILURE;
        }

        if ($result->databaseCreated) {
            $output->writeln(sprintf(
                '<info>Database "%s" created.</info>',
                $result->database,
            ));
        }

        foreach ($result->output as $buffer) {
            $output->write($buffer);
        }

        $output->writeln(sprintf(
            '<info>Schema for "%s" is ready.</info>',
            $result->database,
        ));

        return Command::SUCCESS;
    }
}
