<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddReminderLeadTime extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('notification_preferences', [
            'lead_minutes' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('notification_preferences', 'lead_minutes');
    }
}
