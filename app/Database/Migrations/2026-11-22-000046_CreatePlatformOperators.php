<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePlatformOperators extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('tenants', [
            'access_status' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'active'],
        ]);
        $this->forge->addField([
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'granted_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('platform_operators');
    }

    public function down(): void
    {
        $this->forge->dropTable('platform_operators', true);
        $this->forge->dropColumn('tenants', 'access_status');
    }
}
