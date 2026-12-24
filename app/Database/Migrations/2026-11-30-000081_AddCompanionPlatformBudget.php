<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddCompanionPlatformBudget extends Migration
{
 public function up(): void {$this->db->query('CREATE TABLE companion_platform_usage(environment VARCHAR(12) NOT NULL,usage_day DATE NOT NULL,requests INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(environment,usage_day)) ENGINE=InnoDB');}
 public function down(): void {$this->db->query('DROP TABLE IF EXISTS companion_platform_usage');}
}
