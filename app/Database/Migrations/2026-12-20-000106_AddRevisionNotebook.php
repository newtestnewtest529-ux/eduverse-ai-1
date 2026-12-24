<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddRevisionNotebook extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE learner_notebook (
            tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL,
            note_text TEXT NOT NULL, review_state VARCHAR(12) NOT NULL DEFAULT 'review', review_on DATE NULL,
            source_version CHAR(64) NOT NULL DEFAULT '', deleted TINYINT NOT NULL DEFAULT 0,
            revision INT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY(tenant_id,user_id,lesson_id), KEY notebook_list(tenant_id,user_id,deleted,updated_at),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    public function down(): void { $this->db->query('DROP TABLE learner_notebook'); }
}
