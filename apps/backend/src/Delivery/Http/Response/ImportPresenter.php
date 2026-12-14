<?php

declare(strict_types=1);

namespace App\Delivery\Http\Response;

use App\Application\Import\ImportBatch;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRow;
use App\Application\Import\ImportRowPage;
use DateTimeImmutable;

final readonly class ImportPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function batch(ImportBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'filename' => $batch->filename,
            'checksum' => $batch->checksum,
            'status' => $batch->status->value,
            'counts' => [
                'create' => $batch->createCount,
                'update' => $batch->updateCount,
                'unchanged' => $batch->unchangedCount,
                'skip' => $batch->skipCount,
                'conflict' => $batch->conflictCount,
                'delete' => $batch->deleteCount,
            ],
            'applied' => [
                'created' => $batch->appliedCreated,
                'updated' => $batch->appliedUpdated,
                'deleted' => $batch->appliedDeleted,
            ],
            'deletions_skipped' => $batch->deletionsSkipped,
            'error_message' => $batch->errorMessage,
            'created_at' => $this->timestamp($batch->createdAt),
            'applied_at' => $this->timestamp($batch->appliedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function page(ImportRowPage $page): array
    {
        return [
            'batch_id' => $page->batchId,
            'total' => $page->total,
            'limit' => $page->limit,
            'offset' => $page->offset,
            'rows' => array_map(
                fn (ImportRow $row): array => $this->row($row),
                $page->rows,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function result(ImportResult $result): array
    {
        return [
            'batch_id' => $result->batchId,
            'status' => $result->status->value,
            'applied' => [
                'created' => $result->created,
                'updated' => $result->updated,
                'deleted' => $result->deleted,
            ],
            'applied_at' => $this->timestamp($result->appliedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ImportRow $row): array
    {
        return [
            'row' => $row->rowNumber,
            'action' => $row->action?->value,
            'reason' => $row->reason?->value,
            'key' => [
                'email' => $row->email,
                'course_code' => $row->courseCode,
                'starts_at' => $this->timestamp($row->startsAt),
            ],
            'before' => $row->before,
            'after' => $row->after,
            'changed_fields' => $row->changedFields,
            'errors' => $row->errors,
        ];
    }

    private function timestamp(?DateTimeImmutable $value): ?string
    {
        return $value?->format('Y-m-d\TH:i:s\Z');
    }
}
