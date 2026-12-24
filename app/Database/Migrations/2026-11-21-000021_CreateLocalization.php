<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLocalization extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'locale' => ['type' => 'VARCHAR', 'constraint' => 16],
            'is_default' => ['type' => 'BOOLEAN', 'default' => false],
            'is_enabled' => ['type' => 'BOOLEAN', 'default' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'locale']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tenant_locales');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'locale' => ['type' => 'VARCHAR', 'constraint' => 16],
            'catalog_key' => ['type' => 'VARCHAR', 'constraint' => 180],
            'translation' => ['type' => 'TEXT'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'locale', 'catalog_key']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tenant_translations');
    }

    public function down(): void
    {
        $this->forge->dropTable('tenant_translations', true);
        $this->forge->dropTable('tenant_locales', true);
    }
}
