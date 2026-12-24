<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateAdmissionCourseReceipts extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE admission_course_receipts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,application_id BIGINT UNSIGNED NOT NULL,student_id BIGINT UNSIGNED NOT NULL,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,snapshot JSON NOT NULL,created_by BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,application_id,request_key),INDEX(tenant_id,application_id,id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(application_id) REFERENCES admission_applications(id) ON DELETE CASCADE,FOREIGN KEY(student_id) REFERENCES student_profiles(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void{$this->db->query('DROP TABLE IF EXISTS admission_course_receipts');}
}
