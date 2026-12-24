<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddPracticeHistory extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE learner_practice_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL,
            request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            source_version CHAR(64) NOT NULL, answers_json TEXT NOT NULL,
            snapshot_json MEDIUMTEXT NOT NULL, result_json MEDIUMTEXT NOT NULL,
            correct_count TINYINT UNSIGNED NOT NULL, total TINYINT UNSIGNED NOT NULL,
            deleted TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
            UNIQUE KEY practice_request(tenant_id,user_id,request_key),
            KEY practice_list(tenant_id,user_id,deleted,created_at,id),
            KEY practice_lesson(tenant_id,user_id,lesson_id,deleted),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    public function down(): void { $this->db->query('DROP TABLE learner_practice_attempts'); }
}
