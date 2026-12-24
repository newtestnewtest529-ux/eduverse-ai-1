<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

final class CreateDynamicForms extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE dynamic_forms (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            scope VARCHAR(16) NOT NULL DEFAULT 'workspace', title VARCHAR(180) NOT NULL,
            context VARCHAR(24) NOT NULL DEFAULT 'standalone', draft JSON NOT NULL,
            revision INT UNSIGNED NOT NULL DEFAULT 1, published_version_id BIGINT UNSIGNED NULL,
            archived TINYINT NOT NULL DEFAULT 0, created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX(tenant_id,archived), FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE dynamic_form_versions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, form_id BIGINT UNSIGNED NOT NULL,
            version_number INT UNSIGNED NOT NULL, definition JSON NOT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            UNIQUE(form_id,version_number), FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE dynamic_form_assignments (
            form_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, enabled TINYINT NOT NULL DEFAULT 1,
            PRIMARY KEY(form_id,tenant_id), FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE,
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE dynamic_form_entries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            form_id BIGINT UNSIGNED NOT NULL, version_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            entity_id BIGINT UNSIGNED NULL, data JSON NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 1,
            request_key VARCHAR(64) NOT NULL, request_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE(tenant_id,form_id,request_key), UNIQUE(tenant_id,form_id,entity_id), INDEX(tenant_id,user_id,id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE,
            FOREIGN KEY(version_id) REFERENCES dynamic_form_versions(id)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE dynamic_form_files (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            form_id BIGINT UNSIGNED NOT NULL, version_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            field_id VARCHAR(60) NOT NULL, filename VARCHAR(180) NOT NULL, mime VARCHAR(80) NOT NULL,
            bytes INT UNSIGNED NOT NULL, checksum CHAR(64) NOT NULL, contents MEDIUMBLOB NOT NULL,
            processing VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL,
            INDEX(tenant_id,user_id,form_id), FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE,
            FOREIGN KEY(version_id) REFERENCES dynamic_form_versions(id)
        ) ENGINE=InnoDB");
    }
    public function down(): void
    {
        foreach (['dynamic_form_files','dynamic_form_entries','dynamic_form_assignments','dynamic_form_versions','dynamic_forms'] as $table) $this->forge->dropTable($table);
    }
}
