<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateEnquiryJourney extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE enquiry_publications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            form_id BIGINT UNSIGNED NOT NULL, slug VARCHAR(80) NOT NULL, config JSON NOT NULL,
            enabled TINYINT NOT NULL DEFAULT 0, expires_at DATETIME NULL, revision INT UNSIGNED NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL, UNIQUE(tenant_id,slug), UNIQUE(tenant_id,form_id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE admission_enquiries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            publication_id BIGINT UNSIGNED NOT NULL, version_id BIGINT UNSIGNED NOT NULL,
            contact_name VARCHAR(180) NOT NULL, email VARCHAR(254) NOT NULL, phone VARCHAR(40) NULL,
            program VARCHAR(180) NOT NULL DEFAULT '', data JSON NOT NULL, consent_at DATETIME NOT NULL,
            consent_text VARCHAR(1000) NOT NULL, marketing_opt_in TINYINT NOT NULL DEFAULT 0,
            source VARCHAR(100) NOT NULL DEFAULT 'website', active_key CHAR(64) NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'new', assigned_to BIGINT UNSIGNED NULL,
            follow_up_at DATETIME NULL, application_id BIGINT UNSIGNED NULL, conversion_hash CHAR(64) NULL,
            revision INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            UNIQUE(tenant_id,active_key), UNIQUE(application_id), INDEX(tenant_id,status,follow_up_at), INDEX(tenant_id,assigned_to,id),
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY(publication_id) REFERENCES enquiry_publications(id),
            FOREIGN KEY(version_id) REFERENCES dynamic_form_versions(id),
            FOREIGN KEY(assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY(application_id) REFERENCES admission_applications(id)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE enquiry_receipts (
            publication_id BIGINT UNSIGNED NOT NULL, request_key VARCHAR(64) NOT NULL,
            enquiry_id BIGINT UNSIGNED NOT NULL, payload_hash CHAR(64) NOT NULL,
            receipt CHAR(32) NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY(publication_id,request_key),
            FOREIGN KEY(publication_id) REFERENCES enquiry_publications(id),
            FOREIGN KEY(enquiry_id) REFERENCES admission_enquiries(id)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE enquiry_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            enquiry_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NULL,
            kind VARCHAR(40) NOT NULL, note TEXT NULL, created_at DATETIME NOT NULL,
            INDEX(tenant_id,enquiry_id,id), FOREIGN KEY(enquiry_id) REFERENCES admission_enquiries(id) ON DELETE CASCADE,
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $this->db->query("ALTER TABLE admission_applications ADD required_document_types JSON NULL");
        $this->db->query("ALTER TABLE admission_documents ADD review_status VARCHAR(24) NOT NULL DEFAULT 'pending',
            ADD review_note TEXT NULL, ADD revision INT UNSIGNED NOT NULL DEFAULT 1,
            ADD reviewed_by BIGINT UNSIGNED NULL, ADD reviewed_at DATETIME NULL");
        $this->db->query("CREATE TABLE admission_document_reviews (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            application_id BIGINT UNSIGNED NOT NULL, document_id BIGINT UNSIGNED NOT NULL,
            actor_user_id BIGINT UNSIGNED NULL, status VARCHAR(24) NOT NULL,
            note TEXT NULL, original_name VARCHAR(160) NOT NULL, checksum_sha256 CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL, INDEX(tenant_id,application_id,id),
            FOREIGN KEY(application_id) REFERENCES admission_applications(id) ON DELETE CASCADE,
            FOREIGN KEY(document_id) REFERENCES admission_documents(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS admission_document_reviews');
        $this->db->query('ALTER TABLE admission_documents DROP COLUMN review_status, DROP COLUMN review_note, DROP COLUMN revision, DROP COLUMN reviewed_by, DROP COLUMN reviewed_at');
        $this->db->query('ALTER TABLE admission_applications DROP COLUMN required_document_types');
        foreach(['enquiry_events','enquiry_receipts','admission_enquiries','enquiry_publications'] as $table)$this->db->query('DROP TABLE IF EXISTS '.$table);
    }
}
