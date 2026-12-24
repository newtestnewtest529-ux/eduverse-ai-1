<?php

namespace Config;

use CodeIgniter\Config\Filters as BaseFilters;
use App\Filters\ApiAuthFilter;

final class Filters extends BaseFilters
{
    public array $filters = [
        'cors' => ['before' => ['api/v1/*'], 'after' => ['api/v1/*']],
    ];
    // The application serves JSON and static pages. The framework toolbar is not needed.
    public array $required = [
        'before' => ['forcehttps', 'sharedHosting', 'pagecache'],
        'after' => ['pagecache', 'performance', 'sharedHosting'],
    ];

    public array $aliases = [
        'csrf' => \CodeIgniter\Filters\CSRF::class,
        'toolbar' => \CodeIgniter\Filters\DebugToolbar::class,
        'honeypot' => \CodeIgniter\Filters\Honeypot::class,
        'invalidchars' => \CodeIgniter\Filters\InvalidChars::class,
        'secureheaders' => \CodeIgniter\Filters\SecureHeaders::class,
        'cors' => \CodeIgniter\Filters\Cors::class,
        'forcehttps' => \CodeIgniter\Filters\ForceHTTPS::class,
        'pagecache' => \CodeIgniter\Filters\PageCache::class,
        'performance' => \CodeIgniter\Filters\PerformanceMetrics::class,
        'apiAuth' => ApiAuthFilter::class,
        'sharedHosting' => \App\Filters\SharedHostingFilter::class,
    ];
}
