<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateBrandingAndTemplates extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'logo_file_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'primary_color' => ['type' => 'CHAR', 'constraint' => 7, 'default' => '#6958DF'],
            'secondary_color' => ['type' => 'CHAR', 'constraint' => 7, 'default' => '#292A4D'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('tenant_id');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('logo_file_id', 'stored_files', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tenant_branding');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'template_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'channel' => ['type' => 'VARCHAR', 'constraint' => 20],
            'locale' => ['type' => 'VARCHAR', 'constraint' => 16],
            'subject' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'body' => ['type' => 'LONGTEXT'],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'template_key', 'channel', 'locale']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notification_templates');
    }

    public function down(): void
    {
        $this->forge->dropTable('notification_templates', true);
        $this->forge->dropTable('tenant_branding', true);
    }
}
