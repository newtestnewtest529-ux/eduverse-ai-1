<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

final class InstitutionProfile
{
    public const KEY = 'institution_profile';

    public static function read(BaseConnection $db, int $tenant): array
    {
        $row = $db->table('tenant_settings')->select('setting_value')
            ->where(['tenant_id' => $tenant, 'setting_key' => self::KEY])->get()->getRowArray();
        return $row ? json_decode($row['setting_value'], true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public static function scheduleTimezone(BaseConnection $db, int $tenant): string
    {
        return (self::read($db, $tenant)['timezone'] ?? '') ?: 'UTC';
    }
}
