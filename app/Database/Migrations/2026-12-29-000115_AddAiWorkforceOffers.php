<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddAiWorkforceOffers extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE ai_workforce_offers (
            offer_key VARCHAR(40) PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0,
            monthly_price_paise INT UNSIGNED NULL, revision INT UNSIGNED NOT NULL DEFAULT 1,
            updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL,
            FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE ai_workforce_workspace_offers (
            tenant_id BIGINT UNSIGNED NOT NULL, offer_key VARCHAR(40) NOT NULL,
            enabled TINYINT NOT NULL DEFAULT 0, expires_at DATETIME NULL, reason VARCHAR(500) NOT NULL,
            revision INT UNSIGNED NOT NULL DEFAULT 1, updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY(tenant_id,offer_key),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(offer_key) REFERENCES ai_workforce_offers(offer_key),
            FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB");
        // Preserve the existing companion behaviour. New admissions grants are opt-in per tenant.
        foreach (['ai_companion','admissions_assistant','study_planner','teacher_brief','parent_digest','voice_tutor','support_assistant','marketing_assistant','finance_assistant','administration_assistant'] as $key) {
            $this->db->table('ai_workforce_offers')->insert([
                'offer_key'=>$key,'enabled'=>in_array($key,['ai_companion','admissions_assistant'],true)?1:0,
                'updated_at'=>gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_workspace_offers');
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_offers');
    }
}
