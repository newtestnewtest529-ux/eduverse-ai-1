<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateFeeManagement extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('fee_categories');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'category_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'INR'],
            'due_on' => ['type' => 'DATE'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'academic_year_id', 'due_on']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'fee_categories', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('fee_structures');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'invoice_number' => ['type' => 'VARCHAR', 'constraint' => 48],
            'issued_on' => ['type' => 'DATE'],
            'due_on' => ['type' => 'DATE'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'invoice_number']);
        $this->forge->addKey(['tenant_id', 'student_id', 'status', 'due_on']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('fee_invoices');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'invoice_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'fee_structure_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'description' => ['type' => 'VARCHAR', 'constraint' => 180],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('invoice_id', 'fee_invoices', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('fee_structure_id', 'fee_structures', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('fee_invoice_items');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'invoice_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 32],
            'provider_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending'],
            'paid_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'invoice_id', 'status']);
        $this->forge->addUniqueKey(['tenant_id', 'provider', 'provider_reference']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('invoice_id', 'fee_invoices', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('fee_payments');
    }

    public function down(): void
    {
        foreach (['fee_payments', 'fee_invoice_items', 'fee_invoices', 'fee_structures', 'fee_categories'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
