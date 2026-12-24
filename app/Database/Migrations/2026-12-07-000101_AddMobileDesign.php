<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddMobileDesign extends Migration {
 public function up(): void { $this->db->query("CREATE TABLE mobile_design_settings (scope_key VARCHAR(80) PRIMARY KEY, settings_json TEXT NOT NULL, previous_json TEXT NULL, revision INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL) ENGINE=InnoDB"); $this->db->table('mobile_design_settings')->insert(['scope_key'=>'platform','settings_json'=>json_encode(\App\Services\MobileDesign::POLICY, JSON_THROW_ON_ERROR),'revision'=>0,'updated_at'=>gmdate('Y-m-d H:i:s')]); }
 public function down(): void { $this->db->query('DROP TABLE IF EXISTS mobile_design_settings'); }
}
