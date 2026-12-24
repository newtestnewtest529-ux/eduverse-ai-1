<?php
namespace App\Services;
use DateTimeImmutable;
use DomainException;
final class DailyStudyPlan
{
    public static function date(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }
    public static function validate(mixed $data): array
    {
        if (!is_array($data) || array_keys($data) !== ['daily_minutes','focus','tasks'] ||
            !is_int($data['daily_minutes']) || $data['daily_minutes'] < 15 || $data['daily_minutes'] > 480 ||
            !in_array($data['focus'], [1,3,5], true) || !is_array($data['tasks']) || !array_is_list($data['tasks']) || count($data['tasks']) > 100)
            throw new DomainException('Use a daily budget of 15–480 minutes, a course focus of 1, 3 or 5, and up to 100 goals.',400);
        $ids = [];
        foreach ($data['tasks'] as $task) {
            if (!is_array($task) || array_diff(array_keys($task), ['id','title','minutes','date','done']) || count($task) !== 5 ||
                !is_string($task['id'] ?? null) || !preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/', $task['id']) || isset($ids[$task['id']]) ||
                !is_string($task['title'] ?? null) || trim($task['title']) === '' || mb_strlen($task['title']) > 180 || preg_match('/[\x00-\x1f\x7f]/u',$task['title']) ||
                !is_int($task['minutes'] ?? null) || $task['minutes'] < 5 || $task['minutes'] > 480 ||
                !self::date($task['date'] ?? null) || !is_bool($task['done'] ?? null))
                throw new DomainException('Each goal needs a unique ID, title up to 180 characters, 5–480 minutes, a valid date and completion state.',400);
            $ids[$task['id']] = true;
        }
        // Canonical order makes exact retries independent of JSON object-key order.
        return ['daily_minutes'=>$data['daily_minutes'],'focus'=>$data['focus'],'tasks'=>array_map(static fn($t)=>['id'=>$t['id'],'title'=>$t['title'],'minutes'=>$t['minutes'],'date'=>$t['date'],'done'=>$t['done']],$data['tasks'])];
    }
    public static function catchUp(array $plan, string $today): array
    {
        $used=[]; $overdue=[]; $moves=[]; $unplaced=[];
        foreach ($plan['tasks'] as $index=>$task) {
            if ($task['done']) continue;
            if ($task['date'] < $today) $overdue[]=$index;
            else $used[$task['date']]=($used[$task['date']] ?? 0)+$task['minutes'];
        }
        usort($overdue, static fn($a,$b)=>[$plan['tasks'][$a]['date'],$a]<=>[$plan['tasks'][$b]['date'],$b]);
        $start=new DateTimeImmutable($today);
        foreach ($overdue as $index) {
            $task=$plan['tasks'][$index]; $placed=false;
            for ($day=0;$day<7;$day++) {
                $date=$start->modify('+'.$day.' days')->format('Y-m-d');
                if (($used[$date] ?? 0)+$task['minutes'] > $plan['daily_minutes']) continue;
                $used[$date]=($used[$date] ?? 0)+$task['minutes'];
                $plan['tasks'][$index]['date']=$date;
                $moves[]=['id'=>$task['id'],'title'=>$task['title'],'from'=>$task['date'],'to'=>$date,'minutes'=>$task['minutes']];
                $placed=true; break;
            }
            if (!$placed) $unplaced[]=$task['id'];
        }
        return ['plan'=>$plan,'moves'=>$moves,'unplaced'=>$unplaced];
    }
}
