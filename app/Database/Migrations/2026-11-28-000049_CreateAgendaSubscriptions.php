<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAgendaSubscriptions extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['tenant_id', 'user_id'], true);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('agenda_subscriptions');
    }

    public function down(): void
    {
        $this->forge->dropTable('agenda_subscriptions', true);
    }
}
