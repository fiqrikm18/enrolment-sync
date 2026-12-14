<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateImportTables extends AbstractMigration
{
    public function change(): void
    {
        $batches = $this->table('import_batches', [
            'id' => false,
            'primary_key' => ['id'],
        ]);
        $batches
            ->addColumn('id', 'biginteger', ['identity' => true])
            ->addColumn('filename', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('checksum', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('status', 'string', ['limit' => 16, 'null' => false, 'default' => 'staged'])
            ->addColumn('create_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('update_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('unchanged_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('skip_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('conflict_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('delete_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('applied_created', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('applied_updated', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('applied_deleted', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('deletions_skipped', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('error_message', 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('applied_at', 'datetime', ['null' => true])
            ->create();

        $rows = $this->table('import_rows', [
            'id' => false,
            'primary_key' => ['id'],
        ]);
        $rows
            ->addColumn('id', 'biginteger', ['identity' => true])
            ->addColumn('batch_id', 'biginteger', ['null' => false])
            ->addColumn('row_number', 'integer', ['null' => true])
            ->addColumn('email', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('first_name', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('last_name', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('course_code', 'string', ['limit' => 32, 'null' => true])
            ->addColumn('role', 'string', ['limit' => 32, 'null' => true])
            ->addColumn('starts_at', 'datetime', ['null' => true])
            ->addColumn('ends_at', 'datetime', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 32, 'null' => true])
            ->addColumn('source_updated_at', 'datetime', ['null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('validation_errors', 'jsonb', ['null' => true])
            ->addColumn('action', 'string', ['limit' => 16, 'null' => true])
            ->addColumn('reason', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('enrolment_id', 'integer', ['null' => true])
            ->addColumn('changed_fields', 'jsonb', ['null' => true])
            ->addColumn('before', 'jsonb', ['null' => true])
            ->addForeignKey('batch_id', 'import_batches', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
            ])
            ->addIndex(['batch_id', 'action'])
            ->addIndex(['batch_id', 'reason'])
            ->addIndex(['batch_id', 'email', 'course_code', 'starts_at'], [
                'name' => 'idx_import_rows_batch_key',
            ])
            ->create();

        $this->execute(
            'CREATE UNIQUE INDEX uniq_import_rows_batch_row'
            . ' ON import_rows (batch_id, row_number) WHERE row_number IS NOT NULL',
        );
    }
}
