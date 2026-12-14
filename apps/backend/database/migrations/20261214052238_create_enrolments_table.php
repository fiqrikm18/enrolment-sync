<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEnrolmentsTable extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function change(): void
    {

        $table = $this->table('enrolments');
        $table
            ->addColumn('email', 'string', [
                'limit' => 255,
                'null'  => false,
            ])
            ->addColumn('first_name', 'string', [
                'limit' => 100,
                'null'  => false,
            ])
            ->addColumn('last_name', 'string', [
                'limit' => 100,
                'null'  => true,
            ])
            ->addColumn('course_code', 'string', [
                'limit' => 32,
                'null'  => false,
            ])
            ->addColumn('role', 'string', [
                'limit' => 32,
                'null'  => false,
            ])
            ->addColumn('starts_at', 'datetime', [
                'null' => false,
            ])
            ->addColumn('ends_at', 'datetime', [
                'null' => false,
            ])
            ->addColumn('status', 'string', [
                'limit' => 32,
                'null'  => false,
            ])
            ->addColumn('source_updated_at', 'datetime', [
                'null' => false,
            ])
            ->addColumn('notes', 'text', [
                'null' => true,
            ])
            ->addTimestamps()
            ->addIndex(['email'])
            ->addIndex(['course_code'])
            ->addIndex(['status'])
            ->addIndex(['email', 'course_code', 'starts_at'], [
                'name' => 'idx_enrolments_email_course_starts_at',
            ])
            ->create();
    }
}
