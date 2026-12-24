<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class Cors extends BaseConfig
{
    public array $default = [
        'allowedOrigins' => [],
        'allowedOriginsPatterns' => [],
        'supportsCredentials' => false,
        'allowedHeaders' => ['Authorization', 'Content-Type', 'X-Tenant-Slug', 'Accept'],
        'exposedHeaders' => ['Content-Disposition'],
        'allowedMethods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        'maxAge' => 300,
    ];

    public function __construct()
    {
        parent::__construct();
        // Local Metro web access is opt-in and never enables production CORS.
        $this->default['allowedOrigins'] = [];
        $this->default['allowedOriginsPatterns'] = [];
        $this->default['supportsCredentials'] = false;
        if (ENVIRONMENT !== 'development') return;
        foreach (explode(',', (string) env('EDUVERSE_DEV_WEB_ORIGINS', '')) as $value) {
            $origin = rtrim(trim($value), '/');
            $url = parse_url($origin);
            if (!is_array($url) || !in_array($url['scheme'] ?? '', ['http', 'https'], true) || empty($url['host'])
                || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || !empty($url['path'])
                || str_contains($origin, '*') || strlen($origin) > 255) continue;
            $this->default['allowedOrigins'][] = $origin;
        }
        $this->default['allowedOrigins'] = array_values(array_unique($this->default['allowedOrigins']));
    }
}
