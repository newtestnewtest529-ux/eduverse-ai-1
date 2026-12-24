<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAchievements extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 60],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255],
            'criteria' => ['type' => 'JSON'],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('achievement_definitions');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'achievement_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'awarded_at' => ['type' => 'DATETIME'],
            'certificate_document_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'achievement_id', 'student_id']);
        $this->forge->addKey(['tenant_id', 'student_id', 'awarded_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('achievement_id', 'achievement_definitions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('certificate_document_id', 'issued_documents', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('student_achievements');
    }

    public function down(): void
    {
        $this->forge->dropTable('student_achievements', true);
        $this->forge->dropTable('achievement_definitions', true);
    }
}
