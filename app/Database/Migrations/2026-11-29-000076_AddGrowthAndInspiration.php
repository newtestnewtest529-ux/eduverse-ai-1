<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddGrowthAndInspiration extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE tenants ADD usage_classification VARCHAR(20) NOT NULL DEFAULT 'unclassified', ADD classification_revision INT UNSIGNED NOT NULL DEFAULT 1, ADD INDEX(usage_classification)");
        $this->db->query('CREATE TABLE learner_weekly_goals(tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,week_start DATE NOT NULL,target_lessons INT UNSIGNED NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,updated_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,user_id,week_start),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->db->query('CREATE TABLE learning_reflections(tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,lesson_id BIGINT UNSIGNED NOT NULL,reflection_text TEXT NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,updated_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,user_id,lesson_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->db->query("CREATE TABLE inspiration_posts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,scope VARCHAR(20) NOT NULL,kind VARCHAR(20) NOT NULL DEFAULT 'daily_spark',title VARCHAR(180) NOT NULL,body TEXT NOT NULL,language VARCHAR(12) NOT NULL,audience VARCHAR(20) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'draft',starts_at DATETIME NOT NULL,ends_at DATETIME NOT NULL,video_contents LONGBLOB NULL,video_bytes INT UNSIGNED NOT NULL DEFAULT 0,duration_seconds INT UNSIGNED NULL,captions TEXT NOT NULL,transcript TEXT NOT NULL,rights_note VARCHAR(500) NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,created_by BIGINT UNSIGNED NOT NULL,updated_at DATETIME NOT NULL,UNIQUE(tenant_id,request_key),INDEX(scope,status,starts_at,ends_at),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
        $this->db->query('CREATE TABLE inspiration_preferences(tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,post_id BIGINT UNSIGNED NOT NULL,saved TINYINT NOT NULL DEFAULT 0,dismissed TINYINT NOT NULL DEFAULT 0,updated_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,user_id,post_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(post_id) REFERENCES inspiration_posts(id) ON DELETE CASCADE) ENGINE=InnoDB');
    }
    public function down(): void
    {
        foreach(['inspiration_preferences','inspiration_posts','learning_reflections','learner_weekly_goals'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);
        $this->db->query('ALTER TABLE tenants DROP COLUMN usage_classification,DROP COLUMN classification_revision');
    }
}
