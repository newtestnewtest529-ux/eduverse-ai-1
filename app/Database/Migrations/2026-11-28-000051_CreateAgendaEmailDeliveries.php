<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAgendaEmailDeliveries extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 24],
            'event_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'event_at' => ['type' => 'DATETIME'],
            'claimed_at' => ['type' => 'DATETIME'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 16],
        ]);
        $this->forge->addKey(['tenant_id', 'user_id', 'kind', 'event_id', 'event_at'], true);
        $this->forge->addKey('claimed_at');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('agenda_email_deliveries');
    }

    public function down(): void
    {
        $this->forge->dropTable('agenda_email_deliveries', true);
    }
}
