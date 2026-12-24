<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddWorkspaceCalendarAccess extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('tenants', [
            'calendar_access' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'enabled'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('tenants', 'calendar_access');
    }
}
