<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddAiProviderRouting extends Migration
{
 public function up(): void {
  $this->db->query("ALTER TABLE ai_provider_settings ADD provider VARCHAR(16) NOT NULL DEFAULT 'openai', ADD free_only TINYINT NOT NULL DEFAULT 0, ADD fallback_cipher TEXT NULL");
  $this->db->query("CREATE TABLE ai_provider_attempts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,turn_id BIGINT UNSIGNED NOT NULL,provider VARCHAR(16) NOT NULL,model VARCHAR(100) NOT NULL,outcome VARCHAR(24) NOT NULL,input_tokens INT UNSIGNED NULL,output_tokens INT UNSIGNED NULL,created_at DATETIME NOT NULL,INDEX(tenant_id,turn_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(turn_id) REFERENCES companion_turns(id) ON DELETE CASCADE) ENGINE=InnoDB");
 }
 public function down(): void {$this->db->query('DROP TABLE IF EXISTS ai_provider_attempts');$this->db->query('ALTER TABLE ai_provider_settings DROP COLUMN provider,DROP COLUMN free_only,DROP COLUMN fallback_cipher');}
}
