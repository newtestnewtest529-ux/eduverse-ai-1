<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddQuestionBanks extends Migration {
 public function up(): void { $this->db->query("CREATE TABLE course_question_banks (tenant_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, document_json MEDIUMTEXT NOT NULL, PRIMARY KEY(tenant_id,course_id), FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE, FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB"); }
 public function down(): void { $this->db->query('DROP TABLE course_question_banks'); }
}
