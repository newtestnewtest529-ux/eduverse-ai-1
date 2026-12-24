<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\SessionConflicts;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class TeachingAssignmentsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = db_connect()->table('teaching_assignments ta')
            ->select('ta.id, u.display_name AS teacher_name, p.staff_number, c.name AS class_name, s.name AS section_name, sub.name AS subject_name, y.name AS academic_year')
            ->join('staff_profiles p', 'p.id=ta.staff_id AND p.tenant_id=ta.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->join('sections s', 's.id=ta.section_id AND s.tenant_id=ta.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects sub', 'sub.id=ta.subject_id AND sub.tenant_id=ta.tenant_id')
            ->join('academic_years y', 'y.id=ta.academic_year_id AND y.tenant_id=ta.tenant_id')
            ->where('ta.tenant_id', $identity['tenant_id']);
        $total = $query->countAllResults(false);
        return $this->respond([
            'data' => $query->orderBy('u.display_name')->orderBy('ta.id')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => 25],
        ]);
    }

    public function create()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $id = 'required|is_natural_no_zero';
        if (!is_array($data) || !$this->validateData($data, ['staff_id' => $id, 'section_id' => $id, 'subject_id' => $id])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $teacher = $db->table('staff_profiles p')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->join('tenant_memberships m', 'm.user_id=u.id AND m.tenant_id=u.tenant_id')
            ->where(['p.id' => $data['staff_id'], 'p.tenant_id' => $tenant, 'u.status' => 'active', 'm.role' => 'teacher'])
            ->countAllResults();
        $section = $db->table('sections s')->select('c.academic_year_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->where(['s.id' => $data['section_id'], 's.tenant_id' => $tenant])->get()->getRowArray();
        $subject = $db->table('subjects')->where(['id' => $data['subject_id'], 'tenant_id' => $tenant])->countAllResults();
        if (!$teacher || !$section || !$subject) return $this->failNotFound('Active teacher, section, or subject not found.');
        return $this->transaction($db, $identity, function () use ($db, $tenant, $data, $section) {
            if (SessionConflicts::forTeacherAssignment($db, $tenant, $data)) {
                throw new DomainException('This teacher already has an overlapping session. Resolve the scheduling conflict before granting access.', 409);
            }
            if (!$db->table('teaching_assignments')->insert([
                'tenant_id' => $tenant, 'staff_id' => $data['staff_id'], 'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'], 'academic_year_id' => $section['academic_year_id'],
            ])) throw new RuntimeException('Assignment could not be saved.', (int) $db->error()['code']);
            return (int) $db->insertID();
        }, 'teaching.assignment_granted', 201);
    }

    public function delete($id = null)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        return $this->transaction($db, $identity, function () use ($db, $identity, $id) {
            if (!$db->table('teaching_assignments')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->delete()) {
                throw new RuntimeException('The assignment could not be revoked.');
            }
            if (!$db->affectedRows()) throw new DomainException('Teaching assignment not found.', 404);
            return (int) $id;
        }, 'teaching.assignment_revoked');
    }

    private function manager(): ?array
    {
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }

    private function transaction(BaseConnection $db, array $identity, callable $change, string $action, int $status = 200)
    {
        if (!$db->transBegin()) return $this->failServerError('The change could not be saved.');
        $committed = false;
        try {
            if (!SessionConflicts::lockWorkspace($db, $identity['tenant_id'])) return $this->failForbidden('Workspace unavailable.');
            $id = $change();
            if (!$db->table('audit_logs')->insert([
                'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
                'action' => $action, 'entity_type' => 'teaching_assignment', 'entity_id' => $id,
                'created_at' => date('Y-m-d H:i:s'),
            ])) throw new RuntimeException('The permission change could not be audited.');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['id' => $id], $status) : $this->failServerError('The change could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('This teaching assignment already exists.', 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
