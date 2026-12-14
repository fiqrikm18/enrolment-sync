<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Cli\CliImportReason;
use App\Application\Import\Cli\CliImportRow;
use App\Application\Import\Cli\CliImportServiceInterface;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportSource;
use App\Delivery\Console\Command\ImportCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportCommandTest extends TestCase
{
    public function testJsonOutputHasTheDocumentedShape(): void
    {
        $service = new FakeCliImportService();
        $service->rows = [
            new CliImportRow(1, ImportAction::Create, CliImportReason::Ok),
        ];

        $tester = new CommandTester(new ImportCommand($service));
        $status = $tester->execute([
            '--file' => $this->temporaryFile('email'),
            '--dry-run' => true,
            '--format' => 'json',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(
            '{"rows":[{"line":1,"action":"create","reason":"ok"}]}',
            trim($tester->getDisplay()),
        );
        self::assertTrue($service->dryRunCalled);
        self::assertFalse($service->importCalled);
    }

    public function testJsonOutputListsEveryRow(): void
    {
        $service = new FakeCliImportService();
        $service->rows = [
            new CliImportRow(1, ImportAction::Create, CliImportReason::Ok),
            new CliImportRow(2, ImportAction::Skip, CliImportReason::InvalidEmail),
            new CliImportRow(3, ImportAction::Conflict, CliImportReason::RoleConflictInFile),
        ];

        $tester = new CommandTester(new ImportCommand($service));
        $status = $tester->execute([
            '--file' => $this->temporaryFile('email'),
            '--dry-run' => true,
            '--format' => 'json',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(
            '{"rows":['
            . '{"line":1,"action":"create","reason":"ok"},'
            . '{"line":2,"action":"skip","reason":"invalid_email"},'
            . '{"line":3,"action":"conflict","reason":"role_conflict_in_file"}'
            . ']}',
            trim($tester->getDisplay()),
        );
    }

    public function testTextOutputShowsRowsAndSummary(): void
    {
        $service = new FakeCliImportService();
        $service->rows = [
            new CliImportRow(1, ImportAction::Create, CliImportReason::Ok),
            new CliImportRow(2, ImportAction::Skip, CliImportReason::InvalidEmail),
        ];

        $tester = new CommandTester(new ImportCommand($service));
        $status = $tester->execute(['--file' => $this->temporaryFile('email')]);

        self::assertSame(Command::SUCCESS, $status);

        $display = $tester->getDisplay();

        self::assertStringContainsString('1', $display);
        self::assertStringContainsString('create', $display);
        self::assertStringContainsString('ok', $display);
        self::assertStringContainsString('invalid_email', $display);
        self::assertStringContainsString(
            '2 rows: 1 create, 0 update, 0 unchanged, 1 skip, 0 conflict',
            $display,
        );
        self::assertFalse($service->dryRunCalled);
        self::assertTrue($service->importCalled);
    }

    public function testFailsWhenTheFileOptionIsMissing(): void
    {
        $tester = new CommandTester(new ImportCommand(new FakeCliImportService()));
        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(
            'The --file option is required.',
            $tester->getDisplay(),
        );
    }

    public function testFailsWhenTheFileIsNotReadable(): void
    {
        $tester = new CommandTester(new ImportCommand(new FakeCliImportService()));
        $status = $tester->execute(['--file' => '/missing/enrolments.csv']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(
            'Import file is not readable: /missing/enrolments.csv',
            $tester->getDisplay(),
        );
    }

    public function testFailsWhenTheFormatIsUnknown(): void
    {
        $tester = new CommandTester(new ImportCommand(new FakeCliImportService()));
        $status = $tester->execute([
            '--file' => $this->temporaryFile('email'),
            '--format' => 'xml',
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Unsupported format "xml".', $tester->getDisplay());
    }

    public function testFailsWhenTheFileCannotBeImported(): void
    {
        $service = new FakeCliImportService();
        $service->failure = new InvalidImportException('The import file is empty.');

        $tester = new CommandTester(new ImportCommand($service));
        $status = $tester->execute([
            '--file' => $this->temporaryFile('email'),
            '--dry-run' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('The import file is empty.', $tester->getDisplay());
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import-command-');

        self::assertIsString($path);
        file_put_contents($path, $contents);

        return $path;
    }
}

final class FakeCliImportService implements CliImportServiceInterface
{
    /**
     * @var list<CliImportRow>
     */
    public array $rows = [];

    public ?\Throwable $failure = null;

    public bool $dryRunCalled = false;

    public bool $importCalled = false;

    public function dryRun(ImportSource $source): iterable
    {
        $this->dryRunCalled = true;

        return $this->respond();
    }

    public function import(ImportSource $source): iterable
    {
        $this->importCalled = true;

        return $this->respond();
    }

    /**
     * @return list<CliImportRow>
     */
    private function respond(): array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->rows;
    }
}
