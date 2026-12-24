<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateScheduling extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'section_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'subject_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'staff_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'weekday' => ['type' => 'TINYINT', 'unsigned' => true],
            'starts_at' => ['type' => 'TIME'],
            'ends_at' => ['type' => 'TIME'],
            'room' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'academic_year_id', 'section_id', 'weekday']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('section_id', 'sections', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('staff_id', 'staff_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('timetable_slots');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'description' => ['type' => 'TEXT', 'null' => true],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 32],
            'starts_at' => ['type' => 'DATETIME'],
            'ends_at' => ['type' => 'DATETIME'],
            'audience' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'tenant'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'starts_at', 'ends_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('calendar_events');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'event_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'attendance_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'invited'],
            'responded_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'event_id', 'user_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('event_id', 'calendar_events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('calendar_attendees');
    }

    public function down(): void
    {
        foreach (['calendar_attendees', 'calendar_events', 'timetable_slots'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
