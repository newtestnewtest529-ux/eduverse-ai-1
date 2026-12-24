<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddPushReminders extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE push_registry_lock (id TINYINT PRIMARY KEY,cursor_id BIGINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB');
        $this->db->query('INSERT INTO push_registry_lock(id) VALUES(1)');
        $this->db->query("CREATE TABLE learner_push_settings (tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,revision INT UNSIGNED NOT NULL,settings_json TEXT NOT NULL,PRIMARY KEY(tenant_id,user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE push_devices (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,installation_hash CHAR(64) NOT NULL UNIQUE,tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,session_hash CHAR(64) NOT NULL,token VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,platform VARCHAR(8) NOT NULL,generation INT UNSIGNED NOT NULL,enabled TINYINT NOT NULL,updated_at DATETIME NOT NULL,KEY push_owner(tenant_id,user_id,enabled),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE push_deliveries (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,device_id BIGINT UNSIGNED NOT NULL,device_generation INT UNSIGNED NOT NULL,tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,kind VARCHAR(16) NOT NULL,event_key CHAR(64) NOT NULL,event_id BIGINT UNSIGNED NOT NULL,event_at DATETIME NOT NULL,status VARCHAR(24) NOT NULL,ticket VARCHAR(128) NULL,error_code VARCHAR(64) NULL,created_at DATETIME NOT NULL,UNIQUE KEY push_once(device_id,event_key),KEY push_receipts(status,created_at),FOREIGN KEY(device_id) REFERENCES push_devices(id) ON DELETE CASCADE,FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    }
    public function down(): void {foreach (['push_deliveries','push_devices','learner_push_settings','push_registry_lock'] as $table)$this->db->query('DROP TABLE '.$table);}
}
