<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePlatformEvents extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'event_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'aggregate_type' => ['type' => 'VARCHAR', 'constraint' => 80],
            'aggregate_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'payload' => ['type' => 'JSON'],
            'occurred_at' => ['type' => 'DATETIME'],
            'published_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'published_at', 'occurred_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('outbox_events');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'queue' => ['type' => 'VARCHAR', 'constraint' => 80],
            'job_type' => ['type' => 'VARCHAR', 'constraint' => 120],
            'payload' => ['type' => 'JSON'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'queued'],
            'attempts' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'available_at' => ['type' => 'DATETIME'],
            'reserved_at' => ['type' => 'DATETIME', 'null' => true],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'last_error' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['queue', 'status', 'available_at']);
        $this->forge->createTable('job_records');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40],
            'event_id' => ['type' => 'VARCHAR', 'constraint' => 160],
            'received_at' => ['type' => 'DATETIME'],
            'processed_at' => ['type' => 'DATETIME', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'received'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['provider', 'event_id']);
        $this->forge->addKey(['tenant_id', 'status', 'received_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('webhook_events');
    }

    public function down(): void
    {
        foreach (['webhook_events', 'job_records', 'outbox_events'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
