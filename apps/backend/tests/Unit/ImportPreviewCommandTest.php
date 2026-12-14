<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportStatus;
use App\Delivery\Console\Command\ImportPreviewCommand;
use App\Tests\Support\FakeEnrolmentImportService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportPreviewCommandTest extends TestCase
{
    private FakeEnrolmentImportService $service;
    private ImportPreviewCommand $command;

    protected function setUp(): void
    {
        $this->service = new FakeEnrolmentImportService();
        $this->command = new ImportPreviewCommand($this->service);
    }

    public function testFailsWhenFileIsNotReadable(): void
    {
        $tester = new CommandTester($this->command);

        $status = $tester->execute(['path' => '/missing/enrolments.csv']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(
            'Import file is not readable: /missing/enrolments.csv',
            $tester->getDisplay(),
        );
    }

    public function testPrintsPreviewSummary(): void
    {
        $this->service->batch = $this->batch();
        $path = $this->temporaryFile('csv');

        try {
            $tester = new CommandTester($this->command);

            $status = $tester->execute(['path' => $path]);
        } finally {
            unlink($path);
        }

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(basename($path), $this->service->previewedFilename);

        $display = $tester->getDisplay();

        self::assertStringContainsString('Import batch 7 previewed.', $display);
        self::assertStringContainsString('create=2 update=1 unchanged=30', $display);
        self::assertStringContainsString('skip=2 conflict=1 delete=3', $display);
        self::assertStringNotContainsString('Deletions skipped', $display);
    }

    public function testWarnsWhenDeletionsAreSkipped(): void
    {
        $this->service->batch = $this->batch(deletionsSkipped: true);
        $path = $this->temporaryFile('csv');

        try {
            $tester = new CommandTester($this->command);
            $status = $tester->execute(['path' => $path]);
        } finally {
            unlink($path);
        }

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString(
            'Deletions skipped: no valid rows in file.',
            $tester->getDisplay(),
        );
    }

    public function testFailsWhenTheFileIsInvalid(): void
    {
        $this->service->previewFailure = new InvalidImportException('The import file is empty.');
        $path = $this->temporaryFile('not a csv');

        try {
            $tester = new CommandTester($this->command);
            $status = $tester->execute(['path' => $path]);
        } finally {
            unlink($path);
        }

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('The import file is empty.', $tester->getDisplay());
    }

    private function batch(bool $deletionsSkipped = false): ImportBatch
    {
        return new ImportBatch(
            id: 7,
            filename: 'enrolments.csv',
            checksum: str_repeat('a', 64),
            status: ImportStatus::Previewed,
            createCount: 2,
            updateCount: 1,
            unchangedCount: 30,
            skipCount: 2,
            conflictCount: 1,
            deleteCount: 3,
            appliedCreated: 0,
            appliedUpdated: 0,
            appliedDeleted: 0,
            deletionsSkipped: $deletionsSkipped,
            errorMessage: null,
            createdAt: new DateTimeImmutable('2026-12-14 09:00:00', new DateTimeZone('UTC')),
            appliedAt: null,
        );
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import-preview-');

        self::assertIsString($path);
        file_put_contents($path, $contents);

        return $path;
    }
}
