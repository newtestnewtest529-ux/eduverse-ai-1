<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateManagedLearningDelivery extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE learning_delivery_locks(tenant_id BIGINT UNSIGNED PRIMARY KEY,FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->db->query('CREATE TABLE learning_assets(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,course_id BIGINT UNSIGNED NOT NULL,kind VARCHAR(16) NOT NULL,name VARCHAR(180) NOT NULL,mime VARCHAR(80) NOT NULL,bytes BIGINT UNSIGNED NOT NULL,contents LONGBLOB NOT NULL,processing VARCHAR(100) NOT NULL,duration_seconds INT UNSIGNED NULL,published TINYINT NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL DEFAULT 1,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_by BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,request_key),INDEX(tenant_id,course_id,id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->db->query('CREATE TABLE learning_classrooms(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,course_id BIGINT UNSIGNED NOT NULL,title VARCHAR(180) NOT NULL,starts_at DATETIME NOT NULL,ends_at DATETIME NOT NULL,join_url VARCHAR(2048) NOT NULL,cancelled TINYINT NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL DEFAULT 1,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_by BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,request_key),INDEX(tenant_id,course_id,starts_at),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void{foreach(['learning_classrooms','learning_assets','learning_delivery_locks'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);}
}
