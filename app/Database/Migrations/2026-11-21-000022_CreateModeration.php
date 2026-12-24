<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateModeration extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'reporter_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'content_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'content_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 80],
            'details' => ['type' => 'TEXT', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'status', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reporter_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('moderation_reports');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'report_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'reviewer_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 32],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'report_id', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('report_id', 'moderation_reports', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reviewer_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('moderation_actions');
    }

    public function down(): void
    {
        $this->forge->dropTable('moderation_actions', true);
        $this->forge->dropTable('moderation_reports', true);
    }
}
