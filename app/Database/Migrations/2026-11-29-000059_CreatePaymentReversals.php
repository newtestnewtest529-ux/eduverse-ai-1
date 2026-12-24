<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePaymentReversals extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'payment_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'actor_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 1000],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('payment_id');
        $this->forge->addKey(['tenant_id', 'id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('payment_id', 'fee_payments', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('fee_payment_reversals');
    }

    public function down(): void
    {
        $this->forge->dropTable('fee_payment_reversals');
    }
}
