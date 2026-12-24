<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class IndexPushRetention extends Migration
{
    public function up(): void {$this->db->query('CREATE INDEX push_retention ON push_deliveries(created_at)');}
    public function down(): void {$this->db->query('DROP INDEX push_retention ON push_deliveries');}
}
