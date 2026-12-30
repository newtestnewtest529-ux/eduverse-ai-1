<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddCentralWorkforceLinks extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE ai_workforce_central_links (
            tenant_id BIGINT UNSIGNED PRIMARY KEY,
            workspace_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            status ENUM('active','paused') NOT NULL DEFAULT 'paused',
            updated_at DATETIME NOT NULL,
            UNIQUE KEY (workspace_id),
            FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE ai_workforce_central_reservations (
            turn_id BIGINT UNSIGNED PRIMARY KEY,
            workspace_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            receipt_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
            created_at DATETIME NOT NULL, reserved_at DATETIME NULL,
            UNIQUE KEY (event_key), UNIQUE KEY (workspace_id,receipt_id),
            FOREIGN KEY (turn_id) REFERENCES companion_turns(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_central_reservations');
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_central_links');
    }
}
