<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class IndexPlatformActivity extends Migration
{
    public function up(): void {$this->db->query('CREATE INDEX idx_platform_activity_seen_user ON user_sessions(last_seen_at,user_id)');}
    public function down(): void {$this->db->query('DROP INDEX idx_platform_activity_seen_user ON user_sessions');}
}
