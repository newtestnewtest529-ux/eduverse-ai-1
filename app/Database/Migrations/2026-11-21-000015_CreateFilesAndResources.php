<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateFilesAndResources extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'owner_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'storage_disk' => ['type' => 'VARCHAR', 'constraint' => 40],
            'storage_key' => ['type' => 'VARCHAR', 'constraint' => 512],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type' => ['type' => 'VARCHAR', 'constraint' => 160],
            'size_bytes' => ['type' => 'BIGINT', 'unsigned' => true],
            'checksum_sha256' => ['type' => 'CHAR', 'constraint' => 64],
            'visibility' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'private'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'storage_disk', 'storage_key']);
        $this->forge->addKey(['tenant_id', 'owner_user_id', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('owner_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('stored_files');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'lesson_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'file_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'resource_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'lesson_id', 'file_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('file_id', 'stored_files', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lesson_resources');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'lesson_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'note' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'user_id', 'lesson_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lesson_bookmarks');
    }

    public function down(): void
    {
        foreach (['lesson_bookmarks', 'lesson_resources', 'stored_files'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
