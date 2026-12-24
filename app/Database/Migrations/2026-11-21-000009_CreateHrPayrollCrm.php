<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateHrPayrollCrm extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('departments');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'staff_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'department_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'employment_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'joined_on' => ['type' => 'DATE'],
            'left_on' => ['type' => 'DATE', 'null' => true],
            'annual_salary' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'currency' => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'INR'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'department_id', 'left_on']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('staff_id', 'staff_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('department_id', 'departments', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('employment_records');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'period_start' => ['type' => 'DATE'],
            'period_end' => ['type' => 'DATE'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'draft'],
            'processed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'period_start', 'period_end']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('payroll_runs');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'payroll_run_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'staff_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'gross_amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'deductions' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'net_amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'payroll_run_id', 'staff_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('payroll_run_id', 'payroll_runs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('staff_id', 'staff_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('payroll_items');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'email' => ['type' => 'VARCHAR', 'constraint' => 254, 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'organization' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'lead'],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'status', 'created_at']);
        $this->forge->addKey(['tenant_id', 'email']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('crm_contacts');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'contact_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'owner_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'activity_type' => ['type' => 'VARCHAR', 'constraint' => 32],
            'subject' => ['type' => 'VARCHAR', 'constraint' => 180],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'follow_up_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'contact_id', 'follow_up_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('contact_id', 'crm_contacts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('owner_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('crm_activities');
    }

    public function down(): void
    {
        foreach (['crm_activities', 'crm_contacts', 'payroll_items', 'payroll_runs', 'employment_records', 'departments'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
