<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddFormReviewWorkflow extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE dynamic_form_entries ADD status VARCHAR(24) NOT NULL DEFAULT 'submitted', ADD review_comment TEXT NULL, ADD reviewed_by BIGINT UNSIGNED NULL, ADD reviewed_at DATETIME NULL, ADD INDEX form_review_queue(tenant_id,form_id,status,id)");
    }
    public function down(): void
    {
        $this->db->query('ALTER TABLE dynamic_form_entries DROP INDEX form_review_queue, DROP COLUMN status, DROP COLUMN review_comment, DROP COLUMN reviewed_by, DROP COLUMN reviewed_at');
    }
}
