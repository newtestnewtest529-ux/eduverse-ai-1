<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddSessionScheduleRevision extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('class_sessions', [
            'schedule_revision' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('class_sessions', 'schedule_revision');
    }
}
