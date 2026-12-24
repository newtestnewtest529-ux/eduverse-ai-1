<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCommunity extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'visibility' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'tenant'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('community_groups');

        $this->forge->addField([
            'group_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'joined_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey(['group_id', 'user_id']);
        $this->forge->addKey(['tenant_id', 'user_id']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('group_id', 'community_groups', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('community_members');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'group_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'author_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 180],
            'body' => ['type' => 'TEXT'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'group_id', 'status', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('group_id', 'community_groups', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('author_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('discussion_threads');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'thread_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'author_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'parent_reply_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'body' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'thread_id', 'created_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('thread_id', 'discussion_threads', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('author_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('discussion_replies');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'sender_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'recipient_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'body' => ['type' => 'TEXT'],
            'sent_at' => ['type' => 'DATETIME'],
            'read_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'recipient_user_id', 'sent_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('sender_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('recipient_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('direct_messages');
    }

    public function down(): void
    {
        foreach (['direct_messages', 'discussion_replies', 'discussion_threads', 'community_members', 'community_groups'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
