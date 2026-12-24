<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddSessionTimeZone extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('class_sessions', [
            'schedule_timezone' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'starts_at_utc' => ['type' => 'DATETIME', 'null' => true],
            'ends_at_utc' => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('class_sessions', ['schedule_timezone', 'starts_at_utc', 'ends_at_utc']);
    }
}
