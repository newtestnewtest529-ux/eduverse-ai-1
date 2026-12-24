<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCertificates extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 60],
            'name' => ['type' => 'VARCHAR', 'constraint' => 140],
            'template' => ['type' => 'TEXT'],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('document_templates');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'template_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'document_number' => ['type' => 'VARCHAR', 'constraint' => 80],
            'verification_code' => ['type' => 'CHAR', 'constraint' => 64],
            'issued_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'issued_at' => ['type' => 'DATETIME'],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
            'file_key' => ['type' => 'VARCHAR', 'constraint' => 512, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'document_number']);
        $this->forge->addUniqueKey('verification_code');
        $this->forge->addKey(['tenant_id', 'student_id', 'issued_at']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('template_id', 'document_templates', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('issued_by_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('issued_documents');
    }

    public function down(): void
    {
        $this->forge->dropTable('issued_documents', true);
        $this->forge->dropTable('document_templates', true);
    }
}
