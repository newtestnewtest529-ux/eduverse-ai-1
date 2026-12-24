<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateExaminations extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'subject_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'prompt' => ['type' => 'TEXT'],
            'question_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'difficulty' => ['type' => 'VARCHAR', 'constraint' => 16],
            'options' => ['type' => 'JSON', 'null' => true],
            'answer_key' => ['type' => 'JSON', 'null' => true],
            'marks' => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'subject_id', 'difficulty']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('created_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('question_bank');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'section_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'subject_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'starts_at' => ['type' => 'DATETIME'],
            'ends_at' => ['type' => 'DATETIME'],
            'duration_minutes' => ['type' => 'SMALLINT', 'unsigned' => true],
            'negative_marking' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'draft'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'section_id', 'starts_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('section_id', 'sections', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('online_exams');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'exam_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'question_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'exam_id', 'question_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('exam_id', 'online_exams', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('question_id', 'question_bank', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('exam_questions');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'exam_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'started_at' => ['type' => 'DATETIME'],
            'submitted_at' => ['type' => 'DATETIME', 'null' => true],
            'score' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'in_progress'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'exam_id', 'student_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('exam_id', 'online_exams', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('exam_attempts');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'attempt_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'question_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'response' => ['type' => 'JSON', 'null' => true],
            'awarded_marks' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'feedback' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'attempt_id', 'question_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('attempt_id', 'exam_attempts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('question_id', 'question_bank', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('exam_responses');
    }

    public function down(): void
    {
        foreach (['exam_responses', 'exam_attempts', 'exam_questions', 'online_exams', 'question_bank'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
