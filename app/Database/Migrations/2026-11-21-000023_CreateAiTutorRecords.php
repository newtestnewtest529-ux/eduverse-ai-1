<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAiTutorRecords extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'context_type' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'context_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'user_id', 'updated_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ai_conversations');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'conversation_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'role' => ['type' => 'VARCHAR', 'constraint' => 20],
            'content' => ['type' => 'LONGTEXT'],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'model' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'input_tokens' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'output_tokens' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'conversation_id', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('conversation_id', 'ai_conversations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ai_messages');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'purpose' => ['type' => 'VARCHAR', 'constraint' => 48],
            'policy_version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'granted_at' => ['type' => 'DATETIME'],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'user_id', 'purpose', 'revoked_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('ai_consents');
    }

    public function down(): void
    {
        foreach (['ai_consents', 'ai_messages', 'ai_conversations'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
