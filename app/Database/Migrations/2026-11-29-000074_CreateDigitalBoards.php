<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateDigitalBoards extends Migration
{
 public function up(): void {$this->db->query("CREATE TABLE digital_boards(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,course_id BIGINT UNSIGNED NOT NULL,title VARCHAR(180) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'draft',revision INT UNSIGNED NOT NULL DEFAULT 1,document MEDIUMTEXT NOT NULL,bytes INT UNSIGNED NOT NULL,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,updated_at DATETIME NOT NULL,UNIQUE(tenant_id,request_key),INDEX(tenant_id,course_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB");}
 public function down(): void {$this->db->query('DROP TABLE IF EXISTS digital_boards');}
}
