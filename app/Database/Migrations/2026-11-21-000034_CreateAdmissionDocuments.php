<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAdmissionDocuments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'application_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'document_type' => ['type' => 'VARCHAR', 'constraint' => 30],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'size_bytes' => ['type' => 'INT', 'unsigned' => true],
            'checksum_sha256' => ['type' => 'CHAR', 'constraint' => 64],
            'contents' => ['type' => 'MEDIUMBLOB'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'application_id', 'checksum_sha256']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('application_id', 'admission_applications', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('admission_documents');
    }

    public function down(): void
    {
        $this->forge->dropTable('admission_documents', true);
    }
}
