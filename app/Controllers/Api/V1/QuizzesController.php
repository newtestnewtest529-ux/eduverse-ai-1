<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\AssessmentReport;
use App\Services\AssessmentScoring;
use App\Services\CsvReport;
use App\Services\TeachingAccess;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class QuizzesController extends ResourceController
{
    protected $format = 'json';
    private const DATE_RULE = 'required|valid_date[Y-m-d H:i:s]';
    private const STAFF = ['organization_owner', 'platform_admin', 'teacher'];

    public function indexForCourse($courseId)
    {
        $identity = $this->identity();
        $course = $this->course($identity, $courseId);
        if (!$course) return $this->failNotFound('Course not found.');
        $author = LearningController::canAuthor($identity, $course);
        $student = $author ? null : $this->student($identity, $course);
        if (!$author && !$student) return $this->failNotFound('Course not found.');
        $db = db_connect();
        $query = $db->table('online_exams')
            ->select('id, title, starts_at, ends_at, duration_minutes, negative_marking, status, attempt_limit')
            ->where(['tenant_id' => $identity['tenant_id'], 'course_id' => $courseId]);
        if (!$author) $query->where('status', 'published');
        $rows = $query->orderBy('starts_at')->orderBy('id')->get()->getResultArray();
        return $this->respond(['data' => $this->withAttempts($identity, $student, $rows)]);
    }

    public function indexForSchool()
    {
        $identity = $this->identity();
        $role = $identity['role'];
        if ($role !== 'student' && !in_array($role, self::STAFF, true)) return $this->failForbidden();
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        $query = $db->table('online_exams q')
            ->select('q.id, q.title, q.starts_at, q.ends_at, q.duration_minutes, q.negative_marking, q.status, q.attempt_limit, c.name AS class_name, s.name AS section_name, sub.name AS subject_name')
            ->join('sections s', 's.id=q.section_id AND s.tenant_id=q.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects sub', 'sub.id=q.subject_id AND sub.tenant_id=q.tenant_id')
            ->where(['q.tenant_id' => $tenant, 'q.course_id' => null, 'q.portal_managed' => 1]);
        $student = null;
        if ($role === 'student') {
            $profile = $db->table('student_profiles')->select('id')
                ->where(['tenant_id' => $tenant, 'user_id' => $identity['user_id']])->get()->getRowArray();
            if (!$profile) return $this->respond(['data' => [], 'meta' => ['page' => 1, 'per_page' => 25, 'total' => 0]]);
            $student = (int) $profile['id'];
            $query->join('enrollments e', 'e.section_id=q.section_id AND e.tenant_id=q.tenant_id')
                ->where(['e.student_id' => $student, 'e.status' => 'active', 'q.status' => 'published'])
                ->where('e.enrolled_on <= DATE(q.starts_at)', null, false);
        } elseif ($role === 'teacher') {
            (new TeachingAccess())->scopeSchoolExams($query, $identity);
        }
        $selected = $this->request->getGet('exam_id');
        if ($selected !== null) {
            if (!is_string($selected) || !ctype_digit($selected) || (int) $selected < 1) {
                return $this->failValidationErrors(['exam_id' => 'Choose a valid exam.']);
            }
            $query->where('q.id', $selected);
        }
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('q.starts_at', 'DESC')->orderBy('q.id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray();
        return $this->respond([
            'data' => $this->withAttempts($identity, $student, $rows),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total],
        ]);
    }

    private function withAttempts(array $identity, ?int $student, array $rows): array
    {
        $maximums = (new AssessmentReport())->quizMaximums($identity['tenant_id'], array_column($rows, 'id'));
        foreach ($rows as &$assessment) $assessment['possible_points'] = $maximums[$assessment['id']] ?? '0.00';
        unset($assessment);
        if ($student && $rows) {
            $attempts = db_connect()->table('exam_attempts')->select('id, exam_id, status, score, started_at, submitted_at')
                ->where(['tenant_id' => $identity['tenant_id'], 'student_id' => $student])
                ->whereIn('exam_id', array_column($rows, 'id'))->orderBy('id', 'DESC')->get()->getResultArray();
            $byExam = [];
            foreach ($attempts as $attempt) $byExam[$attempt['exam_id']][] = $attempt;
            foreach ($rows as &$quiz) $quiz['attempts'] = $byExam[$quiz['id']] ?? [];
            unset($quiz);
        }
        return $rows;
    }

    public function createForCourse($courseId)
    {
        $identity = $this->identity();
        if (!$this->course($identity, $courseId)) return $this->failNotFound('Course not found.');
        return $this->saveDraft($identity, ['course_id' => $courseId]);
    }

    public function createForSchool()
    {
        $identity = $this->identity();
        if (!in_array($identity['role'], self::STAFF, true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $id = 'required|is_natural_no_zero';
        if (!is_array($data) || !$this->validateData($data, ['section_id' => $id, 'subject_id' => $id])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        foreach (['sections' => 'section_id', 'subjects' => 'subject_id'] as $table => $field) {
            if (!$db->table($table)->where(['id' => $data[$field], 'tenant_id' => $tenant])->countAllResults()) {
                return $this->failNotFound('Section or subject not found.');
            }
        }
        return $this->saveDraft($identity, ['section_id' => $data['section_id'], 'subject_id' => $data['subject_id'], 'portal_managed' => 1]);
    }

    public function authorDetails($quizId)
    {
        $identity = $this->identity();
        $quiz = $this->quiz($identity, $quizId);
        if (!$quiz || !$this->canAuthor($identity, $quiz)) return $this->failNotFound('Assessment not found.');
        $rows = db_connect()->table('exam_questions e')
            ->select('q.prompt, q.question_type, q.difficulty, q.marks, q.options, q.answer_key')
            ->join('question_bank q', 'q.id=e.question_id AND q.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $identity['tenant_id'], 'e.exam_id' => $quizId])->orderBy('e.position')->get()->getResultArray();
        $quiz['questions'] = array_map(static function (array $row): array {
            $question = [
                'type' => $row['question_type'], 'difficulty' => $row['difficulty'], 'prompt' => $row['prompt'], 'marks' => $row['marks'],
            ];
            $key = json_decode($row['answer_key'], true);
            return $question + ($row['question_type'] === 'short_answer'
                ? ['accepted_answers' => $key] : ['options' => json_decode($row['options'], true), 'correct_option' => (int) $key]);
        }, $rows);
        return $this->respond(['data' => $quiz]);
    }

    public function updateDraft($quizId)
    {
        $identity = $this->identity();
        $quiz = $this->quiz($identity, $quizId);
        if (!$quiz) return $this->failNotFound('Quiz not found.');
        $target = array_intersect_key($quiz, array_flip(['course_id', 'section_id', 'subject_id', 'portal_managed']));
        return $this->saveDraft($identity, $target, (int) $quizId);
    }

    private function saveDraft(array $identity, array $target, ?int $quizId = null)
    {
        if (!$this->canAuthor($identity, $target)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'title' => 'required|min_length[2]|max_length[180]', 'starts_at' => self::DATE_RULE, 'ends_at' => self::DATE_RULE,
            'duration_minutes' => 'required|is_natural_no_zero|less_than_equal_to[240]',
            'attempt_limit' => 'required|is_natural_no_zero|less_than_equal_to[10]',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if ($data['ends_at'] <= $data['starts_at']) return $this->failValidationErrors(['ends_at' => 'Closing time must follow opening time.']);
        if (!is_bool($data['shuffle_questions'] ?? null)) return $this->failValidationErrors(['shuffle_questions' => 'Choose whether to shuffle questions.']);
        $penalty = AssessmentScoring::units($data['negative_marking'] ?? null);
        if ($penalty === null) return $this->failValidationErrors(['negative_marking' => 'Enter a nonnegative penalty with at most two decimal places.']);
        $items = $data['questions'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 50) {
            return $this->failValidationErrors(['questions' => 'Enter between one and 50 questions.']);
        }
        $questions = [];
        foreach ($items as $index => $item) {
            $clean = is_array($item) ? $this->question($item) : null;
            if (!$clean) return $this->failValidationErrors(['questions' => 'Question ' . ($index + 1) . ' needs a prompt, valid answer, difficulty, and positive marks.']);
            if ($penalty > AssessmentScoring::units($clean['marks'])) {
                return $this->failValidationErrors(['negative_marking' => 'The penalty cannot exceed the marks for any question.']);
            }
            $questions[] = $clean;
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        return $this->transaction($db, function () use ($db, $identity, $tenant, $target, $quizId, $data, $penalty, $questions) {
            $settings = $target + [
                'tenant_id' => $tenant, 'title' => trim($data['title']),
                'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
                'duration_minutes' => $data['duration_minutes'], 'attempt_limit' => $data['attempt_limit'],
                'negative_marking' => AssessmentScoring::decimal($penalty), 'shuffle_questions' => $data['shuffle_questions'],
                'status' => 'draft',
            ];
            if ($quizId === null) {
                $id = $this->insert($db, 'online_exams', $settings);
            } else {
                $current = $this->quiz($identity, $quizId, true);
                if (!$current) throw new DomainException('Quiz not found.', 404);
                if ($current['status'] !== 'draft') throw new DomainException('Published questions are locked to preserve scores and attempts.', 409);
                $id = $quizId;
                $link = ['tenant_id' => $tenant, 'exam_id' => $id];
                $old = $db->table('exam_questions')->select('question_id')->where($link)->get()->getResultArray();
                if (!$db->table('online_exams')->where(['tenant_id' => $tenant, 'id' => $id])->update($settings)
                    || !$db->table('exam_questions')->where($link)->delete()) {
                    throw new RuntimeException('Draft could not be updated.');
                }
                foreach ($old as $row) {
                    if (!$db->table('exam_questions')->where('question_id', $row['question_id'])->countAllResults()
                        && !$db->table('question_bank')->where(['tenant_id' => $tenant, 'id' => $row['question_id']])->delete()) {
                        throw new RuntimeException('Draft question could not be replaced.');
                    }
                }
            }
            foreach ($questions as $index => $question) {
                $questionId = $this->insert($db, 'question_bank', $question + [
                    'tenant_id' => $tenant, 'subject_id' => $target['subject_id'] ?? null,
                    'created_by_user_id' => $identity['user_id'], 'created_at' => $this->now(),
                ]);
                $this->insert($db, 'exam_questions', [
                    'tenant_id' => $tenant, 'exam_id' => $id, 'question_id' => $questionId, 'position' => $index + 1,
                ]);
            }
            return ['id' => $id, 'status' => 'draft'];
        }, $quizId === null ? 201 : 200);
    }

    public function publish($quizId)
    {
        $identity = $this->identity();
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $quizId) {
            $quiz = $this->quiz($identity, $quizId, true);
            if (!$quiz || !$this->canAuthor($identity, $quiz)) throw new DomainException('Assessment not found.', 404);
            if ($quiz['status'] === 'published') return ['status' => 'published'];
            if ($quiz['status'] !== 'draft' || $quiz['ends_at'] <= $this->now()) {
                throw new DomainException('Only a draft with a future closing time can be published.', 409);
            }
            if (!$db->table('online_exams')->where(['tenant_id' => $identity['tenant_id'], 'id' => $quizId])->update(['status' => 'published'])) {
                throw new RuntimeException('Quiz could not be published.');
            }
            return ['status' => 'published'];
        });
    }

    public function results($quizId)
    {
        $identity = $this->identity();
        $quiz = $this->quiz($identity, $quizId);
        if (!$quiz || !$this->canAuthor($identity, $quiz)) return $this->failNotFound('Assessment not found.');
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = $this->resultsQuery($identity['tenant_id'], $quizId);
        $total = $query->countAllResults(false);
        $possible = (new AssessmentReport())->quizMaximums($identity['tenant_id'], [$quizId])[$quizId] ?? '0.00';
        return $this->respond([
            'data' => $query->orderBy('a.id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total, 'possible_points' => $possible],
        ]);
    }

    public function exportResults($quizId)
    {
        $identity = $this->identity();
        $quiz = $this->quiz($identity, $quizId);
        if (!$quiz || !$this->canAuthor($identity, $quiz)) return $this->failNotFound('Assessment not found.');
        $tenant = $identity['tenant_id'];
        if ($this->resultsQuery($tenant, $quizId)->countAllResults() > 10000) {
            return $this->fail('This report exceeds the 10,000-row export limit.', 409);
        }
        $possible = (new AssessmentReport())->quizMaximums($tenant, [$quizId])[$quizId] ?? '0.00';
        $rows = function () use ($tenant, $quizId, $possible) {
            yield ['Student number', 'Student name', 'Attempt ID', 'Status', 'Score', 'Possible points', 'Started (UTC)', 'Finalized (UTC)'];
            $last = 0;
            for ($offset = 0; $offset < 10000; $offset += 250) {
                $batch = $this->resultsQuery($tenant, $quizId)->where('a.id >', $last)->orderBy('a.id')->get(250)->getResultArray();
                foreach ($batch as $row) {
                    $last = $row['id'];
                    yield [$row['student_number'], $row['display_name'], $row['id'], $row['status'],
                        $row['score'], $possible, $row['started_at'], $row['submitted_at']];
                }
                if (count($batch) < 250) break;
            }
        };
        $prefix = $quiz['course_id'] ? 'quiz' : 'exam';
        return CsvReport::attachment($this->response, $prefix . '-' . (int) $quizId . '-results.csv', $rows());
    }

    public function finalizeExpired($quizId)
    {
        $identity = $this->identity();
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $quizId) {
            $quiz = $this->quiz($identity, $quizId, true);
            if (!$quiz || !$this->canAuthor($identity, $quiz)) throw new DomainException('Assessment not found.', 404);
            return AssessmentScoring::expireBatch($db, $quiz);
        });
    }

    private function resultsQuery(int $tenant, $quizId): \CodeIgniter\Database\BaseBuilder
    {
        return db_connect()->table('exam_attempts a')
            ->select('a.id, a.status, a.started_at, a.submitted_at, a.score, p.student_number, u.display_name')
            ->join('student_profiles p', 'p.id=a.student_id AND p.tenant_id=a.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['a.tenant_id' => $tenant, 'a.exam_id' => $quizId]);
    }

    public function start($quizId)
    {
        $identity = $this->identity();
        if ($identity['role'] !== 'student') return $this->failForbidden();
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $quizId) {
            $quiz = $this->quiz($identity, $quizId, true);
            $student = $quiz ? $this->eligibleStudent($identity, $quiz) : null;
            if (!$student || $quiz['status'] !== 'published') throw new DomainException('Quiz not found.', 404);
            $key = ['tenant_id' => $identity['tenant_id'], 'exam_id' => $quizId, 'student_id' => $student];
            $attempt = $db->query('SELECT * FROM exam_attempts WHERE tenant_id=? AND exam_id=? AND student_id=? AND status=? ORDER BY id DESC LIMIT 1 FOR UPDATE',
                [$key['tenant_id'], $quizId, $student, 'in_progress'])->getRowArray();
            if ($attempt) {
                if ($this->expired($attempt, $quiz)) return AssessmentScoring::finish($db, $attempt, $quiz, 'expired');
                return $this->attemptView($db, $attempt, $quiz);
            }
            $now = $this->now();
            if ($now < $quiz['starts_at'] || $now >= $quiz['ends_at']) throw new DomainException('The quiz is outside its availability window.', 409);
            if ($db->table('exam_attempts')->where($key)->countAllResults() >= (int) $quiz['attempt_limit']) {
                throw new DomainException('All allowed attempts have been used.', 409);
            }
            $questionIds = $db->table('exam_questions')->select('question_id')
                ->where(['tenant_id' => $key['tenant_id'], 'exam_id' => $quizId])->orderBy('position')->get()->getResultArray();
            if ((int) $quiz['shuffle_questions']) shuffle($questionIds);
            $id = $this->insert($db, 'exam_attempts', $key + ['started_at' => $now, 'status' => 'in_progress']);
            foreach ($questionIds as $index => $question) {
                $this->insert($db, 'exam_responses', [
                    'tenant_id' => $key['tenant_id'], 'attempt_id' => $id, 'question_id' => $question['question_id'],
                    'display_order' => $index + 1,
                ]);
            }
            return $this->attemptView($db, $key + ['id' => $id, 'started_at' => $now, 'status' => 'in_progress'], $quiz);
        });
    }

    public function attemptDetails($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        return $this->withAttempt($id, fn($db,$attempt,$quiz) => $attempt['status'] === 'in_progress' ? $this->attemptView($db,$attempt,$quiz) : AssessmentScoring::result($attempt));
    }

    public function saveAnswers($attemptId)
    {
        $data = $this->request->getJSON(true);
        $raw = is_array($data) ? ($data['answers'] ?? null) : null;
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > 50) return $this->failValidationErrors(['answers' => 'Supply an answer list.']);
        $answers = [];
        foreach ($raw as $item) {
            $id = is_array($item) ? ($item['question_id'] ?? null) : null;
            $value = is_array($item) ? ($item['value'] ?? null) : null;
            if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1
                || !is_string($value) || mb_strlen($value) > 2000 || isset($answers[(int) $id])) {
                return $this->failValidationErrors(['answers' => 'Each listed question must have one valid text answer.']);
            }
            $answers[(int) $id] = trim($value);
        }
        return $this->withAttempt($attemptId, function ($db, $attempt, $quiz) use ($answers, $data) {
            if ($attempt['status'] !== 'in_progress') return AssessmentScoring::result($attempt);
            if ($this->expired($attempt, $quiz)) return AssessmentScoring::finish($db, $attempt, $quiz, 'expired');
            if (array_key_exists('expected_revision',$data) && (!is_int($data['expected_revision']) || $data['expected_revision'] < 0)) throw new DomainException('Use a valid answer revision.',400);
            if (array_key_exists('expected_revision',$data) && $data['expected_revision'] !== (int)$attempt['answer_revision']) throw new DomainException('Answers changed on another device. Reload before saving.',409);
            $rows = AssessmentScoring::questions($db, $attempt);
            if (array_diff_key($answers, array_column($rows, null, 'question_id'))) {
                throw new DomainException('An answer references a question outside this attempt.', 400);
            }
            foreach ($rows as $row) {
                $answer = $answers[$row['question_id']] ?? '';
                $type = $row['question_type'];
                if ($answer !== '' && $type !== 'short_answer'
                    && (!ctype_digit($answer) || (string) (int) $answer !== $answer || !isset(json_decode($row['options'], true)[(int) $answer]))) {
                    throw new DomainException('An answer contains an unavailable option.', 400);
                }
                if (!$db->table('exam_responses')->where(['tenant_id' => $attempt['tenant_id'], 'id' => $row['response_id']])
                    ->update(['response' => $answer === '' ? null : json_encode($answer, JSON_THROW_ON_ERROR)])) {
                    throw new RuntimeException('Answers could not be saved.');
                }
            }
            $revision=(int)$attempt['answer_revision']+1;
            if (!$db->table('exam_attempts')->where('id',$attempt['id'])->update(['answer_revision'=>$revision])) throw new RuntimeException('Answers could not be saved.');
            return ['id' => (int) $attempt['id'], 'status' => 'in_progress', 'saved' => true, 'revision'=>$revision];
        });
    }

    public function submit($attemptId)
    {
        $data=trim($this->request->getBody())===''?[]:$this->request->getJSON(true);
        if(!is_array($data)||(array_key_exists('expected_revision',$data)&&(!is_int($data['expected_revision'])||$data['expected_revision']<0)))return $this->failValidationErrors(['expected_revision'=>'Use the current answer revision.']);
        return $this->withAttempt($attemptId, function ($db, $attempt, $quiz) use ($data) {
            if ($attempt['status'] !== 'in_progress') return AssessmentScoring::result($attempt);
            if(array_key_exists('expected_revision',$data)&&$data['expected_revision']!==(int)$attempt['answer_revision'])throw new DomainException('Answers changed before submission. Reload the attempt before submitting.',409);
            return AssessmentScoring::finish($db, $attempt, $quiz, $this->expired($attempt, $quiz) ? 'expired' : 'submitted');
        });
    }

    private function withAttempt($id, callable $operation)
    {
        $identity = $this->identity();
        if ($identity['role'] !== 'student') return $this->failForbidden();
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $id, $identity, $operation) {
            $attempt = $db->query('SELECT a.* FROM exam_attempts a JOIN student_profiles p ON p.id=a.student_id AND p.tenant_id=a.tenant_id
                WHERE a.id=? AND a.tenant_id=? AND p.user_id=? FOR UPDATE', [$id, $identity['tenant_id'], $identity['user_id']])->getRowArray();
            $quiz = $attempt ? $this->quiz($identity, $attempt['exam_id']) : null;
            if (!$quiz || $quiz['status'] !== 'published' || !$this->eligibleStudent($identity, $quiz)) {
                throw new DomainException('Attempt not found.', 404);
            }
            return $operation($db, $attempt, $quiz);
        });
    }

    private function attemptView(BaseConnection $db, array $attempt, array $quiz): array
    {
        $questions = array_map(static fn (array $row) => [
            'id' => (int) $row['question_id'], 'prompt' => $row['prompt'], 'type' => $row['question_type'],
            'options' => json_decode($row['options'] ?? '[]', true), 'marks' => $row['marks'],
            'answer' => json_decode($row['response'] ?? 'null', true),
        ], AssessmentScoring::questions($db, $attempt));
        return ['id' => (int) $attempt['id'], 'status' => 'in_progress', 'expires_at' => gmdate('c', $this->expiry($attempt, $quiz)), 'server_time'=>gmdate('c'), 'revision'=>(int)($attempt['answer_revision']??0), 'questions' => $questions];
    }

    private function question(array $item): ?array
    {
        $type = $item['type'] ?? null;
        $prompt = $item['prompt'] ?? null;
        $difficulty = $item['difficulty'] ?? null;
        $marks = AssessmentScoring::units($item['marks'] ?? null);
        if (!is_string($prompt) || trim($prompt) === '' || mb_strlen($prompt) > 2000 || !$marks
            || !in_array($difficulty, ['easy', 'medium', 'hard'], true)) return null;
        $options = [];
        if ($type === 'short_answer') {
            $key = $item['accepted_answers'] ?? null;
            if (!$this->validList($key, 1, 10, 300)) return null;
            $key = array_values(array_unique(array_map(AssessmentScoring::normal(...), $key)));
        } elseif (in_array($type, ['multiple_choice', 'true_false'], true)) {
            $options = $type === 'true_false' ? ['True', 'False'] : ($item['options'] ?? null);
            if (!$this->validList($options, 2, 6, 300)) return null;
            $options = array_map('trim', $options);
            if (count(array_unique(array_map(AssessmentScoring::normal(...), $options))) !== count($options)) return null;
            $index = $item['correct_option'] ?? null;
            if (!is_int($index) || !isset($options[$index])) return null;
            $key = (string) $index;
        } else {
            return null;
        }
        return ['prompt' => trim($prompt), 'question_type' => $type, 'difficulty' => $difficulty,
            'options' => json_encode($options, JSON_THROW_ON_ERROR), 'answer_key' => json_encode($key, JSON_THROW_ON_ERROR),
            'marks' => AssessmentScoring::decimal($marks)];
    }

    private function validList(mixed $values, int $min, int $max, int $length): bool
    {
        if (!is_array($values) || !array_is_list($values) || count($values) < $min || count($values) > $max) return false;
        foreach ($values as $value) if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $length) return false;
        return true;
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function expiry(array $attempt, array $quiz): int
    {
        return min(strtotime($attempt['started_at'] . ' UTC') + (int) $quiz['duration_minutes'] * 60, strtotime($quiz['ends_at'] . ' UTC'));
    }

    private function expired(array $attempt, array $quiz): bool
    {
        return time() >= $this->expiry($attempt, $quiz);
    }

    private function identity(): array
    {
        return (new AuthService())->authenticate($this->request);
    }

    private function course(array $identity, $id): ?array
    {
        return db_connect()->table('courses')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->get()->getRowArray();
    }

    private function quiz(array $identity, $id, bool $lock = false): ?array
    {
        return db_connect()->query('SELECT * FROM online_exams WHERE tenant_id=? AND id=?
            AND (course_id IS NOT NULL OR (portal_managed=1 AND section_id IS NOT NULL AND subject_id IS NOT NULL))' . ($lock ? ' FOR UPDATE' : ''),
            [$identity['tenant_id'], $id])->getRowArray();
    }

    private function canAuthor(array $identity, array $target): bool
    {
        if (!empty($target['course_id'])) {
            $course = $this->course($identity, $target['course_id']);
            return $course !== null && LearningController::canAuthor($identity, $course);
        }
        return in_array($identity['role'], self::STAFF, true)
            && (new TeachingAccess())->permitsSession($identity, $target['section_id'], $target['subject_id']);
    }

    private function eligibleStudent(array $identity, array $quiz): ?int
    {
        if ($identity['role'] !== 'student') return null;
        if ($quiz['course_id']) {
            $course = $this->course($identity, $quiz['course_id']);
            return $course ? $this->student($identity, $course) : null;
        }
        $row = db_connect()->table('enrollments e')->select('e.student_id')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $identity['tenant_id'], 'e.section_id' => $quiz['section_id'],
                'p.user_id' => $identity['user_id'], 'e.status' => 'active'])
            ->where('e.enrolled_on <=', substr($quiz['starts_at'], 0, 10))->get()->getRowArray();
        return $row ? (int) $row['student_id'] : null;
    }

    private function student(array $identity, array $course): ?int
    {
        if ($identity['role'] !== 'student' || $course['status'] !== 'published') return null;
        $row = db_connect()->table('course_enrollments e')->select('e.student_id')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $identity['tenant_id'], 'e.course_id' => $course['id'], 'p.user_id' => $identity['user_id']])
            ->get()->getRowArray();
        return $row ? (int) $row['student_id'] : null;
    }

    private function insert(BaseConnection $db, string $table, array $row): int
    {
        if (!$db->table($table)->insert($row)) throw new RuntimeException('Quiz data could not be saved.');
        return (int) $db->insertID();
    }

    private function transaction(BaseConnection $db, callable $operation, int $status = 200)
    {
        if (!$db->transBegin()) return $this->failServerError('Quiz data could not be saved.');
        $committed = false;
        try {
            $data = $operation();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond($data, $status) : $this->failServerError('Quiz data could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
