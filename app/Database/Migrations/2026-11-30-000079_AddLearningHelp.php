<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddLearningHelp extends Migration
{
 public function up(): void {
  $this->db->query("CREATE TABLE learning_help_threads(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,lesson_id BIGINT UNSIGNED NOT NULL,learner_user_id BIGINT UNSIGNED NOT NULL,title VARCHAR(120) NOT NULL,status VARCHAR(24) NOT NULL DEFAULT 'waiting_teacher',revision INT UNSIGNED NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,INDEX(tenant_id,status,updated_at),INDEX(tenant_id,learner_user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,FOREIGN KEY(learner_user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
  $this->db->query("CREATE TABLE learning_help_messages(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,thread_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,author_role VARCHAR(24) NOT NULL,body TEXT NOT NULL,image_contents MEDIUMBLOB NULL,image_bytes INT UNSIGNED NOT NULL DEFAULT 0,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_at DATETIME NOT NULL,UNIQUE(tenant_id,user_id,request_key),INDEX(thread_id,id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(thread_id) REFERENCES learning_help_threads(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
  $this->db->query('CREATE TABLE learning_help_seen(tenant_id BIGINT UNSIGNED NOT NULL,thread_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,message_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(tenant_id,thread_id,user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(thread_id) REFERENCES learning_help_threads(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
 }
 public function down(): void {foreach(['learning_help_seen','learning_help_messages','learning_help_threads'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);}
}
