<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddAiWorkforceTestBilling extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE ai_workforce_test_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL, created_by BIGINT UNSIGNED NULL,
            offer_key VARCHAR(40) NOT NULL, offer_revision INT UNSIGNED NOT NULL,
            amount_paise INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'INR',
            request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            reference_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            link_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
            checkout_url VARCHAR(255) NULL,
            payment_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
            status ENUM('creating','uncertain','pending','paid','expired','cancelled') NOT NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, paid_at DATETIME NULL,
            UNIQUE KEY tenant_request (tenant_id,request_key), UNIQUE KEY (reference_id),
            UNIQUE KEY (link_id), UNIQUE KEY (payment_id), KEY tenant_status (tenant_id,status),
            FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (offer_key) REFERENCES ai_workforce_offers(offer_key)
        ) ENGINE=InnoDB");
        $this->db->query("CREATE TABLE ai_workforce_test_events (
            event_id VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
            body_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL, received_at DATETIME NOT NULL,
            FOREIGN KEY (order_id) REFERENCES ai_workforce_test_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_test_events');
        $this->db->query('DROP TABLE IF EXISTS ai_workforce_test_orders');
    }
}
