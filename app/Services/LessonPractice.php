<?php
namespace App\Services;
use DomainException;
final class LessonPractice
{
    public static function questions(array $lesson, bool $answers = false): array
    {
        if ($lesson['content_type'] !== 'blocks') return [];
        $blocks = json_decode(LearningDelivery::blocks($lesson['content']), true, 32, JSON_THROW_ON_ERROR);
        $questions = [];
        foreach ($blocks as $index => $block) if ($block['type'] === 'practice') {
            $question = ['id'=>'q'.$index, 'text'=>$block['text'], 'choices'=>$block['choices']];
            if ($answers) $question += ['answer'=>$block['answer'], 'explanation'=>$block['explanation']];
            $questions[] = $question;
        }
        return $questions;
    }
    public static function check(array $lesson, array $data): array
    {
        if (array_diff(array_keys($data), ['version','answers']) || count($data) !== 2 || !is_string($data['version'] ?? null) || !is_array($data['answers'] ?? null)) throw new DomainException('Use the current practice version and selected answers.',400);
        if ($data['version'] !== $lesson['content_hash']) throw new DomainException('The lesson changed. Reload practice before answering.',409);
        $questions = self::questions($lesson, true);
        if (!$questions || count($data['answers']) !== count($questions) || array_diff(array_keys($data['answers']), array_column($questions,'id'))) throw new DomainException('Answer every current practice question.',400);
        $results = []; $correct = 0;
        foreach ($questions as $question) {
            $selected = $data['answers'][$question['id']] ?? null;
            if (!is_int($selected) || $selected < 0 || $selected >= count($question['choices'])) throw new DomainException('Choose a valid answer for every question.',400);
            $right = $selected === $question['answer']; $correct += (int)$right;
            $results[] = ['id'=>$question['id'], 'selected'=>$selected, 'correct'=>$right, 'answer'=>$question['answer'], 'explanation'=>$question['explanation']];
        }
        return ['version'=>$lesson['content_hash'], 'correct_count'=>$correct, 'total'=>count($questions), 'results'=>$results];
    }
}
