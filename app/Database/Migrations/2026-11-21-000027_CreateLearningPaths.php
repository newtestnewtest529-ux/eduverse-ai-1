<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLearningPaths extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'description' => ['type' => 'TEXT', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'draft'],
            'created_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('learning_paths');

        $this->forge->addField([
            'path_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'course_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true],
            'is_required' => ['type' => 'BOOLEAN', 'default' => true],
        ]);
        $this->forge->addPrimaryKey(['path_id', 'course_id']);
        $this->forge->addUniqueKey(['tenant_id', 'path_id', 'position']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('path_id', 'learning_paths', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('learning_path_courses');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'path_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
            'started_at' => ['type' => 'DATETIME'],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'path_id', 'student_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('path_id', 'learning_paths', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('learning_path_enrollments');

        $this->forge->addField([
            'course_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'prerequisite_course_id' => ['type' => 'BIGINT', 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['course_id', 'prerequisite_course_id']);
        $this->forge->addKey('tenant_id');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('prerequisite_course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('course_prerequisites');
    }

    public function down(): void
    {
        foreach (['course_prerequisites', 'learning_path_enrollments', 'learning_path_courses', 'learning_paths'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
