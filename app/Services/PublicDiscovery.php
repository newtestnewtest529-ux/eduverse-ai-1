<?php
namespace App\Services;

final class PublicDiscovery
{
    public static function context(?string $configuredBase = null, ?bool $enabled = null): array
    {
        // Canonical identity comes from deployment configuration, never a request Host header.
        $base = $configuredBase ?? (getenv('EDUVERSE_PUBLIC_URL') ?: (string) config('App')->baseURL);
        $parts = parse_url($base);
        if (!$parts || !filter_var($base, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            $base = 'http://localhost:8080/';
            $parts = parse_url($base);
        }
        $base = rtrim($base, '/') . '/';
        $host = strtolower($parts['host'] ?? '');
        $local = !$host || !str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)
            || preg_match('/(?:^|\.)(?:localhost|local|test|invalid|example|internal)\z/', $host);
        if ($enabled === null) {
            $processSetting = getenv('EDUVERSE_PUBLIC_INDEXING');
            $enabled = (bool) filter_var($processSetting !== false ? $processSetting : env('EDUVERSE_PUBLIC_INDEXING', false), FILTER_VALIDATE_BOOLEAN);
        }
        $indexable = $enabled
            && $parts['scheme'] === 'https' && !$local;
        return ['canonical' => $base, 'indexable' => (bool) $indexable,
            'robots' => $indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow',
            'description' => 'EduVerse AI combines learning delivery and education management for schools, coaching institutes and training centers, with role-based workspaces and optional modules.'];
    }

    public static function faqs(): array
    {
        return [
            ['question' => 'What is EduVerse AI?', 'answer' => 'EduVerse AI is a web-based learning management and education management platform for schools, coaching institutes and training centers. It brings course lessons, assignments, attendance, academic setup and role-based workspaces together.'],
            ['question' => 'Does EduVerse support both schools and coaching institutes?', 'answer' => 'Yes. Schools can organize academic years, classes and sections. Coaching institutes and training centers can organize training cycles, programs and batches. Each institution has its own workspace.'],
            ['question' => 'Which modules are included and which are optional?', 'answer' => 'Basic modules include People, Academic setup, Attendance, Learning, Agenda, Communications and Family. Admissions, Finance, timed quizzes and exams, Report cards, Library, Campus and connected workspace reports depend on the enabled subscription or add-ons. Assignment submission and course gradebooks belong to Learning.'],
            ['question' => 'Can learners study and submit assignments on a phone?', 'answer' => 'Yes. Enrolled learners can use the responsive web interface to read published lessons, play authorized course videos, submit assignment text or files, and review their available results. Native Android and iOS applications are not part of the current release.'],
            ['question' => 'How do live classes and digital boards work?', 'answer' => 'Instructors schedule supported external meeting links and control when learners can request the join link. Digital boards support instructor drawing, saved pages, image and PDF backgrounds, read-only learner viewing and PNG export. Automatic audio or video recording and collaborative learner drawing are not connected.'],
            ['question' => 'How is access separated between institutions and roles?', 'answer' => 'Records are scoped to their institution workspace and checked against the signed-in role. Instructors access assigned teaching records. Guardians access linked learners according to permissions granted by the institution. Subscription access is checked by the API.'],
            ['question' => 'Can I try EduVerse without creating an account?', 'answer' => 'Yes. Public school, coaching institute and training center sample workspaces use fictional records. They let visitors explore example attendance, learning, fee records and family permissions without signing in or changing an institution workspace.'],
        ];
    }

    public static function graph(array $context, array $faqs, ?array $tour = null): array
    {
        $url = $context['canonical'];
        $graph = ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', '@id' => $url . '#organization', 'name' => 'EduVerse AI', 'url' => $url],
            ['@type' => 'WebSite', '@id' => $url . '#website', 'name' => 'EduVerse AI', 'url' => $url, 'inLanguage' => 'en', 'publisher' => ['@id' => $url . '#organization']],
            ['@type' => ['WebPage', 'FAQPage'], '@id' => $url . '#webpage', 'url' => $url, 'name' => 'EduVerse AI | LMS for schools, coaching institutes and training centers', 'description' => $context['description'], 'inLanguage' => 'en', 'isPartOf' => ['@id' => $url . '#website'], 'about' => ['@id' => $url . '#software'], 'mainEntity' => array_map(static fn($faq) => ['@type' => 'Question', 'name' => $faq['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']]], $faqs)],
            ['@type' => 'SoftwareApplication', '@id' => $url . '#software', 'name' => 'EduVerse AI', 'url' => $url, 'applicationCategory' => 'EducationalApplication', 'operatingSystem' => 'Web browser', 'description' => $context['description'], 'publisher' => ['@id' => $url . '#organization'], 'featureList' => ['Institution workspaces with role-based access', 'Course lessons and assignment submission', 'Class and batch attendance', 'Saved digital boards with image and PDF annotation', 'External live-class meeting scheduling', 'Optional admissions, finance, exams and report-card modules']]
        ]];
        if($tour&&$tour['has_video']){
            $videoId=$url.'#product-tour-'.$tour['id'];
            $graph['@graph'][2]['video']=['@id'=>$videoId];
            $graph['@graph'][]=['@type'=>'VideoObject','@id'=>$videoId,'name'=>$tour['title'],'description'=>$tour['body'],'contentUrl'=>isset($tour['video_url']) ? $url.ltrim($tour['video_url'],'/') : $url.'product-tour/'.$tour['id'].'/video','thumbnailUrl'=>$url.'previews/institute-attendance.jpg','datePublished'=>$tour['starts_at'],'duration'=>'PT'.(int)$tour['duration_seconds'].'S','transcript'=>$tour['transcript'],'inLanguage'=>$tour['language']];
        }
        return $graph;
    }
}
