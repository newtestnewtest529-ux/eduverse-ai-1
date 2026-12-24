<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePreferencesAndHolidays extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'channel' => ['type' => 'VARCHAR', 'constraint' => 20],
            'notification_type' => ['type' => 'VARCHAR', 'constraint' => 80],
            'enabled' => ['type' => 'BOOLEAN', 'default' => true],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'user_id', 'channel', 'notification_type']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notification_preferences');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'starts_on' => ['type' => 'DATE'],
            'ends_on' => ['type' => 'DATE'],
            'is_instructional' => ['type' => 'BOOLEAN', 'default' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'academic_year_id', 'starts_on', 'ends_on']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('academic_calendar_periods');
    }

    public function down(): void
    {
        $this->forge->dropTable('academic_calendar_periods', true);
        $this->forge->dropTable('notification_preferences', true);
    }
}
