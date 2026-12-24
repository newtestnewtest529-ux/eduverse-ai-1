<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCampusOperations extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'vehicle_identifier' => ['type' => 'VARCHAR', 'constraint' => 40],
            'capacity' => ['type' => 'SMALLINT', 'unsigned' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'vehicle_identifier']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('transport_vehicles');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'vehicle_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'position' => ['type' => 'SMALLINT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'vehicle_id', 'position']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('vehicle_id', 'transport_vehicles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('transport_routes');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'route_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'pickup_point' => ['type' => 'VARCHAR', 'constraint' => 180],
            'valid_from' => ['type' => 'DATE'],
            'valid_until' => ['type' => 'DATE', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'student_id', 'valid_from']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('route_id', 'transport_routes', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('transport_assignments');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hostels');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'hostel_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'room_number' => ['type' => 'VARCHAR', 'constraint' => 32],
            'capacity' => ['type' => 'SMALLINT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'hostel_id', 'room_number']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('hostel_id', 'hostels', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hostel_rooms');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'room_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'student_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'starts_on' => ['type' => 'DATE'],
            'ends_on' => ['type' => 'DATE', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'student_id', 'ends_on']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('room_id', 'hostel_rooms', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'student_profiles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hostel_assignments');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'sku' => ['type' => 'VARCHAR', 'constraint' => 80],
            'name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'quantity_on_hand' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'reorder_level' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'sku']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('inventory_items');
    }

    public function down(): void
    {
        foreach (['inventory_items', 'hostel_assignments', 'hostel_rooms', 'hostels', 'transport_assignments', 'transport_routes', 'transport_vehicles'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
