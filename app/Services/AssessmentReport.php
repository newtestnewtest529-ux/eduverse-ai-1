<?php

namespace App\Services;

final class AssessmentReport
{
    public function quizMaximums(int $tenant, array $examIds): array
    {
        if (!$examIds) return [];
        $rows = db_connect()->table('exam_questions e')->select('e.exam_id')->selectSum('q.marks', 'possible_points')
            ->join('question_bank q', 'q.id=e.question_id AND q.tenant_id=e.tenant_id')
            ->where('e.tenant_id', $tenant)->whereIn('e.exam_id', $examIds)->groupBy('e.exam_id')->get()->getResultArray();
        return array_column($rows, 'possible_points', 'exam_id');
    }

    public function quizTotals(int $tenant, $courseId, array $studentIds): array
    {
        if (!$studentIds) return [];
        $db = db_connect();
        $best = $db->table('exam_attempts a')->select('a.student_id, a.exam_id')->selectMax('a.score', 'best_score')
            ->join('online_exams q', 'q.id=a.exam_id AND q.tenant_id=a.tenant_id')
            ->where(['a.tenant_id' => $tenant, 'q.course_id' => $courseId, 'q.status' => 'published'])
            ->whereIn('a.status', ['submitted', 'expired'])->where('a.score IS NOT NULL')
            ->whereIn('a.student_id', $studentIds)->groupBy(['a.student_id', 'a.exam_id']);
        $maximums = $db->table('exam_questions e')->select('e.exam_id')->selectSum('bq.marks', 'possible_points')
            ->join('question_bank bq', 'bq.id=e.question_id AND bq.tenant_id=e.tenant_id')
            ->join('online_exams q', 'q.id=e.exam_id AND q.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $tenant, 'q.course_id' => $courseId, 'q.status' => 'published'])->groupBy('e.exam_id');
        $rows = $db->query('SELECT b.student_id, COUNT(*) AS quizzes_graded, SUM(b.best_score) AS quiz_points_earned,
            SUM(m.possible_points) AS quiz_points_possible FROM (' . $best->getCompiledSelect() . ') b
            JOIN (' . $maximums->getCompiledSelect() . ') m ON m.exam_id=b.exam_id GROUP BY b.student_id')->getResultArray();
        return array_column($rows, null, 'student_id');
    }
}
