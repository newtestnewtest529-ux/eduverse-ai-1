<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddInvoiceCreationReceipts extends Migration {
 public function up():void{$this->db->query("CREATE TABLE invoice_creation_receipts (tenant_id BIGINT UNSIGNED NOT NULL,actor_user_id BIGINT UNSIGNED NOT NULL,request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,request_hash CHAR(64) NOT NULL,invoice_id BIGINT UNSIGNED NULL,invoice_number VARCHAR(40) NOT NULL,total DECIMAL(12,2) NOT NULL,PRIMARY KEY(tenant_id,actor_user_id,request_key),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(invoice_id) REFERENCES fee_invoices(id) ON DELETE SET NULL) ENGINE=InnoDB");}
 public function down():void{$this->db->query('DROP TABLE invoice_creation_receipts');}
}
