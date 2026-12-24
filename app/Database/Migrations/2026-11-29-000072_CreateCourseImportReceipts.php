<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateCourseImportReceipts extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE course_import_receipts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,course_id BIGINT UNSIGNED NOT NULL,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,package_hash CHAR(64) NOT NULL,result JSON NOT NULL,created_by BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,course_id,request_key),UNIQUE(tenant_id,course_id,package_hash),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void{$this->db->query('DROP TABLE IF EXISTS course_import_receipts');}
}
