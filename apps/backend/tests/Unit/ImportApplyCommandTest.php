<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportStatus;
use App\Delivery\Console\Command\ImportApplyCommand;
use App\Tests\Support\FakeEnrolmentImportService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportApplyCommandTest extends TestCase
{
    private FakeEnrolmentImportService $service;
    private ImportApplyCommand $command;

    protected function setUp(): void
    {
        $this->service = new FakeEnrolmentImportService();
        $this->command = new ImportApplyCommand($this->service);
    }

    public function testPrintsApplySummary(): void
    {
        $this->service->result = new ImportResult(
            batchId: 7,
            status: ImportStatus::Applied,
            created: 2,
            updated: 1,
            deleted: 3,
            appliedAt: new DateTimeImmutable('2026-12-14 09:05:00', new DateTimeZone('UTC')),
        );

        $tester = new CommandTester($this->command);
        $status = $tester->execute(['id' => '7']);

        self::assertSame(Command::SUCCESS, $status);

        $display = $tester->getDisplay();

        self::assertStringContainsString('Import batch 7 applied.', $display);
        self::assertStringContainsString('created=2 updated=1 deleted=3', $display);
    }

    public function testFailsWhenBatchDoesNotExist(): void
    {
        $this->service->applyFailure = ImportNotFoundException::withId(99);

        $tester = new CommandTester($this->command);
        $status = $tester->execute(['id' => '99']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(
            'Import batch 99 was not found.',
            $tester->getDisplay(),
        );
    }

    public function testFailsWhenBatchWasAlreadyApplied(): void
    {
        $this->service->applyFailure = ImportConflictException::alreadyApplied(7);

        $tester = new CommandTester($this->command);
        $status = $tester->execute(['id' => '7']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(
            'Import batch 7 has already been applied.',
            $tester->getDisplay(),
        );
    }
}
