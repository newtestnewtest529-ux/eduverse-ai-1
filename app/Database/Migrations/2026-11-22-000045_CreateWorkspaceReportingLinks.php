<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateWorkspaceReportingLinks extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'BIGINT', 'unsigned' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id,
            'code_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at' => ['type' => 'DATETIME'], 'used_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code_hash');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('workspace_reporting_invites');

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'viewer_tenant_id' => $id, 'sharing_tenant_id' => $id,
            'linked_at' => ['type' => 'DATETIME'], 'revoked_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['viewer_tenant_id', 'sharing_tenant_id']);
        $this->forge->addForeignKey('viewer_tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('sharing_tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('workspace_reporting_links');
    }

    public function down(): void
    {
        $this->forge->dropTable('workspace_reporting_links', true);
        $this->forge->dropTable('workspace_reporting_invites', true);
    }
}
