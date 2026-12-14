<?php

declare(strict_types=1);

namespace App\Delivery\Console\Command;

use App\Application\Import\Cli\CliImportServiceInterface;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportSource;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(
    name: 'import',
    description: 'Import enrolments from a CSV file',
)]
final class ImportCommand extends Command
{
    private const FORMATS = ['text', 'json'];

    public function __construct(
        private readonly CliImportServiceInterface $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'file',
                null,
                InputOption::VALUE_REQUIRED,
                'Path to the CSV file',
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Report what the file would change without writing anything',
            )
            ->addOption(
                'format',
                null,
                InputOption::VALUE_REQUIRED,
                'Output format: text or json',
                'text',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $input->getOption('file');

        if (!is_string($path) || $path === '') {
            $output->writeln('<error>The --file option is required.</error>');

            return Command::FAILURE;
        }

        $format = $input->getOption('format');

        if (!is_string($format) || !in_array($format, self::FORMATS, true)) {
            $output->writeln(sprintf(
                '<error>Unsupported format "%s". Use text or json.</error>',
                is_string($format) ? $format : '',
            ));

            return Command::FAILURE;
        }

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
            $source = new ImportSource(basename($path), $stream);
            $rows = $input->getOption('dry-run')
                ? $this->service->dryRun($source)
                : $this->service->import($source);

            if ($format === 'json') {
                return $this->writeJson($rows, $output);
            }

            return $this->writeText($rows, $output);
        } catch (InvalidImportException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return Command::FAILURE;
        } catch (Throwable $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return Command::FAILURE;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param iterable<\App\Application\Import\Cli\CliImportRow> $rows
     */
    private function writeJson(iterable $rows, OutputInterface $output): int
    {
        $output->write('{"rows":[', false, OutputInterface::OUTPUT_RAW);
        $first = true;

        foreach ($rows as $row) {
            if (!$first) {
                $output->write(',', false, OutputInterface::OUTPUT_RAW);
            }

            $output->write(
                json_encode([
                    'line' => $row->line,
                    'action' => $row->action->value,
                    'reason' => $row->reason->value,
                ], JSON_THROW_ON_ERROR),
                false,
                OutputInterface::OUTPUT_RAW,
            );

            $first = false;
        }

        $output->writeln(']}', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /**
     * @param iterable<\App\Application\Import\Cli\CliImportRow> $rows
     */
    private function writeText(iterable $rows, OutputInterface $output): int
    {
        $counts = [
            'create' => 0,
            'update' => 0,
            'unchanged' => 0,
            'skip' => 0,
            'conflict' => 0,
        ];
        $total = 0;

        foreach ($rows as $row) {
            $output->writeln(sprintf(
                '%-6d %-10s %s',
                $row->line,
                $row->action->value,
                $row->reason->value,
            ));

            $counts[$row->action->value]++;
            $total++;
        }

        $output->writeln(sprintf(
            '%d rows: %d create, %d update, %d unchanged, %d skip, %d conflict',
            $total,
            $counts['create'],
            $counts['update'],
            $counts['unchanged'],
            $counts['skip'],
            $counts['conflict'],
        ));

        return Command::SUCCESS;
    }
}
