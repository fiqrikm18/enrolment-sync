<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Exception\InvalidImportException;
use PHPUnit\Framework\TestCase;

final class EnrolmentCsvReaderTest extends TestCase
{
    private EnrolmentCsvReader $reader;

    protected function setUp(): void
    {
        $this->reader = new EnrolmentCsvReader();
    }

    public function testReadsHeaderWithBomAndTrimsNames(): void
    {
        $stream = $this->stream(
            "\xEF\xBB\xBF email , first_name ,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n",
        );

        $header = $this->reader->readHeader($stream);

        self::assertSame('email', array_key_first($header->columns));
        self::assertSame(10, $header->expectedColumnCount);
        self::assertSame(1, $header->columns['first_name']);
    }

    public function testAcceptsReorderedAndExtraColumns(): void
    {
        $stream = $this->stream(
            "notes,email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,ignored\n",
        );

        $header = $this->reader->readHeader($stream);

        self::assertSame(0, $header->columns['notes']);
        self::assertSame(11, $header->expectedColumnCount);
        self::assertArrayNotHasKey('email_address', $header->columns);
    }

    public function testRejectsMissingRequiredColumns(): void
    {
        $stream = $this->stream("email,first_name\n");

        $this->expectException(InvalidImportException::class);
        $this->expectExceptionMessage('missing required columns: last_name');

        $this->reader->readHeader($stream);
    }

    public function testRejectsDuplicateRequiredColumns(): void
    {
        $stream = $this->stream(
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes,email\n",
        );

        $this->expectException(InvalidImportException::class);
        $this->expectExceptionMessage('duplicate header: email');

        $this->reader->readHeader($stream);
    }

    public function testRejectsEmptyFile(): void
    {
        $stream = $this->stream('');

        $this->expectException(InvalidImportException::class);
        $this->expectExceptionMessage('empty');

        $this->reader->readHeader($stream);
    }

    public function testReadsQuotedValuesAndSkipsBlankLines(): void
    {
        $stream = $this->stream(
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . "\n"
            . "user1@example.com,Linh,\"Doe, Jr.\",PHY210,student,2026-03-11T09:00:00,2026-11-11T17:00:00,active,2026-02-11T08:00:00,\"line one\nline two\"\n",
        );
        $header = $this->reader->readHeader($stream);

        $records = iterator_to_array($this->reader->records($stream, $header));

        self::assertCount(1, $records);
        self::assertSame(3, $records[0]->rowNumber);
        self::assertSame('Doe, Jr.', $records[0]->values['last_name']);
        self::assertSame("line one\nline two", $records[0]->values['notes']);
    }

    public function testReportsWrongColumnCount(): void
    {
        $stream = $this->stream(
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . "user1@example.com,Linh\n",
        );
        $header = $this->reader->readHeader($stream);

        $records = iterator_to_array($this->reader->records($stream, $header));

        self::assertNull($records[0]->values);
        self::assertSame(2, $records[0]->actualColumns);
        self::assertSame(10, $records[0]->expectedColumns);
    }

    /**
     * @return resource
     */
    private function stream(string $csv): mixed
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $csv);
        rewind($stream);

        return $stream;
    }
}
