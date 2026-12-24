<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class LinkAdmissionFees extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE admission_applications ADD fee_plan_assignment_id BIGINT UNSIGNED NULL, ADD decision_request_key VARCHAR(64) NULL, ADD decision_request_hash VARCHAR(255) NULL');
    }
    public function down(): void
    {
        $this->db->query('ALTER TABLE admission_applications DROP COLUMN fee_plan_assignment_id, DROP COLUMN decision_request_key, DROP COLUMN decision_request_hash');
    }
}
