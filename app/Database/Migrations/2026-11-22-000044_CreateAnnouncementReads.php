<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAnnouncementReads extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'announcement_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'read_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['tenant_id', 'announcement_id', 'user_id'], true);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('announcement_id', 'announcements', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('announcement_reads');
    }

    public function down(): void
    {
        $this->forge->dropTable('announcement_reads', true);
    }
}
