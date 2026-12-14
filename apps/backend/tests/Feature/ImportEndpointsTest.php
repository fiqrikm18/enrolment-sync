<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Infrastructure\Http\ApplicationFactory;
use App\Tests\Support\PostgresTestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

final class ImportEndpointsTest extends PostgresTestCase
{
    private App $app;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app = ApplicationFactory::create(
            [
                'app' => ['debug' => false],
                'import' => ['max_file_size' => 1_048_576, 'batch_size' => 500],
            ],
            $this->pdo,
            new NullLogger(),
        );
    }

    public function testUploadReturnsPreviewWithoutChangingEnrolments(): void
    {
        $response = $this->app->handle($this->uploadRequest($this->csv([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
            $this->row(['email' => 'bad@@example.com']),
        ])));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));

        $body = $this->json($response);

        self::assertSame('enrolments.csv', $body['filename']);
        self::assertSame('previewed', $body['status']);
        self::assertSame(2, $body['counts']['create']);
        self::assertSame(1, $body['counts']['skip']);
        self::assertSame(0, $body['counts']['update']);
        self::assertSame(0, $body['counts']['unchanged']);
        self::assertSame(0, $body['counts']['delete']);
        self::assertFalse($body['deletions_skipped']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['checksum']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $body['created_at']);
        self::assertNull($body['applied_at']);
        self::assertSame(0, $this->enrolmentCount());
    }

    public function testShowReturnsBatchAndMissingIdIsNotFound(): void
    {
        $created = $this->json($this->app->handle($this->uploadRequest($this->csv([
            $this->row(),
        ]))));

        $response = $this->app->handle($this->request('GET', '/api/v1/imports/' . $created['id']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($created, $this->json($response));

        $missing = $this->app->handle($this->request('GET', '/api/v1/imports/9999'));

        self::assertSame(404, $missing->getStatusCode());
        self::assertSame(
            [
                'error' => '404 Not Found',
                'message' => 'Import batch 9999 was not found.',
            ],
            $this->json($missing),
        );
    }

    public function testRowsPaginateFilterAndCarryRowDetails(): void
    {
        $created = $this->json($this->app->handle($this->uploadRequest($this->csv([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
            $this->row(['email' => 'three@example.com', 'course_code' => 'CS103']),
            $this->row(['email' => 'bad@@example.com']),
        ]))));
        $base = '/api/v1/imports/' . $created['id'] . '/rows';

        $page = $this->json($this->app->handle($this->request('GET', $base)));

        self::assertSame($created['id'], $page['batch_id']);
        self::assertSame(4, $page['total']);
        self::assertSame(50, $page['limit']);
        self::assertSame(0, $page['offset']);
        self::assertCount(4, $page['rows']);
        self::assertSame(2, $page['rows'][0]['row']);
        self::assertSame('create', $page['rows'][0]['action']);
        self::assertSame('new', $page['rows'][0]['reason']);
        self::assertSame(
            [
                'email' => 'one@example.com',
                'course_code' => 'CS101',
                'starts_at' => '2026-03-01T09:00:00Z',
            ],
            $page['rows'][0]['key'],
        );
        self::assertNull($page['rows'][0]['before']);
        self::assertSame('one@example.com', $page['rows'][0]['after']['email']);
        self::assertSame([], $page['rows'][0]['changed_fields']);
        self::assertSame([], $page['rows'][0]['errors']);

        $invalid = $page['rows'][3];
        self::assertSame(5, $invalid['row']);
        self::assertSame('skip', $invalid['action']);
        self::assertSame('invalid_row', $invalid['reason']);
        self::assertNull($invalid['after']);
        self::assertSame([[
            'field' => 'email',
            'message' => 'email must be a valid email address.',
        ]], $invalid['errors']);

        $paged = $this->json($this->app->handle(
            $this->request('GET', $base . '?limit=2&offset=1'),
        ));

        self::assertSame(4, $paged['total']);
        self::assertSame(2, $paged['limit']);
        self::assertSame(1, $paged['offset']);
        self::assertCount(2, $paged['rows']);
        self::assertSame(3, $paged['rows'][0]['row']);

        $filtered = $this->json($this->app->handle(
            $this->request('GET', $base . '?action=create'),
        ));

        self::assertSame(3, $filtered['total']);

        $unknown = $this->json($this->app->handle(
            $this->request('GET', $base . '?reason=not_a_reason'),
        ));

        self::assertSame(0, $unknown['total']);
        self::assertSame([], $unknown['rows']);
    }

    public function testRowsRejectInvalidPaginationAndAction(): void
    {
        $created = $this->json($this->app->handle($this->uploadRequest($this->csv([
            $this->row(),
        ]))));
        $base = '/api/v1/imports/' . $created['id'] . '/rows';

        foreach ([
            '?limit=201' => 'limit must be between 1 and 200.',
            '?limit=0' => 'limit must be between 1 and 200.',
            '?limit=abc' => 'limit must be a positive integer.',
            '?offset=-1' => 'offset must be a positive integer.',
            '?action=bogus' => 'The action filter is not recognised.',
        ] as $query => $message) {
            $response = $this->app->handle($this->request('GET', $base . $query));

            self::assertSame(422, $response->getStatusCode(), $query);
            self::assertSame(
                ['error' => '422 Unprocessable Entity', 'message' => $message],
                $this->json($response),
                $query,
            );
        }
    }

    public function testApplyWritesRowsAndSecondApplyConflicts(): void
    {
        $created = $this->json($this->app->handle($this->uploadRequest($this->csv([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
        ]))));

        $response = $this->app->handle(
            $this->request('POST', '/api/v1/imports/' . $created['id'] . '/apply'),
        );

        self::assertSame(200, $response->getStatusCode());

        $result = $this->json($response);

        self::assertSame($created['id'], $result['batch_id']);
        self::assertSame('applied', $result['status']);
        self::assertSame(['created' => 2, 'updated' => 0, 'deleted' => 0], $result['applied']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $result['applied_at']);
        self::assertSame(2, $this->enrolmentCount());

        $batch = $this->json($this->app->handle(
            $this->request('GET', '/api/v1/imports/' . $created['id']),
        ));

        self::assertSame('applied', $batch['status']);
        self::assertSame(['created' => 2, 'updated' => 0, 'deleted' => 0], $batch['applied']);

        $second = $this->app->handle(
            $this->request('POST', '/api/v1/imports/' . $created['id'] . '/apply'),
        );

        self::assertSame(409, $second->getStatusCode());
        self::assertSame(
            [
                'error' => '409 Conflict',
                'message' => sprintf('Import batch %d has already been applied.', $created['id']),
            ],
            $this->json($second),
        );
    }

    public function testApplyOnStagedBatchConflicts(): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO import_batches (filename, checksum) VALUES ('manual.csv', repeat('a', 64))
             RETURNING id",
        );
        $statement->execute();
        $id = (int) $statement->fetchColumn();

        $response = $this->app->handle(
            $this->request('POST', '/api/v1/imports/' . $id . '/apply'),
        );

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(
            [
                'error' => '409 Conflict',
                'message' => sprintf('Import batch %d is not ready to apply.', $id),
            ],
            $this->json($response),
        );
    }

    public function testApplyIsIdempotentForUnchangedRows(): void
    {
        $csv = $this->csv([$this->row(['email' => 'repeat@example.com'])]);

        $first = $this->json($this->app->handle($this->uploadRequest($csv)));
        $this->app->handle($this->request('POST', '/api/v1/imports/' . $first['id'] . '/apply'));

        $second = $this->json($this->app->handle($this->uploadRequest($csv)));

        self::assertSame(0, $second['counts']['create']);
        self::assertSame(0, $second['counts']['update']);
        self::assertSame(0, $second['counts']['delete']);
        self::assertSame(1, $second['counts']['unchanged']);

        $result = $this->json($this->app->handle(
            $this->request('POST', '/api/v1/imports/' . $second['id'] . '/apply'),
        ));

        self::assertSame(['created' => 0, 'updated' => 0, 'deleted' => 0], $result['applied']);
        self::assertSame(1, $this->enrolmentCount());
    }

    public function testHeaderOnlyUploadIsRejected(): void
    {
        $response = $this->app->handle($this->uploadRequest($this->csv([])));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The import file contains no data rows.', $this->json($response)['message']);
        self::assertSame(0, $this->countImportBatches());
    }

    public function testMissingFilePartIsRejected(): void
    {
        $response = $this->app->handle($this->request('POST', '/api/v1/imports'));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            'The request must include a file upload named "file".',
            $this->json($response)['message'],
        );
    }

    public function testOversizeUploadIsRejected(): void
    {
        $response = $this->app->handle($this->uploadRequest(str_repeat('a', 1_048_576 + 1)));

        self::assertSame(413, $response->getStatusCode());
        self::assertSame('413 Payload Too Large', $this->json($response)['error']);
        self::assertSame(0, $this->countImportBatches());
    }

    public function testSampleCsvPreviewReportsInvalidRow(): void
    {
        $stream = fopen(dirname(__DIR__, 4) . '/sample/enrolments_sample.csv', 'rb');

        self::assertIsResource($stream);

        try {
            $csv = stream_get_contents($stream);
            self::assertIsString($csv);
            $created = $this->json($this->app->handle($this->uploadRequest($csv)));
        } finally {
            fclose($stream);
        }

        self::assertSame(35, $created['counts']['create']);
        self::assertSame(1, $created['counts']['skip']);

        $page = $this->json($this->app->handle(
            $this->request('GET', '/api/v1/imports/' . $created['id'] . '/rows?action=skip'),
        ));

        self::assertSame(1, $page['total']);
        self::assertSame(6, $page['rows'][0]['row']);
        self::assertSame('invalid_row', $page['rows'][0]['reason']);
        self::assertSame('john@example.com@example.com', $page['rows'][0]['key']['email']);
        self::assertSame([[
            'field' => 'email',
            'message' => 'email must be a valid email address.',
        ]], $page['rows'][0]['errors']);
    }

    public function testUnknownImportRouteIsNotFound(): void
    {
        $response = $this->app->handle($this->request('GET', '/api/v1/imports/1/unknown'));

        self::assertSame(404, $response->getStatusCode());
    }

    /**
     * @param list<string> $rows
     */
    private function csv(array $rows): string
    {
        return "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . implode("\n", $rows)
            . ($rows === [] ? '' : "\n");
    }

    /**
     * @param array<string, string> $overrides
     */
    private function row(array $overrides = []): string
    {
        $values = array_merge([
            'email' => 'user@example.com',
            'first_name' => 'Doe',
            'last_name' => 'Person',
            'course_code' => 'CS101',
            'role' => 'student',
            'starts_at' => '2026-03-01T09:00:00',
            'ends_at' => '2026-11-01T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-01T08:00:00',
            'notes' => '',
        ], $overrides);

        return implode(',', array_map(
            static fn (string $value): string => str_contains($value, ',')
                ? '"' . str_replace('"', '""', $value) . '"'
                : $value,
            array_values($values),
        ));
    }

    private function uploadRequest(string $csv): ServerRequestInterface
    {
        return $this->uploadRequestFromContent($csv);
    }

    private function uploadRequestFromContent(string $csv): ServerRequestInterface
    {
        $upload = new UploadedFile(
            (new StreamFactory())->createStream($csv),
            'enrolments.csv',
            'text/csv',
            strlen($csv),
            UPLOAD_ERR_OK,
        );

        return $this->request('POST', '/api/v1/imports')
            ->withUploadedFiles(['file' => $upload]);
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, $path);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function enrolmentCount(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM enrolments')->fetchColumn();
    }

    private function countImportBatches(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM import_batches')->fetchColumn();
    }
}
