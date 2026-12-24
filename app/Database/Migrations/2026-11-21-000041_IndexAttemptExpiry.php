<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class IndexAttemptExpiry extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE exam_attempts ADD KEY exam_attempt_expiry (status, started_at, tenant_id, exam_id)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE exam_attempts DROP KEY exam_attempt_expiry');
    }
}
