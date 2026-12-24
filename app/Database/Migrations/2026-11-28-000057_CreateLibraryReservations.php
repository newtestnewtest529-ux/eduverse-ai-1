<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLibraryReservations extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'book_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'borrower_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'active_slot' => ['type' => 'TINYINT', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
            'created_at' => ['type' => 'DATETIME'],
            'finished_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'book_id', 'borrower_user_id', 'active_slot']);
        $this->forge->addKey(['tenant_id', 'book_id', 'status', 'id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('book_id', 'library_books', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('borrower_user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('library_reservations');
    }

    public function down(): void
    {
        $this->forge->dropTable('library_reservations');
    }
}
