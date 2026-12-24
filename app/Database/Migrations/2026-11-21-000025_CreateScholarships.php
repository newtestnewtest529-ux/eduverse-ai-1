<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateScholarships extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 60],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'award_type' => ['type' => 'VARCHAR', 'constraint' => 20],
            'award_value' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'INR'],
            'starts_on' => ['type' => 'DATE'],
            'ends_on' => ['type' => 'DATE', 'null' => true],
            'eligibility_rules' => ['type' => 'JSON', 'null' => true],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('scholarship_programs');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'program_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'approved_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'approved'],
            'approved_at' => ['type' => 'DATETIME'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'program_id', 'student_id']);
        $this->forge->addKey(['tenant_id', 'student_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('program_id', 'scholarship_programs', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('approved_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('scholarship_awards');
    }

    public function down(): void
    {
        $this->forge->dropTable('scholarship_awards', true);
        $this->forge->dropTable('scholarship_programs', true);
    }
}
