<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class AddWorkspaceAccessRevision extends Migration
{
    public function up():void { $this->db->query('ALTER TABLE tenants ADD access_revision INT UNSIGNED NOT NULL DEFAULT 1'); }
    public function down():void { $this->db->query('ALTER TABLE tenants DROP COLUMN access_revision'); }
}
