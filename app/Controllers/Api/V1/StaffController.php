<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\RESTful\ResourceController;
use RuntimeException;

final class StaffController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $rows = db_connect()->table('staff_profiles p')
            ->select('p.id, p.user_id, p.staff_number, p.job_title, u.display_name, u.email')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->join('tenant_memberships m', 'm.user_id=u.id AND m.tenant_id=u.tenant_id')
            ->where(['p.tenant_id' => $identity['tenant_id'], 'u.status' => 'active', 'm.role' => 'teacher'])
            ->orderBy('u.display_name')->get()->getResultArray();
        return $this->respond(['data' => $rows]);
    }

    public function create()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'display_name' => 'required|min_length[2]|max_length[180]', 'email' => 'required|valid_email|max_length[254]',
            'staff_number' => 'required|max_length[60]', 'job_title' => 'permit_empty|max_length[100]',
            'password' => 'required|min_length[12]|max_length[72]',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if (strlen($data['password']) > 72) return $this->failValidationErrors(['password' => 'Use a password of at most 72 bytes.']);
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('The teacher record could not be saved.');
        $committed = false;
        try {
            $insert = static function (string $table, array $row) use ($db): int {
                if (!$db->table($table)->insert($row)) throw new RuntimeException('The teacher record could not be saved.', (int) $db->error()['code']);
                return (int) $db->insertID();
            };
            $now = date('Y-m-d H:i:s');
            $user = $insert('users', [
                'tenant_id' => $tenant, 'display_name' => $data['display_name'], 'email' => strtolower($data['email']),
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $insert('tenant_memberships', ['tenant_id' => $tenant, 'user_id' => $user, 'role' => 'teacher', 'created_at' => $now]);
            $profile = $insert('staff_profiles', [
                'tenant_id' => $tenant, 'user_id' => $user, 'staff_number' => $data['staff_number'],
                'job_title' => ($data['job_title'] ?? '') ?: null, 'created_at' => $now,
            ]);
            $insert('audit_logs', [
                'tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'action' => 'teacher.created',
                'entity_type' => 'staff_profile', 'entity_id' => $profile, 'created_at' => $now,
            ]);
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respondCreated(['id' => $profile, 'user_id' => $user]) : $this->failServerError('The teacher record could not be saved.');
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('That email address or staff number is already in use.', 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function manager(): ?array
    {
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
