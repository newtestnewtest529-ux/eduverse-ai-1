<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class LinkAdmissionEnrollment extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('admission_applications', [
            'enrollment_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
        ]);
        $this->db->query('ALTER TABLE admission_applications ADD CONSTRAINT admission_enrollment_fk FOREIGN KEY (enrollment_id) REFERENCES enrollments (id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        $this->forge->dropForeignKey('admission_applications', 'admission_enrollment_fk');
        $this->forge->dropColumn('admission_applications', 'enrollment_id');
    }
}
