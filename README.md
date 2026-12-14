# Enrolment Sync

Backend for importing enrolment exports from CSV. The same import core is driven by two entry
points: the HTTP API and the CLI.

The API flow is **upload → preview → apply**:

1. A CSV is uploaded and parsed into a staging plan.
2. The plan is classified row by row (create / update / unchanged / skip / conflict / delete).
3. The user reviews the preview and explicitly applies it.
4. Apply writes the valid rows to `enrolments` in one transaction.

Preview never modifies `enrolments`. Only an explicit apply does.

The CLI flow is **import**, with an optional `--dry-run` that reports without writing. The CLI
uses its own reason codes, listed in the [CLI](#cli) section.

- Backend: `apps/backend` (PHP 8.4, Slim 4, PostgreSQL 16)
- Sample export: `sample/enrolments_sample.csv`

## Setup

```bash
docker compose up -d db
cd apps/backend
composer install
cp .env.example .env
php bin/sync create-schema
```

`create-schema` creates the database if it does not exist and applies every migration.

Run the tests (they use throwaway PostgreSQL schemas, so the migrated database is not touched):

```bash
cd apps/backend
vendor/bin/phpunit
```

## How rows are classified in the API

Every row in the file gets exactly one action and one reason code.

| Action | Reason | Meaning |
| --- | --- | --- |
| `create` | `new` | No stored enrolment with this key. |
| `update` | `source_newer` | The file is newer and at least one field differs. |
| `update` | `source_newer_only` | The file is newer and only `source_updated_at` differs. |
| `unchanged` | `same_data` | The file matches the stored row, including `source_updated_at`. |
| `skip` | `stale_source` | The stored row is newer; the file never overwrites newer data. |
| `conflict` | `same_source_timestamp` | Same `source_updated_at`, different data. |
| `skip` | `invalid_row` | The row failed validation; errors are reported per field. |
| `skip` | `duplicate_in_file` | A later row repeats a key already present in the file. |
| `conflict` | `duplicate_key_in_file` | The same key appears more than once with different data. |
| `delete` | `missing_from_file` | The key exists in the database but not in the file. |

The import key is the normalised `(email, course_code, starts_at)` triple, which is enforced by a
unique index on `enrolments`.

## Normalisation

- **Email**: trimmed and lower-cased; it identifies a person and is stored normalised.
- **Names**: control characters are removed and whitespace is collapsed to single spaces; case is
  preserved. `first_name` is required, `last_name` is optional.
- **Timestamps**: parsed as ISO 8601 (with or without an offset) and converted to UTC. All stored
  timestamps are UTC.
- **Course code**: trimmed. **Role**: `student`, `assistant` or `teacher`. **Status**: `active` or
  `suspended`.

## API

All endpoints live under `/api/v1` and return JSON. Errors use
`{"error": "...", "message": "..."}`.

### `POST /api/v1/imports` — upload and preview

`multipart/form-data` with a single `file` part. Responds `201` with the batch summary.

```json
{
  "id": 1,
  "filename": "enrolments.csv",
  "checksum": "5f2c…",
  "status": "previewed",
  "counts": {
    "create": 35,
    "update": 0,
    "unchanged": 0,
    "skip": 1,
    "conflict": 0,
    "delete": 0
  },
  "applied": {"created": 0, "updated": 0, "deleted": 0},
  "deletions_skipped": false,
  "error_message": null,
  "created_at": "2026-12-14T09:00:00Z",
  "applied_at": null
}
```

### `GET /api/v1/imports/{id}` — batch summary

`200` with the same shape as above, `404` when the batch does not exist.

### `GET /api/v1/imports/{id}/rows` — row details

Query parameters:

| Parameter | Default | Notes |
| --- | --- | --- |
| `limit` | `50` | 1–200. |
| `offset` | `0` | Any non-negative integer. |
| `action` | – | One of `create`, `update`, `unchanged`, `skip`, `conflict`, `delete`. |
| `reason` | – | A reason code; unknown values return an empty page. |

```json
{
  "batch_id": 1,
  "total": 36,
  "limit": 50,
  "offset": 0,
  "rows": [
    {
      "row": 6,
      "action": "skip",
      "reason": "invalid_row",
      "key": {
        "email": "john@example.com@example.com",
        "course_code": "MATH200",
        "starts_at": "2026-03-27T09:00:00Z"
      },
      "before": null,
      "after": null,
      "changed_fields": [],
      "errors": [
        {"field": "email", "message": "email must be a valid email address."}
      ]
    }
  ]
}
```

Rows are always paginated, so the response size stays bounded regardless of file size.

### `POST /api/v1/imports/{id}/apply` — apply the preview

Valid rows are applied; invalid and conflicting rows are skipped and reported in the preview.
Responds `200`:

```json
{
  "batch_id": 1,
  "status": "applied",
  "applied": {"created": 35, "updated": 0, "deleted": 0},
  "applied_at": "2026-12-14T09:05:00Z"
}
```

### Status codes

| Code | When |
| --- | --- |
| `201` | Preview created. |
| `200` | Batch summary, row page, apply result. |
| `404` | Unknown batch. |
| `409` | Batch already applied, or not in the `previewed` state. |
| `413` | Upload larger than `IMPORT_MAX_FILE_SIZE`. |
| `422` | Missing upload, unreadable file, invalid CSV, invalid query parameters. |

## CLI

```bash
cd apps/backend
php bin/sync create-schema
php bin/sync import --file ../../sample/enrolments_sample.csv --dry-run --format=json
php bin/sync import --file ../../sample/enrolments_sample.csv
```

`create-schema` creates the database if it does not exist and applies every migration.

`import` reads a CSV file and reports one line per data row. `--dry-run` reports what the file
would change and writes nothing. Without `--dry-run` the rows are written in one transaction.

`--format=json` prints the report as JSON, one entry per data row:

```json
{"rows":[{"line":1,"action":"create","reason":"ok"}]}
```

`line` is the 1-based data row number, the header excluded. `--format=text` (the default) prints
the same rows in a table and ends with a summary:

```
1      create     ok
2      create     ok
...
36 rows: 33 create, 0 update, 0 unchanged, 1 skip, 2 conflict
```

The CLI uses its own reason codes:

| Action | Reason | Meaning |
| --- | --- | --- |
| `create`, `update`, `unchanged` | `ok` | The row is valid and is written, or matches what is stored. |
| `skip` | `invalid_email` | The email address is not valid. |
| `skip` | `missing_field` | A required field is empty or not allowed. |
| `skip` | `bad_date` | A timestamp cannot be parsed. |
| `skip` | `ends_before_start` | `ends_at` is before `starts_at`. |
| `skip` | `duplicate_in_file` | A later row repeats the email, course and role of an earlier row; the first row wins. |
| `skip` | `stale_source` | A later duplicate carries an older `source_updated_at`, or the stored row is newer than the file. |
| `conflict` | `role_conflict_in_file` | The email and course appear with more than one role; every such row conflicts. |
| `conflict` | `duplicate_in_file` | The stored row has the same identity and the same source timestamp but different content. |

Validation runs first, and a row that fails validation takes no part in the file checks. The CLI
never deletes: rows that are missing from the file are left alone.

Both commands exit `0` on success and `1` when the file is unreadable, the file is invalid, or the
database cannot be reached.

## Configuration

| Variable | Default | Purpose |
| --- | --- | --- |
| `IMPORT_MAX_FILE_SIZE` | `134217728` (128 MiB) | Largest accepted upload. |
| `IMPORT_BATCH_SIZE` | `500` | Rows staged per database round trip (clamped to 1–2000). |

The PHP SAPI limits must be at least as large as the configured maximum:

```ini
upload_max_filesize = 128M
post_max_size = 128M
```

## Safety rules

- **The file is the source of truth.** After an apply, the database matches the file.
- **Newer stored data is never overwritten.** An update only happens when the incoming
  `source_updated_at` is newer than the stored one.
- **Partial apply.** Valid rows are applied; invalid and conflicting rows are skipped and reported.
- **Idempotent.** Importing the same file twice produces `unchanged` rows and writes nothing the
  second time.
- **Deletions are safe.** Rows missing from the file are hard-deleted on apply. A file with zero
  valid rows never deletes anything (`deletions_skipped` is reported in the batch summary).
- **Concurrent imports are safe.** Apply runs in one transaction behind a PostgreSQL advisory lock,
  and the unique key on `(email, course_code, starts_at)` prevents duplicate rows.

## Performance

Measured on a 200,000-row CSV (28 MiB) with `php -d memory_limit=128M`, PostgreSQL 16 on the same
machine:

| Step | Wall time | Peak PHP memory | Peak process RSS |
| --- | --- | --- | --- |
| Preview (parse, validate, classify) | 30.5 s | 12.0 MiB | 58.3 MiB |
| Apply (200,000 inserts) | 6.3 s | 6.0 MiB | 51.5 MiB |
| CLI dry run | 21.1 s | 42.0 MiB | 85.8 MiB |
| CLI import (200,000 inserts) | 36.7 s | 44.0 MiB | 87.6 MiB |

The file is streamed row by row, rows are staged in batches, and classification happens in
PostgreSQL, so memory stays flat regardless of file size. Row inspection stays paginated.

The CLI reads the file twice, once to group the rows by email and course and once to classify
them. The report is written out row by row and the stored rows are looked up in batches, so a
large file does not have to fit in memory.

Staged rows are analysed (`ANALYZE`) before classification: without fresh statistics the planner
falls back to a quadratic plan and a 200,000-row preview takes many minutes instead of seconds.
