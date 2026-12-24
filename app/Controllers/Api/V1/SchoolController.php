<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\AcademicHolidays;
use App\Services\ClassSessionTime;
use App\Services\InstitutionProfile;
use App\Services\SessionConflicts;
use App\Services\TeachingAccess;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;
use DateTimeImmutable;
use DateTimeZone;

final class SchoolController extends ResourceController
{
    protected $format = 'json';
    private const SLOT_RULES = ['starts_at' => 'required|valid_date[Y-m-d H:i:s]',
        'ends_at' => 'required|valid_date[Y-m-d H:i:s]', 'room' => 'permit_empty|max_length[80]'];
    private const FORMAT = 'Y-m-d H:i:s';

    public function register()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) {
            return $this->failForbidden();
        }

        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $access = new TeachingAccess();
        $classes = $db->table('classes')->where('tenant_id', $tenant);
        $sections = $db->table('sections s')->select('s.id, s.name, s.class_id, s.capacity, c.name AS class_name, c.academic_year_id, c.grade_level')
                ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
                ->where('s.tenant_id', $tenant);
        $sessions = $db->table('class_sessions cs')
                ->select('cs.id, cs.starts_at, cs.ends_at, cs.schedule_timezone, cs.starts_at_utc, cs.ends_at_utc, cs.room, s.name AS section_name, c.name AS class_name, sub.name AS subject_name')
                ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
                ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
                ->join('subjects sub', 'sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id')
                ->where('cs.tenant_id', $tenant);
        $pairs = [];
        if ($identity['role'] === 'teacher') {
            $classes->whereIn('id', $access->assignments($identity)->select('tc.id'));
            $sections->whereIn('s.id', $access->assignments($identity)->select('ta.section_id'));
            $sessions->whereIn('cs.id', $access->sessions($identity));
            $pairs = $access->assignments($identity)->select('ta.section_id, ta.subject_id')->distinct()->get()->getResultArray();
        }
        return $this->respond([
            'classes' => $classes->orderBy('name')->get()->getResultArray(),
            'sections' => $sections->orderBy('c.name')->orderBy('s.name')->get()->getResultArray(),
            'teaching_pairs' => $pairs,
            'schedule_timezone' => InstitutionProfile::scheduleTimezone($db, $tenant),
            'sessions' => $sessions->orderBy('cs.starts_at', 'DESC')->orderBy('cs.id', 'DESC')
                ->limit(100)->get()->getResultArray(),
        ]);
    }

    public function roster($sessionId)
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) {
            return $this->failForbidden();
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $session = $db->table('class_sessions')->where(['id' => $sessionId, 'tenant_id' => $tenant])->get()->getRowArray();
        if ($session === null || !(new TeachingAccess())->permitsSession($identity, $session['section_id'], $session['subject_id'])) {
            return $this->failNotFound('Class session not found.');
        }

        $rows = $db->table('enrollments e')->select('p.id, p.student_number, u.display_name, a.status, COALESCE(a.revision,0) AS attendance_revision')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->join('users u', 'u.id=p.user_id')
            ->join('attendance_records a', 'a.student_id=e.student_id AND a.tenant_id=e.tenant_id AND a.session_id=' . $db->escape($session['id']), 'left')
            ->where(['e.tenant_id' => $tenant, 'e.section_id' => $session['section_id'], 'e.status' => 'active'])
            ->where('e.enrolled_on <=', substr($session['starts_at'], 0, 10))
            ->orderBy('u.display_name')->get()->getResultArray();
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
        $utc = new DateTimeZone('UTC');
        $local = static fn (string $field) => $session[$field . '_utc'] === null ? $session[$field]
            : (new DateTimeImmutable($session[$field . '_utc'], $utc))->setTimezone($zone)->format(self::FORMAT);
        return $this->respond(['data' => $rows, 'session' => [
            'id' => (int) $session['id'], 'schedule_revision' => (int) $session['schedule_revision'],
            'starts_at' => $local('starts_at'), 'ends_at' => $local('ends_at'), 'room' => $session['room'],
            'schedule_timezone' => $zone->getName(),
            'can_reschedule' => $this->isUpcoming($session, $zone) && !$this->hasAttendance($db, $tenant, (int) $session['id']),
        ]]);
    }

    public function reschedule($sessionId)
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden();
        try {
            $data = $this->request->getJSON(true);
        } catch (HTTPException) {
            $data = null;
        }
        $rules = self::SLOT_RULES + ['schedule_revision' => 'required|is_natural_no_zero', 'schedule_timezone' => 'required|max_length[80]'];
        if (!is_array($data) || array_diff_key($data, $rules)) return $this->failValidationErrors(['starts_at' => 'Enter a time and room for this session.']);
        if (!$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        if ($data['ends_at'] <= $data['starts_at']) return $this->failValidationErrors(['ends_at' => 'End time must be after start time.']);
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $id = (int) $sessionId;
        if (!$db->transBegin()) return $this->failServerError('Session could not be rescheduled.');
        $committed = false;
        try {
            if (!SessionConflicts::lockWorkspace($db, $tenant)) return $this->failForbidden('Workspace unavailable.');
            $session = $db->query('SELECT cs.*,c.academic_year_id FROM class_sessions cs
                JOIN sections s ON s.id=cs.section_id AND s.tenant_id=cs.tenant_id
                JOIN classes c ON c.id=s.class_id AND c.tenant_id=s.tenant_id
                WHERE cs.id=? AND cs.tenant_id=? FOR UPDATE', [$id, $tenant])->getRowArray();
            if (!$session || !(new TeachingAccess())->permitsSession($identity, $session['section_id'], $session['subject_id'])) {
                return $this->failNotFound('Class session not found.');
            }
            if ((int) $data['schedule_revision'] !== (int) $session['schedule_revision']) {
                return $this->fail('The session changed. Refresh the register and try again.', 409);
            }
            $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
            if ($data['schedule_timezone'] !== $zone->getName()) return $this->changedTimezone();
            if ($this->hasAttendance($db, $tenant, $id) || !$this->isUpcoming($session, $zone)) {
                return $this->fail('Only upcoming sessions without attendance records can be rescheduled.', 409);
            }
            $row = $this->scheduleSlot(array_intersect_key($data, self::SLOT_RULES) + ['room' => $session['room']], $zone);
            if ($row instanceof ResponseInterface) return $row;
            if ($row['starts_at_utc'] <= gmdate(self::FORMAT)) return $this->failValidationErrors(['starts_at' => 'Choose a future start time.']);
            $conflict = $this->scheduleConflict($db, $tenant, (int) $session['academic_year_id'], $row + $session, 1, $id);
            if ($conflict) return $conflict;
            $revision = (int) $session['schedule_revision'] + 1;
            $saved = $db->table('class_sessions')->where(['id' => $id, 'tenant_id' => $tenant])->update($row + ['schedule_revision' => $revision])
                && $db->table('audit_logs')->insert(['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'],
                    'action' => 'academics.session_rescheduled', 'entity_type' => 'class_session', 'entity_id' => $id,
                    'metadata' => json_encode(['previous_start' => $session['starts_at_utc'] ?? $session['starts_at'],
                        'previous_timezone' => $session['schedule_timezone'], 'new_start' => $row['starts_at_utc'],
                        'revision' => $revision], JSON_THROW_ON_ERROR), 'created_at' => gmdate(self::FORMAT)]);
            $committed = $saved && $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['id' => $id, 'schedule_revision' => $revision])
                : $this->failServerError('Session could not be rescheduled.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function isUpcoming(array $session, DateTimeZone $zone): bool
    {
        $starts = $session['starts_at_utc'] ?? (new DateTimeImmutable($session['starts_at'], $zone))
            ->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
        return $starts > gmdate(self::FORMAT);
    }

    private function hasAttendance(BaseConnection $db, int $tenant, int $session): bool
    {
        return $db->table('attendance_records')->select('session_id')
            ->where(['tenant_id' => $tenant, 'session_id' => $session])->get(1)->getRowArray() !== null;
    }

    public function createRecord($record)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $roles = ['organization_owner', 'platform_admin'];
        if ($record === 'sessions') {
            $roles[] = 'teacher';
        }
        if (!in_array($identity['role'], $roles, true)) {
            return $this->failForbidden();
        }

        $id = 'required|is_natural_no_zero';
        [$table, $rules, $references] = match ($record) {
            'classes' => ['classes', [
                'academic_year_id' => $id, 'name' => 'required|max_length[100]', 'grade_level' => 'required|max_length[40]',
            ], ['academic_year_id' => 'academic_years']],
            'sections' => ['sections', [
                'class_id' => $id, 'name' => 'required|max_length[80]', 'capacity' => 'required|is_natural_no_zero|less_than_equal_to[65535]',
            ], ['class_id' => 'classes']],
            'enrollments' => ['enrollments', [
                'section_id' => $id, 'student_id' => $id, 'enrolled_on' => 'required|valid_date[Y-m-d]',
            ], ['section_id' => 'sections', 'student_id' => 'student_profiles']],
            'sessions' => ['class_sessions', ['section_id' => $id, 'subject_id' => $id] + self::SLOT_RULES,
                ['section_id' => 'sections', 'subject_id' => 'subjects']],
        };
        $data = $this->request->getJSON(true);
        if (!is_array($data)) {
            return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        }
        if (!$this->validateData($data, $rules)) {
            return $this->failValidationErrors($this->validator->getErrors());
        }
        if ($record === 'enrollments') {
            return $this->enroll($identity['tenant_id'], $data, [(int) $data['student_id']], true);
        }
        if ($record === 'sessions' && $data['ends_at'] <= $data['starts_at']) {
            return $this->failValidationErrors(['ends_at' => 'End time must be after start time.']);
        }
        if ($record === 'sessions' && !(new TeachingAccess())->permitsSession($identity, $data['section_id'], $data['subject_id'])) {
            return $this->failForbidden('You are not assigned to teach this subject in the selected section.');
        }
        $occurrences = 1;
        if ($record === 'sessions' && array_key_exists('repeat_weeks', $data)) {
            $repeat = $data['repeat_weeks'];
            $occurrences = (is_string($repeat) || is_int($repeat))
                ? filter_var($repeat, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 26]]) : false;
            if ($occurrences === false) return $this->failValidationErrors(['repeat_weeks' => 'Enter between 1 and 26 weekly sessions.']);
            if ($occurrences > 1 && substr($data['starts_at'], 0, 10) !== substr($data['ends_at'], 0, 10)) {
                return $this->failValidationErrors(['ends_at' => 'A weekly session must end on its start date.']);
            }
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        foreach ($references as $field => $reference) {
            if (!$db->table($reference)->where(['id' => $data[$field], 'tenant_id' => $tenant])->countAllResults()) {
                return $this->failNotFound('Referenced record not found.');
            }
        }
        $lockSection = $record === 'sessions';
        $transaction = $lockSection || $record === 'sections';
        $committed = false;
        if ($transaction && !$db->transBegin()) {
            return $this->failServerError('The record could not be saved.');
        }
        try {
            $rows = [$data];
            if ($lockSection) {
                if (!SessionConflicts::lockWorkspace($db, $tenant)) return $this->failForbidden('Workspace unavailable.');
                if (!(new TeachingAccess())->permitsSession($identity, $data['section_id'], $data['subject_id'])) {
                    return $this->failForbidden('You are not assigned to teach this subject in the selected section.');
                }
                $section = $db->query(
                    'SELECT c.academic_year_id FROM sections s JOIN classes c ON c.id = s.class_id AND c.tenant_id = s.tenant_id
                     WHERE s.id = ? AND s.tenant_id = ? FOR UPDATE',
                    [$data['section_id'], $tenant]
                )->getRowArray();
                if ($section === null) {
                    return $this->failNotFound('Section not found.');
                }
                $zoneName = InstitutionProfile::scheduleTimezone($db, $tenant);
                if (array_key_exists('schedule_timezone', $data) && $data['schedule_timezone'] !== $zoneName) {
                    return $this->changedTimezone();
                }
                $zone = new \DateTimeZone($zoneName);
                $starts = new \DateTimeImmutable($data['starts_at'], new \DateTimeZone('UTC'));
                $ends = new \DateTimeImmutable($data['ends_at'], new \DateTimeZone('UTC'));
                for ($week = 0; $week < $occurrences; $week++) {
                    $row = array_replace(array_intersect_key($data, $rules), [
                        'starts_at' => $starts->modify("+$week weeks")->format('Y-m-d H:i:s'),
                        'ends_at' => $ends->modify("+$week weeks")->format('Y-m-d H:i:s'),
                    ]);
                    $row = $this->scheduleSlot($row, $zone);
                    if ($row instanceof ResponseInterface) return $row;
                    $conflict = $this->scheduleConflict($db, $tenant, (int) $section['academic_year_id'], $row, $occurrences);
                    if ($conflict) return $conflict;
                    $rows[$week] = $row;
                }
            }
            $recordId = null;
            foreach ($rows as $row) {
                if (!$db->table($table)->insert(['tenant_id' => $tenant] + ($lockSection ? $row : array_intersect_key($row, $rules)))) {
                    if ((int) $db->error()['code'] === 1062) {
                        return $this->fail('This record already exists.', 409);
                    }
                    return $this->failServerError('The record could not be saved.');
                }
                $recordId ??= (int) $db->insertID();
            }
            if ($record === 'sections') \App\Services\DynamicForms::capture($identity,'batch',(int)$recordId,$data['custom_forms']??[]);
            if ($transaction) {
                $committed = $db->transStatus() && $db->transCommit();
                if (!$committed) {
                    return $this->failServerError('The record could not be saved.');
                }
            }
        } catch (\DomainException $exception) {
            return $this->fail($exception->getMessage(),$exception->getCode()?:400);
        } catch (DatabaseException $exception) {
            if ((int) $exception->getCode() === 1062) {
                return $this->fail('This record already exists.', 409);
            }
            throw $exception;
        } finally {
            if ($transaction && !$committed) {
                $db->transRollback();
            }
        }
        return $this->respondCreated(['id' => $recordId] + ($occurrences > 1 ? ['session_count' => $occurrences] : []));
    }

    private function changedTimezone(): ResponseInterface
    {
        return $this->fail(['starts_at' => 'The workspace time zone changed. Close the editor and reload the register before scheduling.'], 409);
    }

    private function scheduleSlot(array $row, DateTimeZone $zone): array|ResponseInterface
    {
        if (isset($row['room'])) $row['room'] = SessionConflicts::roomName($row['room']);
        foreach (['starts_at', 'ends_at'] as $field) {
            $row[$field . '_utc'] = ClassSessionTime::utc($row[$field], $zone);
            if ($row[$field . '_utc'] === null) {
                return $this->failValidationErrors([$field => 'The local time ' . $row[$field] . ' is skipped or repeated by a clock change in ' . $zone->getName() . '. Choose a different time.']);
            }
            if (!$this->validSessionDate($row[$field]) || !$this->validSessionDate($row[$field . '_utc'])) {
                return $this->failValidationErrors([$field => 'The session is outside the supported date range.']);
            }
        }
        $row['schedule_timezone'] = $zone->getName();
        return $row;
    }

    private function scheduleConflict(BaseConnection $db, int $tenant, int $year, array $row, int $occurrences, ?int $exclude = null): ?ResponseInterface
    {
        $conflict = AcademicHolidays::blocksSession($db, $tenant, $year, $row)
            ? 'holiday' : SessionConflicts::forSession($db, $tenant, $row, $exclude);
        if ($conflict === null) return null;
        $reason = match ($conflict) {
            'section' => 'This session overlaps another session in the section.',
            'room' => 'This room is already booked at that time.',
            'teacher' => 'An assigned teacher is already scheduled at that time.',
            'holiday' => 'This session falls on a holiday in the academic period.',
        };
        if ($occurrences > 1) $reason = substr($row['starts_at'], 0, 10) . ' · ' . $reason . ' No sessions were created.';
        return $this->fail([$conflict === 'room' ? 'room' : 'starts_at' => $reason], 409);
    }

    private function validSessionDate(string $datetime): bool
    {
        return strlen($datetime) === 19 && $datetime >= '1000-01-01 00:00:00' && $datetime <= '9999-12-31 23:59:59';
    }

    public function enrollmentsForSection($sectionId)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $section = $db->table('sections s')->select('s.id,s.name,s.capacity,c.name AS class_name')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->where(['s.id' => $sectionId, 's.tenant_id' => $tenant])->get()->getRowArray();
        if (!$section) return $this->failNotFound('Batch not found.');
        $page = $this->request->getGet('page') ?? '1';
        $search = $this->request->getGet('search') ?? '';
        if (!is_string($page) || !preg_match('/^[1-9]\d{0,4}$/D', $page) || !is_string($search) || mb_strlen($search) > 180) return $this->failValidationErrors(['search' => 'Use a valid page and search within 180 characters.']);
        $active = $db->table('enrollments')->where(['tenant_id' => $tenant, 'section_id' => $sectionId, 'status' => 'active'])->countAllResults();
        $query = $db->table('enrollments e')->select('e.id,e.student_id,e.enrolled_on,e.status,p.student_number,u.display_name')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['e.tenant_id' => $tenant, 'e.section_id' => $sectionId]);
        if (trim($search) !== '') $query->groupStart()->like('u.display_name', trim($search))->orLike('p.student_number', trim($search))->groupEnd();
        $total = $query->countAllResults(false);
        return $this->respond(['data' => $query->orderBy('u.display_name')->orderBy('e.id')->get(25, ((int) $page - 1) * 25)->getResultArray(),
            'section' => $section, 'active_count' => $active, 'meta' => ['page' => (int) $page, 'per_page' => 25, 'total' => $total]]);
    }

    public function bulkEnroll()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'section_id' => 'required|is_natural_no_zero', 'enrolled_on' => 'required|valid_date[Y-m-d]',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        $ids = $data['student_ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || count($ids) < 1 || count($ids) > 100) {
            return $this->failValidationErrors(['student_ids' => 'Choose between 1 and 100 learners.']);
        }
        $normalized = [];
        foreach ($ids as $id) {
            $value = (is_int($id) || is_string($id)) ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($value === false || isset($normalized[$value])) {
                return $this->failValidationErrors(['student_ids' => 'Choose valid learners without duplicates.']);
            }
            $normalized[$value] = true;
        }
        return $this->enroll($identity['tenant_id'], $data, array_keys($normalized), false);
    }

    private function enroll(int $tenant, array $data, array $studentIds, bool $single)
    {
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Enrollment could not be saved.');
        $committed = false;
        try {
            $section = $db->query('SELECT capacity FROM sections WHERE id = ? AND tenant_id = ? FOR UPDATE',
                [$data['section_id'], $tenant])->getRowArray();
            if (!$section || (int) $db->table('student_profiles')->where('tenant_id', $tenant)
                ->whereIn('id', $studentIds)->countAllResults() !== count($studentIds)) {
                return $this->failNotFound('Referenced record not found.');
            }
            $key = ['tenant_id' => $tenant, 'section_id' => $data['section_id']];
            if ($db->table('enrollments')->where($key)->whereIn('student_id', $studentIds)->countAllResults()) {
                return $this->fail($single
                    ? ['student_id' => 'This student already has an enrollment in the section.']
                    : ['student_ids' => 'At least one selected learner is already enrolled. Remove enrolled learners and retry.'], 409);
            }
            $occupied = $db->table('enrollments')->where($key + ['status' => 'active'])->countAllResults();
            if ($occupied + count($studentIds) > (int) $section['capacity']) {
                return $this->fail(['section_id' => $single ? 'This section is at capacity.' : 'There are not enough places for the selected learners.'], 409);
            }
            foreach ($studentIds as $studentId) {
                if (!$db->table('enrollments')->insert($key + ['student_id' => $studentId, 'enrolled_on' => $data['enrolled_on']])) {
                    return (int) $db->error()['code'] === 1062
                        ? $this->fail('This enrollment already exists.', 409)
                        : $this->failServerError('Enrollment could not be saved.');
                }
            }
            $id = (int) $db->insertID();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respondCreated($single ? ['id' => $id] : ['enrolled_count' => count($studentIds)])
                : $this->failServerError('Enrollment could not be saved.');
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('This enrollment already exists.', 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
