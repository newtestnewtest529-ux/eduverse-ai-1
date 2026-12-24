<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class IndexAssessmentDeadlines extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE online_exams ADD KEY agenda_assessment_deadlines (tenant_id, status, ends_at)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE online_exams DROP KEY agenda_assessment_deadlines');
    }
}
