<?php
namespace App\Services;

final class ModuleAccess
{
    public const CORE = ['people', 'academics', 'attendance', 'learning', 'agenda', 'communications', 'family'];
    public const ADDONS = ['admissions', 'finance', 'assessments', 'reports', 'library', 'campus', 'workspace_reporting'];
    public const LABELS = ['people' => 'People', 'academics' => 'Academic setup', 'attendance' => 'Attendance',
        'learning' => 'Learning', 'agenda' => 'Agenda', 'communications' => 'Communications', 'family' => 'Family',
        'admissions' => 'Admissions', 'finance' => 'Finance', 'assessments' => 'Assessments', 'reports' => 'Report cards',
        'library' => 'Library', 'campus' => 'Campus', 'workspace_reporting' => 'Connected workspace reports'];

    public static function subscription(int $tenant): array
    {
        $row = db_connect()->table('tenant_module_access')->where('tenant_id', $tenant)->get()->getRowArray();
        if (!$row) return ['plan' => 'basic', 'addons' => [], 'expires_at' => null, 'revision' => 0];
        return ['plan' => $row['plan'], 'addons' => json_decode($row['addons'], true, 512, JSON_THROW_ON_ERROR),
            'expires_at' => $row['expires_at'], 'revision' => (int) $row['revision']];
    }

    public static function describe(int $tenant): array
    {
        $subscription = self::subscription($tenant);
        $expired = $subscription['expires_at'] !== null && $subscription['expires_at'] <= gmdate('Y-m-d H:i:s');
        $effective = $expired ? 'basic' : $subscription['plan'];
        $paid = match ($effective) {
            'trial', 'legacy_all', 'enterprise' => self::ADDONS,
            'growth' => ['admissions', 'finance', 'assessments', 'reports'],
            default => [],
        };
        if (!$expired) $paid = array_values(array_unique([...$paid, ...$subscription['addons']]));
        $modules = [];
        foreach (self::LABELS as $key => $label) $modules[] = ['key' => $key, 'label' => $label,
            'basic' => in_array($key, self::CORE, true), 'enabled' => in_array($key, [...self::CORE, ...$paid], true)];
        return ['subscription' => $subscription, 'effective_plan' => $effective, 'expired' => $expired, 'modules' => $modules];
    }

    public static function enabled(int $tenant, string $module): bool
    {
        foreach (self::describe($tenant)['modules'] as $entry) if ($entry['key'] === $module) return $entry['enabled'];
        return false;
    }

    public static function forController(string $controller): ?string
    {
        $name = substr($controller, strrpos($controller, '\\') + 1);
        return match ($name) {
            'LearningCompanionController', 'LearningHelpController', 'AssignmentDraftsController', 'LessonStudyController', 'DailyStudyPlanController','QuestionBanksController' => 'learning',
            'StudentsController' => 'people',
            'FeePlansController', 'FeesController', 'FeeReportsController', 'PaymentLedgerController', 'PaymentReceiptsController' => 'finance',
            'LibraryController', 'LibraryReportsController' => 'library', 'CampusController' => 'campus',
            'AdmissionCoursesController','AdmissionsController','EnquiriesController' => 'admissions', 'ReportCardsController' => 'reports',
            'QuizzesController' => 'assessments', 'WorkspaceReportingController' => 'workspace_reporting', default => null,
        };
    }

    public static function forPath(string $path): ?string
    {
        $path = rawurldecode($path);
        $path = trim(preg_replace('#^(?:index\.php/)?api/v1/#', '', ltrim($path, '/')), '/');
        foreach (['fees' => 'finance', 'library' => 'library', 'campus' => 'campus', 'admissions' => 'admissions',
            'report-cards' => 'reports', 'school-exams' => 'assessments', 'workspace/reporting' => 'workspace_reporting'] as $root => $module) {
            if ($path === $root || str_starts_with($path, $root . '/')) return $module;
        }
        if (preg_match('#^school/(?:exams|exam-attempts)(?:/|$)#', $path)) return 'assessments';
        if (preg_match('#^learning/(?:courses/\d+/quizzes|quizzes/|quiz-attempts/)#', $path)) return 'assessments';
        if (str_starts_with($path, 'library/')) return 'library';
        return null;
    }
}
