<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateFeePlans extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE fee_plans (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(140) NOT NULL, currency CHAR(3) NOT NULL, installments JSON NOT NULL,
            revision INT UNSIGNED NOT NULL DEFAULT 1, archived TINYINT NOT NULL DEFAULT 0,
            created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            INDEX(tenant_id,archived,id), FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE fee_plan_assignments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            plan_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL,
            plan_revision INT UNSIGNED NOT NULL, start_on DATE NOT NULL, issued_on DATE NOT NULL,
            snapshot JSON NOT NULL, request_key VARCHAR(64) NOT NULL, request_hash CHAR(64) NOT NULL,
            created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            UNIQUE(tenant_id,request_key), UNIQUE(tenant_id,plan_id,student_id,start_on),
            INDEX(tenant_id,student_id,id), FOREIGN KEY(plan_id) REFERENCES fee_plans(id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(student_id) REFERENCES student_profiles(id)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE fee_plan_installments (
            assignment_id BIGINT UNSIGNED NOT NULL, position SMALLINT UNSIGNED NOT NULL,
            tenant_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY(assignment_id,position), UNIQUE(invoice_id),
            FOREIGN KEY(assignment_id) REFERENCES fee_plan_assignments(id) ON DELETE CASCADE,
            FOREIGN KEY(invoice_id) REFERENCES fee_invoices(id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    public function down(): void
    {
        foreach(['fee_plan_installments','fee_plan_assignments','fee_plans'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);
    }
}
