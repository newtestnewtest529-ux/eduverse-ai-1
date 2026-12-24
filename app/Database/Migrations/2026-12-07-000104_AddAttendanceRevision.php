<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddAttendanceRevision extends Migration
{
    public function up(): void { $this->db->query('ALTER TABLE attendance_records ADD revision INT UNSIGNED NOT NULL DEFAULT 1'); }
    public function down(): void { $this->db->query('ALTER TABLE attendance_records DROP COLUMN revision'); }
}
