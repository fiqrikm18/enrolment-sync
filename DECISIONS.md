# Decisions

Every ambiguity found while building the enrolment import, and how it was resolved. Each entry
names the question, the choice, and the reason for the choice. The decisions that shaped the CLI
contract are grouped first, then the ones that shaped the API and the shared core.

## The CLI contract

### 1. `line` counts data rows, not CSV records

**Ambiguity.** The brief says `line` is the "1-based data row (header excluded)". The API, by
contrast, numbers the header as row 1 and the first data row as row 2.

**Resolution.** The CLI numbers data rows from 1. The header is not counted and blank lines are
skipped, so a file with blank lines still reports consecutive line numbers for consecutive data
rows. The API keeps its own numbering, where the number is the physical CSV record.

**Why.** The two entry points print different fields (`line` versus `row`) for different
consumers. The CLI wording points at data rows, and a report that a user can line up with their
spreadsheet is more useful than one that counts blank lines.

### 2. A blank line or a short row does not consume a line number

**Ambiguity.** A file can contain a blank line, or a row with fewer columns than the header.

**Resolution.** Blank lines are skipped entirely. A row with the wrong number of columns is a data
row that cannot be parsed, so it is reported as `skip` with `missing_field` and it does consume a
line number.

**Why.** A blank line carries no record, so there is nothing to report about it. A short row is a
record, and dropping it silently would hide a data problem.

### 3. The in-file duplicate key is not the stored identity

**Ambiguity.** The stored identity is `(email, course_code, starts_at)`. The brief defines
`duplicate_in_file` on "same email, course and role".

**Resolution.** Both keys exist and they are deliberately different. The in-file rules group rows
by email and course; the role decides whether a group is a conflict; the first row of a group
wins. The stored identity, which includes the start time, decides what an update writes to.

**Why.** The in-file rules are about the file being self-consistent, while the stored identity is
about which database row a record belongs to. A file that lists the same person on the same course
twice with different start times is ambiguous no matter what the database holds.

### 4. A later duplicate is compared with the first occurrence

**Ambiguity.** When a later row repeats an earlier one, which earlier row is the reference for the
`stale_source` comparison?

**Resolution.** The first occurrence in the file, because the first occurrence is the one that
wins.

**Why.** The brief says the first occurrence wins. Comparing against the latest row seen would
make the outcome depend on scan order rather than on the rule.

### 5. A later duplicate that is newer than the first one is still a duplicate

**Ambiguity.** The brief defines `stale_source` as a duplicate whose timestamp is older. What
about a later duplicate whose timestamp is newer?

**Resolution.** It is reported as `duplicate_in_file`. The stale variant only applies to an older
row.

**Why.** The first occurrence wins, so a newer later row still does not replace it. Reporting it
as stale would claim that older data was skipped, which is not what happened.

### 6. Every row of a conflicting group conflicts

**Ambiguity.** The brief says rows that share an email and course with different roles are a
conflict, and that "every such row is a conflict".

**Resolution.** All rows of the group conflict, including the first one and any duplicates inside
the group. The role check therefore runs before the duplicate check.

**Why.** The brief says every such row. Letting the first row through would write a record whose
role the file contradicts.

### 7. Validation runs first, and a failed row leaves the file checks alone

**Ambiguity.** A row can be invalid and also duplicate another row.

**Resolution.** Validation runs first. A row that fails validation is reported with its validation
reason and takes no part in the duplicate and role-conflict checks: it neither causes a conflict
nor is reported as one.

**Why.** The brief states this explicitly. It also keeps the reasons unambiguous: every row has
exactly one reason, and a validation failure is the most specific one.

### 8. One reason per row when several fields fail

**Ambiguity.** A row can fail more than one check.

**Resolution.** The row is reported with the first failure in field order: email, first name, last
name, course code, role, start date, end date, status, source timestamp. The API still returns
every field error in its `errors` array; the CLI reports one reason because the contract has room
for one.

**Why.** The CLI contract gives each row exactly one reason code, so the first failure has to win.
The field order is the order in the CSV, which makes the choice predictable.

### 9. `last_name` is optional, so `missing_field` never applies to it

**Ambiguity.** The brief lists `missing_field` as a reason but does not say which fields are
required. The sample export contains a row with a blank last name.

**Resolution.** An empty `last_name` becomes null and the row stays valid. `missing_field` covers
an empty email, first name, course code, role, status, start date, end date, or source timestamp,
and a role or status that is not allowed.

**Why.** The design for the shared core made `last_name` optional, and the database column is
nullable. Treating a blank last name as an error would have changed the API behaviour for no
reason.

### 10. `ok` covers create, update and unchanged

**Ambiguity.** The brief says "ok = row is valid and is created", but the action list also contains
`update` and `unchanged`.

**Resolution.** All three successful outcomes use `ok`.

**Why.** The reason vocabulary has eight codes and none of the others fits a successful row. This
is an inconsistency in the brief, resolved in favour of the fixed vocabulary.

### 11. There is no code for "same timestamp, different content"

**Ambiguity.** A stored row can have the same identity and the same `source_updated_at` as the
incoming row but different content. The eight codes do not cover this case.

**Resolution.** It is reported as `conflict` with `duplicate_in_file`, and the README says so
explicitly.

**Why.** The vocabulary is fixed by the brief, so a code had to be chosen. `duplicate_in_file` is
the closest: the incoming row duplicates an identity that already exists but disagrees with it.
The alternative, inventing a ninth code, would break the contract.

### 12. A row older than the stored row is `skip` / `stale_source`

**Ambiguity.** `stale_source` is defined in the brief for duplicates inside a file. The same
reason name is the natural fit for a file that is older than the database.

**Resolution.** The same code is used for both, with `skip` as the action.

**Why.** The rule is the same in both cases: the incoming data is older, so it must not overwrite
newer data.

### 13. The CLI never deletes

**Ambiguity.** The wider brief says the file is the source of truth after an apply, which implies
deleting stored rows that are missing from the file. The CLI action list has no `delete`.

**Resolution.** The CLI is an upsert and never deletes. Deletion remains part of the API apply,
where it is guarded by the "zero valid rows" rule.

**Why.** The CLI contract explicitly lists the actions and `delete` is not among them. This is an
inconsistency between the two parts of the brief, resolved in favour of the explicit CLI
contract. The README states the difference.

### 14. A dry run does not touch the database at all

**Ambiguity.** The API preview writes staging rows into `import_batches` and `import_rows`. The
brief says a dry run must not modify the database.

**Resolution.** The CLI dry run writes nothing, not even staging rows. It groups the file in
memory and reads the stored rows with batched `SELECT` statements.

**Why.** "Must not modify the database" is the strict reading, and a reviewer can check it by
counting rows in every table. The cost is that the CLI cannot reuse the API's SQL classifier,
which is why it has its own.

### 15. The CLI import is atomic and takes the same lock as the API

**Ambiguity.** The brief requires that concurrent imports do not corrupt data but does not say
whether a CLI import is all or nothing.

**Resolution.** The whole file is applied in one transaction behind the same PostgreSQL advisory
lock the API apply uses, so the two writers serialise against each other.

**Why.** An import that leaves half a file applied is harder to reason about than one that either
lands or does not, and sharing the lock is what makes two concurrent imports safe rather than
merely unlikely to clash.

### 16. The import writes as the report is consumed

**Ambiguity.** A 200,000-row report is too large to hold in memory, so the service returns a
generator.

**Resolution.** The service streams the report, and the rows are written while the report is
being produced. A caller that never consumes the report never writes anything.

**Why.** It keeps memory flat for large files. The trade-off is that the caller has to drain the
report, which the console command always does.

### 17. Exit codes and error messages

**Ambiguity.** The brief does not say what the CLI should exit with on failure.

**Resolution.** `0` on success, `1` with a one-line message on anything else: a missing `--file`,
an unreadable file, an invalid CSV, an unknown format, or an unreachable database.

**Why.** A non-zero exit code is what a shell script or CI job checks.

### 18. The JSON output is exactly one object

**Ambiguity.** The text format ends with a summary line. Should the JSON format have one too?

**Resolution.** No. The JSON output is only `{"rows":[...]}`, with one entry per data row and a
trailing newline. The summary is a text-mode extra.

**Why.** The brief gives the JSON shape exactly, and a summary would break the shape.

### 19. The old console commands were removed

**Ambiguity.** `import:preview` and `import:apply` existed before the new CLI contract.

**Resolution.** They were deleted rather than kept as aliases.

**Why.** The new contract replaces them, and the API already offers preview and apply over HTTP.
Keeping both would have meant two ways to do the same thing with different reason vocabularies.

### 20. `create-schema` creates the database and migrates it

**Ambiguity.** The command name could mean "create the tables" or "create the database".

**Resolution.** It creates the database if it does not exist, by connecting to the maintenance
database, and then runs every Phinx migration. It never drops or resets anything.

**Why.** It is the one command a new machine needs, and running it twice is harmless.

## The shared core and the API

### 21. One core, two classifiers

**Ambiguity.** The API and the CLI classify the same file with different vocabularies, so a single
classifier cannot serve both.

**Resolution.** The CSV reader, the normaliser, the validation rules, the normalisation rules and
the storage identity are shared. The classification is not: the API classifies with set-based SQL
over staging tables, and the CLI classifies in the Application layer with the reason codes the
brief fixed.

**Why.** The API has to paginate row details and apply 200,000 rows quickly, which suits SQL. The
CLI has to produce one reason from a fixed list and must not write to the database, which suits
PHP.

### 22. The identity of an enrolment

**Ambiguity.** An enrolment could be identified by the email alone, by email and course, or by
email, course and start time.

**Resolution.** `(email, course_code, starts_at)`, enforced by a unique index. The first two parts
say who and what, the start time says which occurrence.

**Why.** A person can take the same course more than once, and the sample export contains exactly
that case.

### 23. Names are normalised, case is preserved

**Ambiguity.** Should names be lower-cased like the email?

**Resolution.** Control characters are removed and whitespace runs collapse to one space, but the
case is kept. Only the email is lower-cased, because it identifies a person.

**Why.** The email is an identifier and must compare equal regardless of how it was typed. A name
is data, and changing its case would corrupt it.

### 24. Timestamps are compared at second precision

**Ambiguity.** The input may carry fractional seconds, but the stored column keeps whole seconds.

**Resolution.** Comparisons and writes both truncate to seconds.

**Why.** Without this, a file with `08:00:00.123` would look newer than the stored `08:00:00` on
every run, and importing the same file twice would rewrite every row instead of reporting
`unchanged`. The API has the same truncation, so the two entry points agree.

### 25. Timestamps without a zone are read as UTC

**Ambiguity.** The sample export has timestamps with no offset, and the application timezone is
Pacific/Auckland.

**Resolution.** A timestamp without a zone is interpreted as UTC. A timestamp with a zone is
converted to UTC.

**Why.** The export comes from a system that stores UTC. Reading it in the server timezone would
shift every record by twelve hours, and the stored data would change every time the server
timezone changed.

### 26. The API deletes rows that are missing from the file, but not from an empty file

**Ambiguity.** The file is the source of truth, so a file with one row would delete everything
else.

**Resolution.** An apply deletes the stored rows that the file does not contain, unless the file
has no valid rows at all, in which case `deletions_skipped` is reported and nothing is deleted.

**Why.** A file that failed to parse, or that arrived with the wrong columns, would otherwise
empty the database.

### 27. Classification runs in PostgreSQL, and the tables are analysed first

**Ambiguity.** The first implementation classified the staged rows with a query that was correct
but quadratic on large files.

**Resolution.** The duplicate detection was rewritten with window functions and a grouped
pre-filter, and `ANALYZE` runs on the staging and the target table before classification.

**Why.** Without fresh statistics the planner chose a plan that took minutes instead of seconds on
a 200,000-row file. The fix is in `PdoImportPlanRepository`.

### 28. The API writes in one transaction behind an advisory lock

**Ambiguity.** Two applies of two different files could run at the same time.

**Resolution.** An apply takes a transaction-scoped advisory lock before it writes, and the unique
index on the identity is the second line of defence.

**Why.** The lock serialises the writers, and the index makes a duplicate impossible even if
something else writes to the table.

### 29. Row details are always paginated

**Ambiguity.** The brief asks for pagination with a default of 50 and a maximum of 200, but does
not say what happens to a request for more.

**Resolution.** The limit is clamped to 1-200, the offset must not be negative, and an unknown
action or reason filter returns an empty page rather than an error.

**Why.** The response size has to stay bounded no matter how large the import was.

### 30. The frontend is not wired to the backend yet

**Ambiguity.** The brief asks for a UI, and the repository contains a React app.

**Resolution.** The UI stays the scaffold it is, and the import flow is driven from the API and
the CLI. The README says so.

**Why.** This delivery covers the API and the CLI. The shared core is the part the UI will need,
and it is in place.
