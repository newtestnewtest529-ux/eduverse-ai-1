<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddCourseAssignments extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE assignments
            MODIFY section_id BIGINT UNSIGNED NULL, MODIFY subject_id BIGINT UNSIGNED NULL,
            ADD course_id BIGINT UNSIGNED NULL, ADD available_at DATETIME NULL,
            ADD KEY assignment_course_due (tenant_id, course_id, due_at),
            ADD CONSTRAINT assignment_course_fk FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE');
        $this->forge->addColumn('assignment_submissions', [
            'version_number' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
        ]);
        $this->forge->addField([
            'submission_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'version_number' => ['type' => 'INT', 'unsigned' => true],
            'submission_text' => ['type' => 'LONGTEXT'],
            'submitted_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['submission_id', 'version_number'], true);
        $this->forge->addForeignKey('submission_id', 'assignment_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('assignment_submission_versions');
    }

    public function down(): void
    {
        if ($this->db->table('assignments')->where('course_id IS NOT NULL')->countAllResults()) {
            throw new RuntimeException('Back up course assignments before rolling back this migration.');
        }
        $this->forge->dropTable('assignment_submission_versions', true);
        $this->forge->dropColumn('assignment_submissions', 'version_number');
        $this->db->query('ALTER TABLE assignments DROP FOREIGN KEY assignment_course_fk, DROP KEY assignment_course_due,
            DROP COLUMN course_id, DROP COLUMN available_at,
            MODIFY section_id BIGINT UNSIGNED NOT NULL, MODIFY subject_id BIGINT UNSIGNED NOT NULL');
    }
}
