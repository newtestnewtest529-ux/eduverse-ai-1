<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddCourseQuizzes extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE online_exams
            MODIFY section_id BIGINT UNSIGNED NULL, MODIFY subject_id BIGINT UNSIGNED NULL,
            ADD course_id BIGINT UNSIGNED NULL, ADD attempt_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
            ADD shuffle_questions BOOLEAN NOT NULL DEFAULT FALSE, ADD KEY exam_course_lookup (tenant_id, course_id, status),
            ADD CONSTRAINT exam_course_fk FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE RESTRICT');
        $this->db->query('ALTER TABLE question_bank
            MODIFY subject_id BIGINT UNSIGNED NULL');
        $this->forge->addColumn('exam_responses', [
            'display_order' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down(): void
    {
        if ($this->db->table('online_exams')->where('course_id IS NOT NULL')->countAllResults()) {
            throw new RuntimeException('Resolve course quiz records before rolling back this migration.');
        }
        $this->forge->dropColumn('exam_responses', 'display_order');
        $this->db->query('ALTER TABLE online_exams DROP FOREIGN KEY exam_course_fk, DROP KEY exam_course_lookup,
            DROP COLUMN course_id, DROP COLUMN attempt_limit, DROP COLUMN shuffle_questions,
            MODIFY section_id BIGINT UNSIGNED NOT NULL, MODIFY subject_id BIGINT UNSIGNED NOT NULL');
        $this->db->query('ALTER TABLE question_bank MODIFY subject_id BIGINT UNSIGNED NOT NULL');
    }
}
