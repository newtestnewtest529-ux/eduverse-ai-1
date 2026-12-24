<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddGradeRevision extends Migration {
 public function up():void{$this->db->query('ALTER TABLE assignment_submissions ADD grade_revision INT UNSIGNED NOT NULL DEFAULT 0');}
 public function down():void{$this->db->query('ALTER TABLE assignment_submissions DROP COLUMN grade_revision');}
}
