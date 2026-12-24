<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class RetainAiConnectionResult extends Migration
{
 public function up(): void {$this->db->query('ALTER TABLE ai_provider_settings ADD last_check_error VARCHAR(500) NULL');}
 public function down(): void {$this->db->query('ALTER TABLE ai_provider_settings DROP COLUMN last_check_error');}
}
