<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\GuardianAccess;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class GuardiansController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = db_connect()->table('guardian_profiles p')->select('p.id, p.phone, u.display_name, u.email')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['p.tenant_id' => $identity['tenant_id'], 'u.status' => 'active']);
        $total = $query->countAllResults(false);
        return $this->respond([
            'data' => $query->orderBy('u.display_name')->orderBy('p.id')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total],
        ]);
    }

    public function create()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'display_name' => 'required|min_length[2]|max_length[180]', 'email' => 'required|valid_email|max_length[254]',
            'phone' => 'permit_empty|max_length[40]', 'password' => 'required|min_length[12]|max_length[72]',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if (strlen($data['password']) > 72) return $this->failValidationErrors(['password' => 'Use a password of at most 72 bytes.']);
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $tenant, $data) {
            $now = date('Y-m-d H:i:s');
            $user = $this->insert($db, 'users', [
                'tenant_id' => $tenant, 'display_name' => trim($data['display_name']), 'email' => strtolower($data['email']),
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->insert($db, 'tenant_memberships', [
                'tenant_id' => $tenant, 'user_id' => $user, 'role' => 'guardian', 'created_at' => $now,
            ]);
            $profile = $this->insert($db, 'guardian_profiles', [
                'tenant_id' => $tenant, 'user_id' => $user, 'phone' => trim($data['phone'] ?? '') ?: null, 'created_at' => $now,
            ]);
            $this->audit($db, $identity, $profile, 'guardian.created');
            return ['id' => $profile, 'user_id' => $user];
        }, 201);
    }

    public function links($guardianId)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $tenant = $identity['tenant_id'];
        if (!$this->profileExists('guardian_profiles', $tenant, $guardianId)) return $this->failNotFound('Guardian not found.');
        $rows = db_connect()->table('student_guardians g')
            ->select('p.id AS student_id, u.display_name, p.student_number, g.relationship, g.can_view_attendance, g.can_view_academics, g.can_view_fees')
            ->join('student_profiles p', 'p.id=g.student_id AND p.tenant_id=g.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['g.tenant_id' => $tenant, 'g.guardian_id' => $guardianId])->orderBy('u.display_name')->get()->getResultArray();
        return $this->respond(['data' => $rows]);
    }

    public function saveLink($guardianId, $studentId)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['relationship' => 'required|max_length[40]'])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        $flags = [];
        foreach (GuardianAccess::PERMISSIONS as $permission) {
            if (!is_bool($data[$permission] ?? null)) {
                return $this->failValidationErrors([$permission => 'Set a permission explicitly.']);
            }
            $flags[$permission] = $data[$permission];
        }
        $tenant = $identity['tenant_id'];
        if (!$this->profileExists('guardian_profiles', $tenant, $guardianId)
            || !$this->profileExists('student_profiles', $tenant, $studentId)) {
            return $this->failNotFound('Guardian or student not found.');
        }
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $tenant, $guardianId, $studentId, $data, $flags) {
            $key = ['tenant_id' => $tenant, 'guardian_id' => $guardianId, 'student_id' => $studentId];
            if (!$db->table('student_guardians')->upsert($key + ['relationship' => trim($data['relationship'])] + $flags)) {
                throw new RuntimeException('Guardian access could not be saved.');
            }
            $this->audit($db, $identity, (int) $guardianId, 'guardian.access_updated', ['student_id' => (int) $studentId] + $flags);
            return ['linked' => true];
        });
    }

    public function removeLink($guardianId, $studentId)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $guardianId, $studentId) {
            $key = ['tenant_id' => $identity['tenant_id'], 'guardian_id' => $guardianId, 'student_id' => $studentId];
            if (!$db->table('student_guardians')->where($key)->delete()) throw new RuntimeException('Guardian access could not be removed.');
            if (!$db->affectedRows()) throw new DomainException('Guardian link not found.', 404);
            $this->audit($db, $identity, (int) $guardianId, 'guardian.access_removed', ['student_id' => (int) $studentId]);
            return ['linked' => false];
        });
    }

    private function profileExists(string $table, int $tenant, $id): bool
    {
        return (bool) db_connect()->table($table)->where(['tenant_id' => $tenant, 'id' => $id])->countAllResults();
    }

    private function manager(): ?array
    {
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }

    private function audit(BaseConnection $db, array $identity, int $id, string $action, array $details = []): void
    {
        $this->insert($db, 'audit_logs', [
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'], 'action' => $action,
            'entity_type' => 'guardian_profile', 'entity_id' => $id, 'created_at' => date('Y-m-d H:i:s'),
            'metadata' => $details ? json_encode($details, JSON_THROW_ON_ERROR) : null,
        ]);
    }

    private function insert(BaseConnection $db, string $table, array $row): int
    {
        if (!$db->table($table)->insert($row)) throw new RuntimeException('Guardian data could not be saved.', (int) $db->error()['code']);
        return (int) $db->insertID();
    }

    private function transaction(BaseConnection $db, callable $operation, int $status = 200)
    {
        if (!$db->transBegin()) return $this->failServerError('The change could not be saved.');
        $committed = false;
        try {
            $result = $operation();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond($result, $status) : $this->failServerError('The change could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail(['email' => 'An account with this email already exists.'], 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
