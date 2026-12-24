<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddMobileCoursework extends Migration {
 public function up():void{
  $this->db->query('ALTER TABLE exam_attempts ADD answer_revision INT UNSIGNED NOT NULL DEFAULT 0');
  $this->db->query('CREATE TABLE assignment_answer_drafts(tenant_id BIGINT UNSIGNED NOT NULL,assignment_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,answer_text TEXT NOT NULL,deleted TINYINT NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL,submission_version INT UNSIGNED NOT NULL,updated_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,assignment_id,user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
 }
 public function down():void{$this->db->query('DROP TABLE assignment_answer_drafts');$this->db->query('ALTER TABLE exam_attempts DROP COLUMN answer_revision');}
}
