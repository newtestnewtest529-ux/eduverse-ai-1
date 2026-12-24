<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class InAppAlerts
{
    public static function student(BaseConnection $db, int $tenant, int $student, string $title, string $body): void
    {
        if (!$db->query("INSERT INTO notifications (tenant_id, user_id, title, body, channel, created_at)
            SELECT tenant_id, user_id, ?, ?, 'in_app', ? FROM student_profiles
            WHERE tenant_id=? AND id=? AND user_id IS NOT NULL", [$title, $body, gmdate('Y-m-d H:i:s'), $tenant, $student])) {
            throw new RuntimeException('The notification could not be saved.');
        }
    }
}
