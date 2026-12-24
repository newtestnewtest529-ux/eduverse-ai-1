<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateTenantModuleAccess extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'plan' => ['type' => 'VARCHAR', 'constraint' => 24],
            'addons' => ['type' => 'TEXT'],
            'expires_at' => ['type' => 'DATETIME', 'null' => true],
            'revision' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('tenant_id', true);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tenant_module_access');
        $this->db->query("INSERT INTO tenant_module_access (tenant_id,plan,addons,revision,updated_at) SELECT id,'legacy_all','[]',1,UTC_TIMESTAMP() FROM tenants");
    }

    public function down(): void { $this->forge->dropTable('tenant_module_access'); }
}
