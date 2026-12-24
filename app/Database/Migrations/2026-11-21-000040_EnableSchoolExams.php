<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class EnableSchoolExams extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE online_exams ADD portal_managed BOOLEAN NOT NULL DEFAULT FALSE,
            ADD KEY school_exam_lookup (tenant_id, portal_managed, status, starts_at)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE online_exams DROP KEY school_exam_lookup, DROP COLUMN portal_managed');
    }
}
