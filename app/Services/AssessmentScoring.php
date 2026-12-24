<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class AssessmentScoring
{
    public static function questions(BaseConnection $db, array $attempt): array
    {
        return $db->table('exam_responses r')
            ->select('r.id AS response_id, r.question_id, r.response, q.prompt, q.question_type, q.options, q.answer_key, q.marks')
            ->join('question_bank q', 'q.id=r.question_id AND q.tenant_id=r.tenant_id')
            ->where(['r.tenant_id' => $attempt['tenant_id'], 'r.attempt_id' => $attempt['id']])
            ->orderBy('r.display_order')->get()->getResultArray();
    }

    /** The caller owns the transaction and has locked the attempt. */
    public static function finish(BaseConnection $db, array $attempt, array $quiz, string $status): array
    {
        if ($attempt['status'] !== 'in_progress') return self::result($attempt);
        $score = 0;
        $penalty = self::units($quiz['negative_marking']) ?? 0;
        foreach (self::questions($db, $attempt) as $row) {
            $answer = json_decode($row['response'] ?? 'null', true);
            $expected = json_decode($row['answer_key'], true);
            $matches = $answer !== null && ($row['question_type'] === 'short_answer'
                ? in_array(self::normal($answer), $expected, true) : $answer === $expected);
            $awarded = $matches ? self::units($row['marks']) : ($answer === null ? 0 : -$penalty);
            $score += $awarded;
            if (!$db->table('exam_responses')->where(['tenant_id' => $attempt['tenant_id'], 'id' => $row['response_id']])
                ->update(['awarded_marks' => self::decimal($awarded)])) throw new RuntimeException('Marks could not be saved.');
        }
        $update = ['status' => $status, 'score' => self::decimal(max(0, $score)), 'submitted_at' => gmdate('Y-m-d H:i:s')];
        if (!$db->table('exam_attempts')->where(['tenant_id' => $attempt['tenant_id'], 'id' => $attempt['id']])->update($update)) {
            throw new RuntimeException('Attempt could not be finalized.');
        }
        return self::result($update + ['id' => $attempt['id']]);
    }

    /** The caller owns the transaction and has locked the assessment. */
    public static function expireBatch(BaseConnection $db, array $quiz): array
    {
        if ($quiz['status'] !== 'published') return ['finalized' => 0, 'has_more' => false];
        $sql = 'SELECT * FROM exam_attempts WHERE tenant_id=? AND exam_id=? AND status=?';
        $params = [$quiz['tenant_id'], $quiz['id'], 'in_progress'];
        $now = time();
        if ($quiz['ends_at'] > gmdate('Y-m-d H:i:s', $now)) {
            $sql .= ' AND started_at <= ?';
            $params[] = gmdate('Y-m-d H:i:s', $now - (int) $quiz['duration_minutes'] * 60);
        }
        $due = $db->query($sql . ' ORDER BY id LIMIT 51 FOR UPDATE', $params)->getResultArray();
        foreach (array_slice($due, 0, 50) as $attempt) self::finish($db, $attempt, $quiz, 'expired');
        return ['finalized' => min(50, count($due)), 'has_more' => count($due) > 50];
    }

    public static function result(array $attempt): array
    {
        return ['id' => (int) $attempt['id'], 'status' => $attempt['status'], 'score' => $attempt['score'], 'submitted_at' => $attempt['submitted_at']];
    }

    public static function normal(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    public static function units(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) return null;
        if (!preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/', (string) $value, $parts)) return null;
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '') . sprintf('%d.%02d', intdiv(abs($units), 100), abs($units) % 100);
    }
}
