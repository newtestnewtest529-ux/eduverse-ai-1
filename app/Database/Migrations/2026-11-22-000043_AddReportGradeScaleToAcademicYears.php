<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddReportGradeScaleToAcademicYears extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('academic_years', [
            'report_grade_bands' => ['type' => 'JSON', 'null' => true],
            'report_grade_revision' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
    }

    public function down(): void
    {
        if ($this->db->table('academic_years')->where('report_grade_revision >', 0)->countAllResults()) {
            throw new \RuntimeException('Preserve academic-year grading scales before rolling back.');
        }
        $this->forge->dropColumn('academic_years', ['report_grade_bands', 'report_grade_revision']);
    }
}
