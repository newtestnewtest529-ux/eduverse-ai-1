<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLibrary extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'isbn' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 220],
            'author' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'publisher' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'category' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'title']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('library_books');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'book_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'barcode' => ['type' => 'VARCHAR', 'constraint' => 80],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'available'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'barcode']);
        $this->forge->addKey(['tenant_id', 'book_id', 'status']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('book_id', 'library_books', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('library_copies');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'copy_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'borrower_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'issued_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'issued_at' => ['type' => 'DATETIME'],
            'due_at' => ['type' => 'DATETIME'],
            'returned_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'borrower_user_id', 'returned_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('copy_id', 'library_copies', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('borrower_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('issued_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('library_loans');
    }

    public function down(): void
    {
        foreach (['library_loans', 'library_copies', 'library_books'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
