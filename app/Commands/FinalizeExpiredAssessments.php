<?php

namespace App\Commands;

use App\Services\AssessmentScoring;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

final class FinalizeExpiredAssessments extends BaseCommand
{
    protected $group = 'Assessments';
    protected $name = 'assessments:finalize-expired';
    protected $description = 'Score saved answers for expired course quiz and school exam attempts.';

    public function run(array $params)
    {
        $db = db_connect();
        if (!$db->tableExists('exam_attempts') || !$db->fieldExists('portal_managed', 'online_exams')) return EXIT_SUCCESS;

        $now = gmdate('Y-m-d H:i:s');
        $due = $db->query(
            'SELECT q.id, q.tenant_id, MIN(a.started_at) AS oldest
             FROM exam_attempts a JOIN online_exams q ON q.id=a.exam_id AND q.tenant_id=a.tenant_id
             WHERE a.status=? AND q.status=?
               AND (q.course_id IS NOT NULL OR (q.portal_managed=1 AND q.section_id IS NOT NULL AND q.subject_id IS NOT NULL))
               AND (q.ends_at<=? OR TIMESTAMPADD(MINUTE, q.duration_minutes, a.started_at)<=?)
             GROUP BY q.id, q.tenant_id ORDER BY oldest, q.id LIMIT 25',
            ['in_progress', 'published', $now, $now]
        )->getResultArray();
        $count = 0;
        $failed = false;
        foreach ($due as $target) {
            $committed = false;
            try {
                if (!$db->transBegin()) throw new RuntimeException('Could not begin a scoring transaction.');
                $quiz = $db->query('SELECT * FROM online_exams WHERE id=? AND tenant_id=? FOR UPDATE',
                    [$target['id'], $target['tenant_id']])->getRowArray();
                $batch = $quiz ? AssessmentScoring::expireBatch($db, $quiz) : ['finalized' => 0];
                $committed = $db->transStatus() && $db->transCommit();
                if (!$committed) throw new RuntimeException('Could not commit the scoring transaction.');
                $count += $batch['finalized'];
            } catch (Throwable $error) {
                $failed = true;
                log_message('error', 'Expired assessment {id} could not be scored: {message}',
                    ['id' => $target['id'], 'message' => $error->getMessage()]);
                CLI::error('Could not finalize assessment ' . $target['id'] . '.');
            } finally {
                if (!$committed) {
                    $db->transRollback();
                    $db->resetTransStatus();
                }
            }
        }
        if ($count) CLI::write('Finalized ' . $count . ' expired assessment attempts.');
        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
