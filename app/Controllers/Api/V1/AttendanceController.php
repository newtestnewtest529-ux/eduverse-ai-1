<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\SessionConflicts;
use App\Services\TeachingAccess;
use CodeIgniter\RESTful\ResourceController;

final class AttendanceController extends ResourceController
{
    protected $format = 'json';

    public function sessions()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden();
        $this->response->setHeader('Cache-Control', 'no-store');
        $page = filter_var($this->request->getGet('page') ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        $day = $this->request->getGet('date');
        if ($page === false || ($day !== null && (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)
            || !checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))))) {
            return $this->failValidationErrors(['date' => 'Use a valid date (YYYY-MM-DD) and page number.']);
        }
        $q = db_connect()->table('class_sessions cs')
            ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects sub', 'sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id')
            ->where('cs.tenant_id', $identity['tenant_id']);
        if ($identity['role'] === 'teacher') $q->whereIn('cs.id', (new TeachingAccess())->sessions($identity));
        if ($day !== null) $q->where('cs.starts_at >=', $day . ' 00:00:00')->where('cs.starts_at <=', $day . ' 23:59:59');
        $total = $q->countAllResults(false);
        $rows = $q->select('cs.id,cs.starts_at,cs.ends_at,cs.schedule_timezone,cs.room,c.name class_name,s.name section_name,sub.name subject_name')
            ->orderBy('cs.starts_at', 'DESC')->orderBy('cs.id', 'DESC')->get(20, ($page - 1) * 20)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function index()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        $db = db_connect();
        $pageValue = $this->request->getGet('page');
        $page = filter_var($pageValue ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($page === false) return $this->failValidationErrors(['page' => 'Use a valid page number.']);
        if ($identity['role'] === 'student') {
            $student = $db->table('student_profiles')->where(['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id']])->get()->getRowArray();
            if ($student === null) return $this->respond(['data' => []]);
            $query = $db->table('attendance_records ar')->select('ar.status,cs.starts_at,cs.ends_at,cs.schedule_timezone,s.name subject')->join('class_sessions cs', 'cs.id=ar.session_id AND cs.tenant_id=ar.tenant_id')->join('subjects s', 's.id=cs.subject_id AND s.tenant_id=cs.tenant_id')->where(['ar.tenant_id' => $identity['tenant_id'], 'ar.student_id' => $student['id']]);
            $total = $query->countAllResults(false);
            $query->orderBy('cs.starts_at', 'DESC')->orderBy('ar.id', 'DESC');
            $rows = ($pageValue === null ? $query->get() : $query->get(20, ($page - 1) * 20))->getResultArray();
            return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $pageValue === null ? $total : 20, 'total' => $total]]);
        }
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden();
        $sessionId = (int) $this->request->getGet('session_id');
        $query = $db->table('attendance_records')->where('tenant_id', $identity['tenant_id']);
        if ($identity['role'] === 'teacher') $query->whereIn('session_id', (new TeachingAccess())->sessions($identity));
        if ($sessionId > 0) $query->where('session_id', $sessionId);
        return $this->respond(['data' => $query->get()->getResultArray()]);
    }

    public function mark()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true) ?? [];
        if (array_key_exists('expected_revision', $data) && (!is_int($data['expected_revision']) || $data['expected_revision'] < 0)) {
            return $this->failValidationErrors(['expected_revision' => 'Use the current non-negative attendance revision.']);
        }
        if (!$this->validateData($data, ['session_id' => 'required|is_natural_no_zero', 'student_id' => 'required|is_natural_no_zero',
            'status' => 'required|in_list[present,absent,late,excused]', 'schedule_revision' => 'if_exist|required|is_natural_no_zero'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$db->transBegin()) return $this->failServerError('Attendance could not be saved.');
        $committed = false;
        try {
            if (!SessionConflicts::lockWorkspace($db, $tenant, false)) return $this->failForbidden('Workspace unavailable.');
            $session = $db->query('SELECT * FROM class_sessions WHERE id=? AND tenant_id=? FOR UPDATE',
                [$data['session_id'], $tenant])->getRowArray();
            $student = $db->table('student_profiles')->where(['id' => $data['student_id'], 'tenant_id' => $tenant])->get()->getRowArray();
            if ($session === null || $student === null
                || !(new TeachingAccess())->permitsSession($identity, $session['section_id'], $session['subject_id'])) {
                return $this->failNotFound('Session or student not found.');
            }
            if (isset($data['schedule_revision']) && (int) $data['schedule_revision'] !== (int) $session['schedule_revision']) {
                return $this->fail('This session was rescheduled. Reload its roster before marking attendance.', 409);
            }
            $enrolled = $db->table('enrollments')->where(['tenant_id' => $tenant, 'section_id' => $session['section_id'],
                'student_id' => $student['id'], 'status' => 'active',
            ])->where('enrolled_on <=', substr($session['starts_at'], 0, 10))->countAllResults();
            if (!$enrolled) return $this->failValidationErrors(['student_id' => 'Student must be enrolled in the section on the session date.']);
            $previous = $db->table('attendance_records')->where(['tenant_id' => $tenant, 'session_id' => $session['id'], 'student_id' => $student['id']])->get()->getRowArray();
            $revision = (int) ($previous['revision'] ?? 0);
            if (array_key_exists('expected_revision', $data) && $data['expected_revision'] !== $revision) {
                return $this->fail('Attendance changed since you opened the roster. Reload before saving.', 409);
            }
            $markedAt = date('Y-m-d H:i:s');
            $saved = $db->table('attendance_records')->upsert([
                'tenant_id' => $tenant, 'session_id' => $data['session_id'], 'student_id' => $data['student_id'],
                'status' => $data['status'], 'marked_by_user_id' => $identity['user_id'], 'marked_at' => $markedAt,
                'revision' => $revision + 1,
            ]) && $db->table('audit_logs')->insert([
                'tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'],
                'action' => 'attendance.marked', 'entity_type' => 'class_session', 'entity_id' => $session['id'],
                'metadata' => json_encode(['student_id' => (int) $student['id'], 'status' => $data['status'], 'previous_status' => $previous['status'] ?? null, 'revision' => $revision + 1], JSON_THROW_ON_ERROR),
                'created_at' => $markedAt,
            ]);
            $committed = $saved && $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['marked' => true, 'revision' => $revision + 1]) : $this->failServerError('Attendance could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
