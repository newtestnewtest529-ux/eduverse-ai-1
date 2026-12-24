<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddDailyStudyPlans extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE learner_study_plans (
            tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            document_json MEDIUMTEXT NOT NULL, revision INT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY(tenant_id,user_id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    public function down(): void { $this->db->query('DROP TABLE learner_study_plans'); }
}
