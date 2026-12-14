<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Application\Import\EnrolmentImportServiceInterface;
use App\Application\Import\Exception\ImportFileTooLargeException;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportSource;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'import:preview',
    description: 'Parse a CSV and stage a paginated import preview',
)]
final class ImportPreviewCommand extends Command
{
    public function __construct(
        private readonly EnrolmentImportServiceInterface $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::REQUIRED, 'Path to the CSV file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = (string) $input->getArgument('path');

        if (!is_file($path) || !is_readable($path)) {
            $output->writeln(sprintf('<error>Import file is not readable: %s</error>', $path));

            return Command::FAILURE;
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            $output->writeln(sprintf('<error>Could not open import file: %s</error>', $path));

            return Command::FAILURE;
        }

        try {
            $batch = $this->service->preview(new ImportSource(basename($path), $stream));
        } catch (InvalidImportException|ImportFileTooLargeException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return Command::FAILURE;
        } finally {
            fclose($stream);
        }

        $output->writeln(sprintf(
            '<info>Import batch %d %s.</info>',
            $batch->id,
            $batch->status->value,
        ));
        $output->writeln(sprintf(
            'create=%d update=%d unchanged=%d',
            $batch->createCount,
            $batch->updateCount,
            $batch->unchangedCount,
        ));
        $output->writeln(sprintf(
            'skip=%d conflict=%d delete=%d',
            $batch->skipCount,
            $batch->conflictCount,
            $batch->deleteCount,
        ));

        if ($batch->deletionsSkipped) {
            $output->writeln('<comment>Deletions skipped: no valid rows in file.</comment>');
        }

        return Command::SUCCESS;
    }
}
