<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddCentralWorkforceCredentials extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS ai_workforce_central_credentials (
            tenant_id BIGINT UNSIGNED PRIMARY KEY,
            installation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            token_cipher TEXT NOT NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE KEY (installation_id),
            FOREIGN KEY (tenant_id) REFERENCES ai_workforce_central_links(tenant_id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }

    public function down(): void
    {
        // Do not silently lose the only credentials for dynamically linked institutions.
        if ($this->db->table('ai_workforce_central_credentials')->countAllResults() > 0)
            throw new \RuntimeException('Remove or migrate dynamic Workforce credentials before rollback.');
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_central_credentials');
    }
}
