<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateBoardBackgrounds extends Migration
{
 public function up(): void {$this->db->query('CREATE TABLE digital_board_backgrounds(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,board_id BIGINT UNSIGNED NOT NULL,asset_id BIGINT UNSIGNED NOT NULL,page_number INT UNSIGNED NOT NULL,bytes INT UNSIGNED NOT NULL,contents LONGBLOB NOT NULL,UNIQUE(board_id,asset_id,page_number),INDEX(tenant_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,FOREIGN KEY(board_id) REFERENCES digital_boards(id) ON DELETE CASCADE,FOREIGN KEY(asset_id) REFERENCES learning_assets(id) ON DELETE RESTRICT) ENGINE=InnoDB');}
 public function down(): void {$this->db->query('DROP TABLE IF EXISTS digital_board_backgrounds');}
}
