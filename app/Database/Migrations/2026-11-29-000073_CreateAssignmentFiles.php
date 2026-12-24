<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateAssignmentFiles extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE assignment_files(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,assignment_id BIGINT UNSIGNED NOT NULL,student_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,name VARCHAR(180) NOT NULL,mime VARCHAR(80) NOT NULL,bytes BIGINT UNSIGNED NOT NULL,contents LONGBLOB NOT NULL,processing VARCHAR(100) NOT NULL,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,user_id,request_key),INDEX(tenant_id,assignment_id,student_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,FOREIGN KEY(student_id) REFERENCES student_profiles(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->db->query('CREATE TABLE assignment_version_files(submission_id BIGINT UNSIGNED NOT NULL,version_number INT UNSIGNED NOT NULL,file_id BIGINT UNSIGNED NOT NULL,tenant_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(submission_id,version_number,file_id),INDEX(file_id),FOREIGN KEY(submission_id,version_number) REFERENCES assignment_submission_versions(submission_id,version_number) ON DELETE CASCADE,FOREIGN KEY(file_id) REFERENCES assignment_files(id) ON DELETE CASCADE,FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void{foreach(['assignment_version_files','assignment_files'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);}
}
