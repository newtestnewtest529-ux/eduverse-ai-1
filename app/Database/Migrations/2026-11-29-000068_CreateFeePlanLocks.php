<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateFeePlanLocks extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE fee_plan_locks (tenant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void{$this->db->query('DROP TABLE IF EXISTS fee_plan_locks');}
}
