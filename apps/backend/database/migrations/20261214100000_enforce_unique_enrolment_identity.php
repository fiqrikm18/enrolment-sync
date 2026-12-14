<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EnforceUniqueEnrolmentIdentity extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(
            'UPDATE enrolments SET email = lower(trim(email)) WHERE email <> lower(trim(email))',
        );

        $this->table('enrolments')
            ->removeIndexByName('idx_enrolments_email_course_starts_at')
            ->addIndex(['email', 'course_code', 'starts_at'], [
                'unique' => true,
                'name' => 'uniq_enrolments_email_course_starts_at',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('enrolments')
            ->removeIndexByName('uniq_enrolments_email_course_starts_at')
            ->addIndex(['email', 'course_code', 'starts_at'], [
                'name' => 'idx_enrolments_email_course_starts_at',
            ])
            ->update();
    }
}
