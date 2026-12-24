<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddAiControlCenter extends Migration
{
 public function up(): void {
  $this->db->query("CREATE TABLE ai_provider_settings(scope VARCHAR(12) NOT NULL,scope_id BIGINT UNSIGNED NOT NULL,mode VARCHAR(12) NOT NULL,model VARCHAR(100) NOT NULL,key_cipher TEXT NULL,key_last4 VARCHAR(4) NULL,verified_at DATETIME NULL,last_checked_at DATETIME NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED NULL,updated_at DATETIME NOT NULL,PRIMARY KEY(scope,scope_id),FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");
  $this->db->query("CREATE TABLE ai_workspace_entitlements(tenant_id BIGINT UNSIGNED PRIMARY KEY,tier VARCHAR(12) NOT NULL,daily_limit INT UNSIGNED NOT NULL,learner_limit INT UNSIGNED NOT NULL,allow_byok TINYINT NOT NULL DEFAULT 0,expires_at DATETIME NULL,reason VARCHAR(500) NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,granted_by BIGINT UNSIGNED NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(granted_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");
  $this->db->query("CREATE TABLE ai_addon_requests(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,requested_by BIGINT UNSIGNED NOT NULL,addon VARCHAR(40) NOT NULL,note VARCHAR(1000) NOT NULL,status VARCHAR(16) NOT NULL DEFAULT 'requested',review_note VARCHAR(1000) NOT NULL DEFAULT '',revision INT UNSIGNED NOT NULL DEFAULT 1,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,UNIQUE(tenant_id,request_key),INDEX(status,created_at),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
  $this->db->query('ALTER TABLE companion_turns ADD provider_version CHAR(64) NULL, ADD grant_revision INT UNSIGNED NOT NULL DEFAULT 0');
 }
 public function down(): void {$this->db->query('ALTER TABLE companion_turns DROP COLUMN provider_version,DROP COLUMN grant_revision');foreach(['ai_addon_requests','ai_workspace_entitlements','ai_provider_settings'] as $t)$this->db->query('DROP TABLE IF EXISTS '.$t);}
}
