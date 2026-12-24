<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLiveClasses extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'section_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'host_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 32],
            'provider_meeting_id' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'join_url' => ['type' => 'VARCHAR', 'constraint' => 1024, 'null' => true],
            'starts_at' => ['type' => 'DATETIME'],
            'ends_at' => ['type' => 'DATETIME'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'scheduled'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'section_id', 'starts_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('section_id', 'sections', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('host_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('live_classes');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'live_class_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'joined_at' => ['type' => 'DATETIME', 'null' => true],
            'left_at' => ['type' => 'DATETIME', 'null' => true],
            'attendance_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'registered'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'live_class_id', 'student_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('live_class_id', 'live_classes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('live_class_attendance');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'live_class_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'file_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'recording_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'processing'],
            'available_until' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'live_class_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('live_class_id', 'live_classes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('file_id', 'stored_files', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('live_class_recordings');
    }

    public function down(): void
    {
        foreach (['live_class_recordings', 'live_class_attendance', 'live_classes'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
