<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAdmissions extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'application_number' => ['type' => 'VARCHAR', 'constraint' => 60],
            'applicant_name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'applicant_email' => ['type' => 'VARCHAR', 'constraint' => 254],
            'date_of_birth' => ['type' => 'DATE', 'null' => true],
            'requested_grade' => ['type' => 'VARCHAR', 'constraint' => 40],
            'academic_year_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'submitted'],
            'submitted_at' => ['type' => 'DATETIME'],
            'reviewed_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'application_number']);
        $this->forge->addKey(['tenant_id', 'status', 'submitted_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('academic_year_id', 'academic_years', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('reviewed_by_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('admission_applications');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'application_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'guardian_name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'relationship' => ['type' => 'VARCHAR', 'constraint' => 40],
            'email' => ['type' => 'VARCHAR', 'constraint' => 254, 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'application_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('application_id', 'admission_applications', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('admission_guardians');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'application_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'actor_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'null' => true],
            'to_status' => ['type' => 'VARCHAR', 'constraint' => 24],
            'note' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'application_id', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('application_id', 'admission_applications', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('admission_status_history');
    }

    public function down(): void
    {
        foreach (['admission_status_history', 'admission_guardians', 'admission_applications'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
