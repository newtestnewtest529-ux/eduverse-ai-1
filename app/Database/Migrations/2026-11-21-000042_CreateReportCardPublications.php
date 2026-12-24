<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateReportCardPublications extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'version_number' => ['type' => 'INT', 'unsigned' => true],
            'reference' => ['type' => 'VARCHAR', 'constraint' => 35],
            'report_payload' => ['type' => 'JSON'],
            'comments' => ['type' => 'TEXT', 'null' => true],
            'published_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'published_at' => ['type' => 'DATETIME'],
            'withdrawn_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'withdrawn_at' => ['type' => 'DATETIME', 'null' => true],
            'withdrawal_reason' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'student_id', 'academic_year_id', 'version_number']);
        $this->forge->addUniqueKey('reference');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('published_by_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('withdrawn_by_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('report_card_publications');
        $this->db->query('ALTER TABLE report_card_publications
            ADD active_slot TINYINT GENERATED ALWAYS AS (IF(withdrawn_at IS NULL, 1, NULL)) STORED,
            ADD UNIQUE KEY report_card_one_active (tenant_id, student_id, academic_year_id, active_slot)');
    }

    public function down(): void
    {
        if ($this->db->table('report_card_publications')->countAllResults()) {
            throw new \RuntimeException('Preserve report-card publication history before rolling back.');
        }
        $this->forge->dropTable('report_card_publications', true);
    }
}
