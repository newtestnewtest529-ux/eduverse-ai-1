<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class StudentProvisioner
{
    public function __construct(private BaseConnection $db)
    {
    }

    /** Call inside the transaction that owns the student creation workflow. */
    public function create(int $tenant, array $data, string $status = 'active'): array
    {
        $now = date('Y-m-d H:i:s');
        $this->insert('users', [
            'tenant_id' => $tenant, 'email' => strtolower($data['email']),
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'display_name' => $data['display_name'], 'status' => $status,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $user = (int) $this->db->insertID();
        $this->insert('tenant_memberships', [
            'tenant_id' => $tenant, 'user_id' => $user, 'role' => 'student', 'created_at' => $now,
        ]);
        $this->insert('student_profiles', [
            'tenant_id' => $tenant, 'user_id' => $user, 'student_number' => $data['student_number'],
            'date_of_birth' => ($data['date_of_birth'] ?? '') ?: null, 'created_at' => $now,
        ]);
        return ['id' => (int) $this->db->insertID(), 'user_id' => $user];
    }

    private function insert(string $table, array $row): void
    {
        if (!$this->db->table($table)->insert($row)) {
            $error = $this->db->error();
            throw new RuntimeException('Student record could not be created.', (int) $error['code']);
        }
    }
}
