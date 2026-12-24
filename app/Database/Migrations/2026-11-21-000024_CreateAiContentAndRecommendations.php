<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAiContentAndRecommendations extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'requested_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'content_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'input_context' => ['type' => 'JSON'],
            'generated_content' => ['type' => 'LONGTEXT'],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40],
            'model' => ['type' => 'VARCHAR', 'constraint' => 80],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending_review'],
            'reviewed_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'status', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('requested_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('reviewed_by_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('ai_content_drafts');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'recommendation_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'target_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'target_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'reason' => ['type' => 'TEXT'],
            'confidence' => ['type' => 'DECIMAL', 'constraint' => '5,4', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
            'created_at' => ['type' => 'DATETIME'],
            'expires_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'student_id', 'status', 'expires_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('learning_recommendations');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'feature' => ['type' => 'VARCHAR', 'constraint' => 80],
            'period_start' => ['type' => 'DATE'],
            'period_end' => ['type' => 'DATE'],
            'risk_band' => ['type' => 'VARCHAR', 'constraint' => 20],
            'explanation' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'student_id', 'feature', 'period_start', 'period_end']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('student_analytics');
    }

    public function down(): void
    {
        foreach (['student_analytics', 'learning_recommendations', 'ai_content_drafts'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
