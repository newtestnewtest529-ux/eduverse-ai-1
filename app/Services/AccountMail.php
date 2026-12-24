<?php

namespace App\Services;

final class AccountMail
{
    public static function available(): bool
    {
        $url = (string) env('EDUVERSE_ACCOUNT_URL', '');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        return filter_var($url, FILTER_VALIDATE_URL) && ($scheme === 'https' || (ENVIRONMENT === 'development' && $scheme === 'http'))
            && (ENVIRONMENT === 'development' || in_array(env('EDUVERSE_SMTP_ENCRYPTION'), ['tls', 'ssl'], true))
            && env('EDUVERSE_SMTP_HOST') && filter_var(env('EDUVERSE_SMTP_FROM'), FILTER_VALIDATE_EMAIL);
    }

    public static function send(string $email, string $slug, string $purpose, string $token): bool
    {
        $invite = $purpose === 'invitation';
        if ($purpose === AccountLinks::VERIFY) {
            $url = rtrim((string) env('EDUVERSE_ACCOUNT_URL'), '/') . '/sign-in/' . rawurlencode($slug) . '#verify=' . $token;
            return self::message($email, 'Confirm your EduVerse email', "Confirm your email address within 30 minutes.\n\n" . $url);
        }
        $path = $invite ? '/accept-invitation/' : '/reset-password/';
        $url = rtrim((string) env('EDUVERSE_ACCOUNT_URL'), '/') . $path . rawurlencode($slug)
            . '#' . ($invite ? 'invite' : 'reset') . '=' . $token;
        return self::message($email, $invite ? 'Your EduVerse workspace invitation' : 'Reset your EduVerse password',
            ($invite ? "Set up your EduVerse account within 48 hours." : "Reset your EduVerse password within 30 minutes.")
            . "\n\n" . $url . "\n\nIf you were not expecting this email, you can ignore it.");
    }

    public static function agendaReminder(string $email, string $slug, int $count): bool
    {
        $url = rtrim((string) env('EDUVERSE_ACCOUNT_URL'), '/') . '/sign-in/' . rawurlencode($slug);
        $summary = $count === 1 ? 'You have an upcoming activity on your EduVerse agenda.'
            : 'You have ' . $count . ' upcoming activities on your EduVerse agenda.';
        return self::message($email, 'EduVerse agenda reminder', $summary . "\n\n"
            . "Sign in and open Agenda to see the details. You can turn these emails off in Agenda under Reminder preferences.\n\n" . $url);
    }

    private static function message(string $email, string $subject, string $body): bool
    {
        if (!self::available()) return false;
        $mailer = service('email');
        $mailer->clear(true);
        $mailer->initialize([
            'protocol' => 'smtp', 'SMTPHost' => (string) env('EDUVERSE_SMTP_HOST'),
            'SMTPPort' => (int) env('EDUVERSE_SMTP_PORT', 587), 'SMTPTimeout' => 5,
            'SMTPUser' => (string) env('EDUVERSE_SMTP_USER', ''), 'SMTPPass' => (string) env('EDUVERSE_SMTP_PASSWORD', ''),
            'SMTPCrypto' => (string) env('EDUVERSE_SMTP_ENCRYPTION', ''), 'mailType' => 'text',
            'wordWrap' => false, 'newline' => "\r\n", 'CRLF' => "\r\n",
        ]);
        $mailer->setFrom((string) env('EDUVERSE_SMTP_FROM'), 'EduVerse');
        $mailer->setTo($email);
        $mailer->setSubject($subject);
        $mailer->setMessage($body);
        return $mailer->send();
    }
}
