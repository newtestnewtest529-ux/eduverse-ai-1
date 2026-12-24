<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddPublicAdmissions extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE admission_applications ADD tracking_hash CHAR(64) NULL, ADD UNIQUE KEY admission_tracking_hash_unique (tracking_hash)');
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'is_open' => ['type' => 'BOOLEAN', 'default' => false],
        ]);
        $this->forge->addKey(['tenant_id', 'academic_year_id'], true);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('admission_intakes');

        $this->forge->addField([
            'client_key' => ['type' => 'CHAR', 'constraint' => 64],
            'window_start' => ['type' => 'BIGINT', 'unsigned' => true],
            'hits' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addKey(['client_key', 'window_start'], true);
        $this->forge->addKey('window_start');
        $this->forge->createTable('admission_request_windows');
    }

    public function down(): void
    {
        $this->forge->dropTable('admission_request_windows', true);
        $this->forge->dropTable('admission_intakes', true);
        $this->forge->dropColumn('admission_applications', 'tracking_hash');
    }
}
