<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateIntegrationsAndFileGrants extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 60],
            'display_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'configuration' => ['type' => 'JSON'],
            'secret_reference' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'disabled'],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'provider', 'display_name']);
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tenant_integrations');

        $this->forge->addField([
            'file_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'permission' => ['type' => 'VARCHAR', 'constraint' => 16],
            'granted_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'granted_at' => ['type' => 'DATETIME'],
            'expires_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey(['file_id', 'user_id', 'permission']);
        $this->forge->addKey(['tenant_id', 'user_id', 'expires_at']);
        $this->forge->addForeignKey('file_id', 'stored_files', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('granted_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('file_access_grants');
    }

    public function down(): void
    {
        $this->forge->dropTable('file_access_grants', true);
        $this->forge->dropTable('tenant_integrations', true);
    }
}
