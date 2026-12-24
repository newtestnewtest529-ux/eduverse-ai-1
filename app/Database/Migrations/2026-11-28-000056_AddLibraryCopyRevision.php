<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddLibraryCopyRevision extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('library_copies', ['revision' => ['type' => 'INT', 'unsigned' => true, 'default' => 1]]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('library_copies', 'revision');
    }
}
