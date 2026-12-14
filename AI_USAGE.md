# AI usage

This project was built with an AI coding assistant working in the repository. This file records
where the tooling helped, and where its output was wrong and how that was caught.

## Where the tooling helped

**Reading an unfamiliar codebase.** The backend was already a Slim 4 application with Phinx
migrations, an `Enrolment` entity with its own normalisation rules, and a convention of strict
types and no global state. The tooling mapped the existing structure quickly, which made it
possible to put the import core in the right layer (Application, Infrastructure, Delivery) rather
than inventing a new arrangement.

**Turning the brief into a decision table.** The brief is a set of rules in prose: newer data
wins, duplicates are skipped, conflicts are reported. The tooling laid them out as a matrix of
inputs and expected outcomes, which is what the test fixtures in `tests/Unit/CliImportServiceTest.php`
and `tests/Unit/CliImportContractTest.php` assert.

**The SQL-first API classifier.** The hardest part of the API flow is classifying 200,000 staged
rows in one pass: new, newer, same data, stale, duplicate inside the file, missing from the file.
The tooling wrote the window-function query and, after profiling showed a quadratic plan, rewrote
the duplicate detection and added the `ANALYZE` that makes the planner pick the right one. The
result is in `PdoImportPlanRepository`.

**Tests and fixtures.** The unit, integration and feature tests, the throwaway-schema harness, and
the fixture builder that writes CSV rows were all produced with the tooling and then adjusted by
hand as the behaviour changed.

**Documentation.** The README, the reason-code tables and the performance notes were drafted from
the code and the measurements rather than from the brief, so they describe what the program does.

## Where the tooling was wrong

Three cases are worth recording, because none of them would have been caught by reading the code
once.

### The CLI import ran out of memory on a large file

The first version of the CLI import kept every row outcome in a PHP array, kept a
`DateTimeImmutable` for every key it had seen, and ran one `SELECT` per row to look up the stored
enrolment. All the unit tests passed and the sample file worked.

**How it was noticed.** The 200,000-row benchmark run with `php -d memory_limit=128M` died at
about 190,000 rows with `Allowed memory size of 134217728 bytes exhausted`. The stack trace pointed
at a `PDO::execute` deep inside the lookup, which was the first sign that the problem was the
accumulated state rather than the query itself.

**What changed.** The import was rewritten as a two-pass streaming design: the first pass groups
the rows by email and course, the second pass classifies them and looks up the stored rows in
batches of 500. The report is written out row by row, so nothing holds the whole file. The same
benchmark now finishes in 21.1 s with a 42.0 MiB peak, and a second import of the same file
reports every row as `unchanged`.

### A blank last name was turned into a validation error

While adding the CLI reason codes, the validation was changed so that an empty `last_name` was
reported as `missing_field`. That contradicted the existing design, where `last_name` is optional
and an empty value becomes null.

**How it was noticed.** The existing API tests failed: the sample file was expected to produce 35
creates and 1 skip, and it produced 34 creates and 2 skips. Those tests had been written against
the documented behaviour, so the change showed up immediately as a regression rather than as a
new feature.

**What changed.** The `last_name` rule was reverted, the sample expectations were restored, and
the CLI contract test now pins `missing_field` to the fields that are genuinely required.

### An integration test passed for the wrong reason

The test "importing the same file twice changes nothing" called the import service without
consuming the result. Because the service streams its report and writes the rows as the report is
produced, the first import wrote nothing at all.

**How it was noticed.** The test failed with the second run reporting `create` instead of
`unchanged`, which is the opposite of what the name of the test claims. The failure only made
sense once the streaming behaviour was understood, and the fix was to drain the report in the
test, which is also what the console command does.

## How the work was checked

Every claim in the README about behaviour or performance was produced by running the program:

- The full suite (`vendor/bin/phpunit`) covers the classification rules, the dry-run guarantee,
  idempotency, and the schema creation.
- The performance table comes from running the 200,000-row file with `php -d memory_limit=128M` and
  reading the peak memory and RSS of the process, not from an estimate.
- The CLI contract was checked by running the command against an empty database and parsing the
  output, and by checking the row count in `enrolments` before and after a dry run.
