<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

final class CreateFormResponseDrafts extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE dynamic_form_response_drafts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            form_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            version_id BIGINT UNSIGNED NOT NULL, entity_id BIGINT UNSIGNED NULL,
            data JSON NOT NULL, step INT UNSIGNED NOT NULL DEFAULT 0,
            revision INT UNSIGNED NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL,
            UNIQUE(tenant_id,form_id,user_id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE,
            FOREIGN KEY(version_id) REFERENCES dynamic_form_versions(id)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE dynamic_form_draft_files (
            draft_id BIGINT UNSIGNED NOT NULL, file_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY(draft_id,file_id), INDEX(file_id),
            FOREIGN KEY(draft_id) REFERENCES dynamic_form_response_drafts(id) ON DELETE CASCADE,
            FOREIGN KEY(file_id) REFERENCES dynamic_form_files(id)
        ) ENGINE=InnoDB");
    }
    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS dynamic_form_draft_files');
        $this->db->query('DROP TABLE IF EXISTS dynamic_form_response_drafts');
    }
}
