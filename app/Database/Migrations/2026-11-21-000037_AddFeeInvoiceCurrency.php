<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddFeeInvoiceCurrency extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('fee_invoices', [
            'currency' => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'INR'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('fee_invoices', 'currency');
    }
}
