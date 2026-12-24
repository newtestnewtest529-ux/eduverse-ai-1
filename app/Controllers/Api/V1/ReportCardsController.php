<?php

namespace App\Controllers\Api\V1;

use App\Services\AssessmentReport;
use App\Services\AuthService;
use App\Services\InAppAlerts;
use App\Services\CsvReport;
use App\Services\GuardianAccess;
use App\Services\ReportCardDocument;
use App\Services\ReportGradeScale;
use App\Services\ReportPdfSigner;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

final class ReportCardsController extends ResourceController
{
    protected $format = 'json';

    public function students()
    {
        $identity = $this->identity();
        $query = $this->visibleStudents($identity);
        if (!$query) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $total = $query->countAllResults(false);
        return $this->respond([
            'data' => $query->orderBy('u.display_name')->orderBy('p.id')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total],
        ]);
    }

    public function years($studentId)
    {
        $identity = $this->identity();
        $student = $this->student($identity, $studentId);
        if ($student instanceof ResponseInterface) return $student;
        return $this->respond(['data' => $this->yearQuery($identity['tenant_id'], $studentId)->orderBy('y.starts_on', 'DESC')->orderBy('y.id', 'DESC')->get()->getResultArray()]);
    }

    public function report($studentId, $yearId)
    {
        $report = $this->loadReport($studentId, $yearId);
        return $report instanceof ResponseInterface ? $report : $this->respond($report);
    }

    public function gradingScale($yearId)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $year = $this->gradingYear(db_connect(), $identity['tenant_id'], $yearId)
            ->select('report_grade_revision, report_grade_bands')->get()->getRowArray();
        if (!$year) return $this->failNotFound('Academic year not found.');
        return $this->respond([
            'revision' => (int) $year['report_grade_revision'],
            'bands' => json_decode($year['report_grade_bands'] ?? '[]', true, 512, JSON_THROW_ON_ERROR),
        ]);
    }

    public function saveGradingScale($yearId)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $revision = is_array($data) ? ($data['revision'] ?? null) : null;
        if (!is_int($revision) || $revision < 0 || $revision >= 4294967295) {
            return $this->failValidationErrors(['revision' => 'Reload the grading scale before saving.']);
        }
        if (!is_array($data['bands'] ?? null) || array_diff_key($data, ['bands' => true, 'revision' => true])) {
            return $this->failValidationErrors(['bands' => 'Provide a list of grade bands.']);
        }
        try {
            $bands = ReportGradeScale::normalize($data['bands']);
        } catch (InvalidArgumentException $error) {
            return $this->failValidationErrors(['bands' => $error->getMessage()]);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$this->gradingYear($db, $tenant, $yearId)->countAllResults()) return $this->failNotFound('Academic year not found.');
        if (!$db->transBegin()) return $this->failServerError('The grading scale could not be saved.');
        $committed = false;
        try {
            $updated = $this->gradingYear($db, $tenant, $yearId)->where('report_grade_revision', $revision)->update([
                'report_grade_revision' => $revision + 1,
                'report_grade_bands' => $bands === [] ? null : json_encode($bands, JSON_THROW_ON_ERROR),
            ]);
            if (!$updated) throw new RuntimeException('The grading scale could not be saved.');
            if (!$db->affectedRows()) return $this->fail('The grading scale changed. Reopen it before saving.', 409);
            $this->audit($db, $identity, (int) $yearId, 'report_grade_scale.updated', 'academic_year');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['revision' => $revision + 1, 'bands' => $bands])
                : $this->failServerError('The grading scale could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function gradingYear(BaseConnection $db, int $tenant, $yearId): BaseBuilder
    {
        return $db->table('academic_years')->where(['tenant_id' => $tenant, 'id' => $yearId]);
    }

    public function export($studentId, $yearId)
    {
        $identity = $this->identity();
        $report = $this->loadReport($studentId, $yearId, $identity);
        if ($report instanceof ResponseInterface) return $report;
        $format = $this->request->getGet('format') ?? 'csv';
        if (!in_array($format, ['csv', 'pdf', 'xlsx'], true)) {
            return $this->failValidationErrors(['format' => 'Choose CSV, PDF, or Excel.']);
        }
        $published = $report['view'] === 'published';
        $requestedVersion = $this->request->getGet('version');
        if ($requestedVersion !== null) {
            if (!$published || !is_string($requestedVersion) || !ctype_digit($requestedVersion) || (int) $requestedVersion < 1) {
                return $this->failValidationErrors(['version' => 'Choose a positive version number for a published report.']);
            }
            if ((int) $requestedVersion !== (int) $report['publication']['version_number']) {
                return $this->fail('The published report changed. Reload the preview before downloading.', 409);
            }
        }
        $version = $published ? '-v' . (int) $report['publication']['version_number'] : '';
        $filename = 'report-card-' . (int) $studentId . '-' . (int) $yearId . $version . '.' . $format;
        if ($format !== 'csv') {
            $document = new ReportCardDocument();
            [$type, $content] = $format === 'pdf'
                ? ['application/pdf', $document->pdf($report)]
                : ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $document->xlsx($report)];
            if ($format === 'pdf') {
                $signed = $report['pdf_signing_configured'] ?? false;
                if ($signed) {
                    try {
                        $content = (new ReportPdfSigner($identity['tenant_id']))->sign($content);
                    } catch (RuntimeException $error) {
                        log_message('error', 'Published report PDF signing failed for tenant {tenant}.', ['tenant' => $identity['tenant_id']]);
                        return $this->fail('The published PDF could not be signed. Contact your institution.', 503);
                    }
                }
                $this->response->setHeader('X-Report-Pdf-Signed', $signed ? 'true' : 'false');
            }
            return $this->response->setContentType($type)
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($content);
        }
        $rows = function () use ($report) {
            yield ['School report card', $report['institution']];
            if ($report['view'] === 'published') {
                yield ['Published report', $report['publication']['reference'], 'Version', $report['publication']['version_number'],
                    'Published (UTC)', $report['publication']['published_at']];
            } else {
                yield ['Live preview'];
            }
            yield ['Student', $report['student']['display_name'], 'Student number', $report['student']['student_number']];
            yield ['Academic year', $report['year']['name'], 'Start', $report['year']['starts_on'], 'End', $report['year']['ends_on']];
            if (isset($report['attendance'])) {
                yield ['Attendance', 'Sessions marked', 'Present', 'Late', 'Absent', 'Excused'];
                $attendance = $report['attendance'];
                yield ['Totals', $attendance['total'], $attendance['present'], $attendance['late'], $attendance['absent'], $attendance['excused']];
            }
            if (isset($report['exams'])) {
                $graded = !empty($report['graded']);
                $columns = ['Section', 'Subject', 'Exam', 'Best score', 'Possible points', 'Finalized attempts'];
                yield $graded ? [...$columns, 'Grade'] : $columns;
                foreach ($report['exams'] as $exam) {
                    $row = [$exam['class_name'] . ' / ' . $exam['section_name'], $exam['subject'], $exam['title'],
                        $exam['best_score'], $exam['possible_points'], $exam['finalized_attempts']];
                    yield $graded ? [...$row, $exam['grade'] ?? ''] : $row;
                }
            }
            if (isset($report['comments']) && $report['comments'] !== '') yield ['Academic comments', $report['comments']];
        };
        return CsvReport::attachment($this->response, $filename, $rows());
    }

    private function loadReport($studentId, $yearId, ?array $identity = null): array|ResponseInterface
    {
        $identity ??= $this->identity();
        $student = $this->student($identity, $studentId);
        if ($student instanceof ResponseInterface) return $student;
        $view = $this->request->getGet('view') ?? 'live';
        if (!in_array($view, ['live', 'published'], true)) return $this->failValidationErrors(['view' => 'Choose live or published.']);
        $tenant = $identity['tenant_id'];
        $publication = $this->publications($tenant, $studentId, $yearId)->where('active_slot', 1)->get()->getRowArray();
        if ($view === 'published') {
            if (!$publication) return $this->failNotFound('There is no current published report for this year.');
            $report = json_decode($publication['report_payload'], true, 512, JSON_THROW_ON_ERROR);
            $report['student'] += array_intersect_key($student, array_flip(['can_view_attendance', 'can_view_academics']));
            if ($publication['comments'] !== null) $report['comments'] = $publication['comments'];
        } else {
            $year = $this->yearQuery($tenant, $studentId)->select('y.report_grade_bands')->where('y.id', $yearId)->get()->getRowArray();
            if (!$year) return $this->failNotFound('Academic year not found for this student.');
            $report = $this->liveReport($tenant, $student, $year, (bool) $student['can_view_attendance'], (bool) $student['can_view_academics']);
        }
        if (!(int) $student['can_view_attendance']) unset($report['attendance']);
        if (!(int) $student['can_view_academics']) unset($report['exams'], $report['comments'], $report['graded']);
        if ($view === 'published') $report['pdf_signing_configured'] = (new ReportPdfSigner($tenant))->configured();
        return $report + ['view' => $view, 'publication' => $publication ? $this->publicationMetadata($publication) : null];
    }

    public function publish($studentId, $yearId)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || array_diff_key($data, ['comments' => true])
            || !is_string($data['comments'] ?? '') || mb_strlen($data['comments'] ?? '') > 2000) {
            return $this->failValidationErrors(['comments' => 'Enter optional academic comments of up to 2,000 characters.']);
        }
        $comments = trim($data['comments'] ?? '');
        $tenant = $identity['tenant_id'];
        return $this->changePublication($identity, $studentId, function (BaseConnection $db, array $student) use ($tenant, $studentId, $yearId, $identity, $comments) {
            $year = $this->yearQuery($tenant, $studentId)->select('y.report_grade_bands')->where('y.id', $yearId)->get()->getRowArray();
            if (!$year) throw new DomainException('Academic year not found for this student.', 404);
            if ($this->publications($tenant, $studentId, $yearId)->where('active_slot', 1)->countAllResults()) {
                throw new DomainException('Withdraw the current report before publishing a replacement.', 409);
            }
            $last = $this->publications($tenant, $studentId, $yearId)->selectMax('version_number')->get()->getRowArray();
            $snapshot = $this->liveReport($tenant, $student, $year, true, true);
            $row = [
                'tenant_id' => $tenant, 'student_id' => $studentId, 'academic_year_id' => $yearId,
                'version_number' => (int) ($last['version_number'] ?? 0) + 1,
                'reference' => 'RC-' . strtoupper(bin2hex(random_bytes(10))),
                'report_payload' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'comments' => $comments === '' ? null : $comments,
                'published_by_user_id' => $identity['user_id'], 'published_at' => gmdate('Y-m-d H:i:s'),
            ];
            if (!$db->table('report_card_publications')->insert($row)) throw new RuntimeException('Report card could not be published.');
            $this->audit($db, $identity, (int) $db->insertID(), 'report_card.published');
            InAppAlerts::student($db, $tenant, $studentId, 'Report card published', 'Open Report cards to review your results.');
            return $this->publicationMetadata($row);
        }, 201);
    }

    public function withdraw($studentId, $yearId)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $reason = is_array($data) ? ($data['reason'] ?? null) : null;
        if (!is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 500) {
            return $this->failValidationErrors(['reason' => 'Enter a withdrawal reason of up to 500 characters.']);
        }
        $version = $data['version_number'] ?? null;
        if ((!is_int($version) && !is_string($version)) || !ctype_digit((string) $version) || (int) $version < 1) {
            return $this->failValidationErrors(['version_number' => 'Select the published version to withdraw.']);
        }
        $tenant = $identity['tenant_id'];
        return $this->changePublication($identity, $studentId, function (BaseConnection $db) use ($tenant, $studentId, $yearId, $identity, $reason, $version) {
            $row = $this->publications($tenant, $studentId, $yearId)->where('active_slot', 1)->get()->getRowArray();
            if (!$row) throw new DomainException('There is no current published report for this year.', 404);
            if ((int) $row['version_number'] !== (int) $version) {
                throw new DomainException('The published version has changed. Reload before withdrawing it.', 409);
            }
            if (!$this->publications($tenant, $studentId, $yearId)->where('id', $row['id'])->update([
                'withdrawn_at' => gmdate('Y-m-d H:i:s'), 'withdrawn_by_user_id' => $identity['user_id'], 'withdrawal_reason' => trim($reason),
            ])) throw new RuntimeException('Report card could not be withdrawn.');
            $this->audit($db, $identity, (int) $row['id'], 'report_card.withdrawn');
            return ['withdrawn' => true];
        });
    }

    public function history($studentId, $yearId)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $student = $this->student($identity, $studentId);
        if ($student instanceof ResponseInterface) return $student;
        $rows = $this->publications($identity['tenant_id'], $studentId, $yearId)
            ->select('version_number, reference, published_at, withdrawn_at, withdrawal_reason')
            ->orderBy('version_number', 'DESC')->get()->getResultArray();
        return $this->respond(['data' => $rows]);
    }

    private function changePublication(array $identity, $studentId, callable $operation, int $status = 200)
    {
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Report card could not be saved.');
        $committed = false;
        try {
            $locked = $db->query('SELECT id FROM student_profiles WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $studentId])->getRowArray();
            if (!$locked) throw new DomainException('Student not found.', 404);
            $student = $this->student($identity, $studentId);
            if ($student instanceof ResponseInterface) return $student;
            $data = $operation($db, $student);
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond($data, $status) : $this->failServerError('Report card could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function manager(array $identity): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true);
    }

    private function publications(int $tenant, $studentId, $yearId): BaseBuilder
    {
        return db_connect()->table('report_card_publications')->where([
            'tenant_id' => $tenant, 'student_id' => $studentId, 'academic_year_id' => $yearId,
        ]);
    }

    private function publicationMetadata(array $row): array
    {
        return array_intersect_key($row, array_flip(['reference', 'published_at', 'version_number']));
    }

    private function audit(BaseConnection $db, array $identity, int $id, string $action, string $entity = 'report_card_publication'): void
    {
        if (!$db->table('audit_logs')->insert([
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'action' => $action, 'entity_type' => $entity, 'entity_id' => $id, 'created_at' => gmdate('Y-m-d H:i:s'),
        ])) throw new RuntimeException('Report-card change could not be audited.');
    }

    private function liveReport(int $tenant, array $student, array $year, bool $attendance, bool $academics): array
    {
        $rawBands = $year['report_grade_bands'] ?? null;
        unset($year['report_grade_bands']);
        $institution = db_connect()->table('tenants')->select('name')->where('id', $tenant)->get()->getRowArray();
        $report = ['institution' => $institution['name'],
            'student' => array_intersect_key($student, array_flip(['id', 'display_name', 'student_number'])), 'year' => $year];
        if ($attendance) $report['attendance'] = $this->attendance($tenant, $student['id'], $year);
        if ($academics) {
            $report['exams'] = $this->exams($tenant, $student['id'], $year);
            if ($rawBands !== null) {
                $bands = json_decode($rawBands, true, 512, JSON_THROW_ON_ERROR);
                $report['graded'] = true;
                foreach ($report['exams'] as &$exam) {
                    $exam['grade'] = ReportGradeScale::label($bands, (string) $exam['best_score'], (string) $exam['possible_points']);
                }
                unset($exam);
            }
        }
        return $report;
    }

    private function attendance(int $tenant, $studentId, array $year): array
    {
        $rows = db_connect()->table('attendance_records a')->select('a.status, COUNT(*) AS count', false)
            ->join('class_sessions cs', 'cs.id=a.session_id AND cs.tenant_id=a.tenant_id')
            ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->where(['a.tenant_id' => $tenant, 'a.student_id' => $studentId, 'c.academic_year_id' => $year['id']])
            ->where('cs.starts_at >=', $year['starts_on'] . ' 00:00:00')
            ->where('cs.starts_at <=', $year['ends_on'] . ' 23:59:59')->groupBy('a.status')->get()->getResultArray();
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
        foreach ($rows as $row) {
            if (array_key_exists($row['status'], $counts)) $counts[$row['status']] = (int) $row['count'];
        }
        return ['total' => array_sum($counts)] + $counts;
    }

    private function exams(int $tenant, $studentId, array $year): array
    {
        $rows = db_connect()->table('exam_attempts a')->select(
            'q.id, q.title, q.starts_at, c.name AS class_name, s.name AS section_name, subject.name AS subject,
            MAX(a.score) AS best_score, COUNT(*) AS finalized_attempts', false
        )->join('online_exams q', 'q.id=a.exam_id AND q.tenant_id=a.tenant_id')
            ->join('sections s', 's.id=q.section_id AND s.tenant_id=q.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects subject', 'subject.id=q.subject_id AND subject.tenant_id=q.tenant_id')
            ->where(['a.tenant_id' => $tenant, 'a.student_id' => $studentId, 'q.course_id' => null,
                'q.portal_managed' => 1, 'q.status' => 'published', 'c.academic_year_id' => $year['id']])
            ->where('q.starts_at >=', $year['starts_on'] . ' 00:00:00')->where('q.starts_at <=', $year['ends_on'] . ' 23:59:59')
            ->whereIn('a.status', ['submitted', 'expired'])->where('a.score IS NOT NULL')
            ->groupBy(['q.id', 'q.title', 'q.starts_at', 'c.name', 's.name', 'subject.name'])
            ->orderBy('q.starts_at', 'DESC')->orderBy('q.id', 'DESC')->get()->getResultArray();
        $maxima = (new AssessmentReport())->quizMaximums($tenant, array_column($rows, 'id'));
        foreach ($rows as &$row) $row['possible_points'] = $maxima[$row['id']] ?? '0.00';
        unset($row);
        return $rows;
    }

    private function yearQuery(int $tenant, $studentId): BaseBuilder
    {
        return db_connect()->table('academic_years y')->select('y.id, y.name, y.starts_on, y.ends_on')->distinct()
            ->join('classes c', 'c.academic_year_id=y.id AND c.tenant_id=y.tenant_id')
            ->join('sections s', 's.class_id=c.id AND s.tenant_id=c.tenant_id')
            ->join('enrollments e', 'e.section_id=s.id AND e.tenant_id=s.tenant_id')
            ->where(['y.tenant_id' => $tenant, 'e.student_id' => $studentId]);
    }

    private function student(array $identity, $studentId): array|ResponseInterface
    {
        $query = $this->visibleStudents($identity);
        if (!$query) return $this->failForbidden();
        return $query->where('p.id', $studentId)->get()->getRowArray() ?? $this->failNotFound('Student not found.');
    }

    private function visibleStudents(array $identity): ?BaseBuilder
    {
        $access = new GuardianAccess();
        $guardian = $access->guardianRole($identity);
        if (!$guardian && !in_array($identity['role'], ['student', 'organization_owner', 'platform_admin'], true)) return null;
        $query = db_connect()->table('student_profiles p')->select('p.id, p.student_number, u.display_name')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')->where('p.tenant_id', $identity['tenant_id']);
        if ($guardian) {
            return $query->select('g.can_view_attendance, g.can_view_academics')
                ->join('student_guardians g', 'g.student_id=p.id AND g.tenant_id=p.tenant_id')
                ->join('guardian_profiles gp', 'gp.id=g.guardian_id AND gp.tenant_id=g.tenant_id')
                ->where('gp.user_id', $identity['user_id'])
                ->groupStart()->where('g.can_view_attendance', 1)->orWhere('g.can_view_academics', 1)->groupEnd();
        }
        if ($identity['role'] === 'student') $query->where('p.user_id', $identity['user_id']);
        return $query->select('1 AS can_view_attendance, 1 AS can_view_academics', false);
    }

    private function identity(): array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return (new AuthService())->authenticate($this->request);
    }
}
