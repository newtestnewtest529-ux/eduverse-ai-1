<?php
namespace App\Services;

final class WorkspaceLogo
{
    public const KEY = 'workspace_logo';
    public static function read(int $tenant, ?array $profile = null): array
    {
        $row = db_connect()->table('tenant_settings')->where(['tenant_id' => $tenant, 'setting_key' => self::KEY])->get()->getRowArray();
        if ($row) return json_decode($row['setting_value'], true, 512, JSON_THROW_ON_ERROR) + ['source' => 'upload'];
        $profile ??= InstitutionProfile::read(db_connect(), $tenant);
        return ['source' => empty($profile['logo_url']) ? 'none' : 'url', 'url' => $profile['logo_url'] ?? '', 'width' => null, 'height' => null];
    }
}
