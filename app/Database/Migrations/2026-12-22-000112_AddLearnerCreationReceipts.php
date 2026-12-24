<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddLearnerCreationReceipts extends Migration {
 public function up():void{$this->db->query("CREATE TABLE learner_creation_locks (tenant_id BIGINT UNSIGNED PRIMARY KEY,FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE) ENGINE=InnoDB");$this->db->query("CREATE TABLE learner_creation_receipts (tenant_id BIGINT UNSIGNED NOT NULL,actor_user_id BIGINT UNSIGNED NOT NULL,request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,student_id BIGINT UNSIGNED NULL,created_user_id BIGINT UNSIGNED NULL,request_verifier VARCHAR(255) NOT NULL,created_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,actor_user_id,request_key),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(student_id) REFERENCES student_profiles(id) ON DELETE SET NULL,FOREIGN KEY(created_user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");}
 public function down():void{$this->db->query('DROP TABLE learner_creation_receipts');$this->db->query('DROP TABLE learner_creation_locks');}
}
