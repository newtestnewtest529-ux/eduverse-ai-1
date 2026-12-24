<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCourseDelivery extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'course_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'course_id', 'position']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('course_modules');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'module_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'content_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'content' => ['type' => 'LONGTEXT', 'null' => true],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true],
            'published_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'module_id', 'position']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('module_id', 'course_modules', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lessons');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'lesson_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'progress_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'student_id', 'lesson_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lesson_progress');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'section_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'subject_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'starts_at' => ['type' => 'DATETIME'],
            'ends_at' => ['type' => 'DATETIME'],
            'room' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'starts_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('section_id', 'sections', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('class_sessions');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'session_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 16],
            'marked_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'marked_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'session_id', 'student_id']);
        $this->forge->addKey(['tenant_id', 'student_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('session_id', 'class_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('marked_by_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('attendance_records');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'section_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'subject_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'instructions' => ['type' => 'TEXT', 'null' => true],
            'due_at' => ['type' => 'DATETIME'],
            'max_score' => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'section_id', 'due_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('section_id', 'sections', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('created_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('assignments');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'assignment_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'submission_text' => ['type' => 'LONGTEXT', 'null' => true],
            'submitted_at' => ['type' => 'DATETIME', 'null' => true],
            'score' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'feedback' => ['type' => 'TEXT', 'null' => true],
            'graded_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'assignment_id', 'student_id']);
        $this->forge->addKey(['tenant_id', 'student_id', 'submitted_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('assignment_id', 'assignments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('assignment_submissions');
    }

    public function down(): void
    {
        foreach (['assignment_submissions', 'assignments', 'attendance_records', 'class_sessions', 'lesson_progress', 'lessons', 'course_modules'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
