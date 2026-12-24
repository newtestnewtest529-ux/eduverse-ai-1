<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddGuardianFeePermission extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('student_guardians', [
            'can_view_fees' => ['type' => 'BOOLEAN', 'default' => false],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('student_guardians', 'can_view_fees');
    }
}
