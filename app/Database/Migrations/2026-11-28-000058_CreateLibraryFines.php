<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLibraryFines extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'loan_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'invoice_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'daily_rate' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'cap_amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'grace_days' => ['type' => 'INT', 'unsigned' => true],
            'overdue_days' => ['type' => 'INT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME'],
            'waived_at' => ['type' => 'DATETIME', 'null' => true],
            'waiver_reason' => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('loan_id');
        $this->forge->addUniqueKey('invoice_id');
        $this->forge->addKey(['tenant_id', 'id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('loan_id', 'library_loans', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('invoice_id', 'fee_invoices', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('library_fines');
    }

    public function down(): void
    {
        $this->forge->dropTable('library_fines');
    }
}
