<?php
namespace App\Services;

use DomainException;

/** An explicitly approved, public FAQ. No model, personal records or external service. */
final class AdmissionsAssistant
{
    public const MAX_FAQS = 20;

    public static function normalize(mixed $value): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['enabled', 'faqs'])
            || !is_bool($value['enabled'] ?? null) || !is_array($value['faqs'] ?? null)
            || !array_is_list($value['faqs']) || count($value['faqs']) > self::MAX_FAQS
            || ($value['enabled'] && !$value['faqs'])) {
            throw new DomainException('Choose assistant availability and up to 20 approved answers; enabling it requires at least one answer.', 400);
        }
        $faqs = [];
        $seen = [];
        foreach ($value['faqs'] as $item) {
            if (!is_array($item) || array_diff(array_keys($item), ['question', 'answer'])) {
                throw new DomainException('Each approved FAQ must contain only a question and an answer.', 400);
            }
            $question = self::plainText($item['question'] ?? null, 180);
            $answer = self::plainText($item['answer'] ?? null, 1000);
            $key = mb_strtolower(preg_replace('/\s+/u', ' ', $question), 'UTF-8');
            if (isset($seen[$key])) {
                throw new DomainException('Each approved FAQ question must be unique.', 400);
            }
            $seen[$key] = true;
            $faqs[] = ['question' => $question, 'answer' => $answer];
        }
        return ['enabled' => $value['enabled'], 'faqs' => $faqs];
    }

    private static function plainText(mixed $text, int $limit): string
    {
        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')
            || trim($text) === '' || !preg_match('/\S/u', $text)
            || mb_strlen($text, 'UTF-8') > $limit
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text)) {
            throw new DomainException('Enter a non-empty plain-text question (up to 180 characters) and answer (up to 1000 characters).', 400);
        }
        return trim($text);
    }

    /** Only validated, enabled content may leave the existing public publication boundary. */
    public static function publicAnswers(mixed $value): array
    {
        try {
            $config = self::normalize($value);
            return $config['enabled'] ? $config['faqs'] : [];
        } catch (DomainException) {
            return [];
        }
    }
}
