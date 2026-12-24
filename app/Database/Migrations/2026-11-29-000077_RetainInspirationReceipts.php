<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class RetainInspirationReceipts extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE inspiration_receipts(tenant_id BIGINT UNSIGNED NOT NULL,request_key VARCHAR(64) NOT NULL,request_hash CHAR(64) NOT NULL,post_id BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL,PRIMARY KEY(tenant_id,request_key),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(post_id) REFERENCES inspiration_posts(id) ON DELETE SET NULL) ENGINE=InnoDB');
        $this->db->query('INSERT INTO inspiration_receipts(tenant_id,request_key,request_hash,post_id,created_at) SELECT tenant_id,request_key,request_hash,id,updated_at FROM inspiration_posts');
    }
    public function down(): void {$this->db->query('DROP TABLE IF EXISTS inspiration_receipts');}
}
