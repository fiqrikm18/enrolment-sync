<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Application\Import\EnrolmentImportServiceInterface;
use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\ImportNotFoundException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'import:apply',
    description: 'Apply a staged import preview',
)]
final class ImportApplyCommand extends Command
{
    public function __construct(
        private readonly EnrolmentImportServiceInterface $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Import batch id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $batchId = (int) $input->getArgument('id');

        try {
            $result = $this->service->apply($batchId);
        } catch (ImportNotFoundException|ImportConflictException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            '<info>Import batch %d %s.</info>',
            $result->batchId,
            $result->status->value,
        ));
        $output->writeln(sprintf(
            'created=%d updated=%d deleted=%d',
            $result->created,
            $result->updated,
            $result->deleted,
        ));

        return Command::SUCCESS;
    }
}
