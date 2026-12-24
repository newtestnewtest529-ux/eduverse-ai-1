<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCourseEnrollments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'course_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'enrolled_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['tenant_id', 'course_id', 'student_id'], true);
        $this->forge->addKey(['tenant_id', 'student_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('course_enrollments');
        $this->forge->addColumn('courses', [
            'instructor_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
        ]);
        $this->db->query('ALTER TABLE courses ADD CONSTRAINT course_instructor_fk FOREIGN KEY (instructor_user_id) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        $this->forge->dropForeignKey('courses', 'course_instructor_fk');
        $this->forge->dropColumn('courses', 'instructor_user_id');
        $this->forge->dropTable('course_enrollments', true);
    }
}
