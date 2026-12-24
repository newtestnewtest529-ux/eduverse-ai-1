<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;

final class GuardianAccess
{
    public const PERMISSIONS = ['can_view_attendance', 'can_view_academics', 'can_view_fees'];

    public function linkedStudents(array $identity, bool $withPermissions = true): BaseBuilder
    {
        $query = db_connect()->table('student_guardians g')->select('g.student_id')
            ->join('guardian_profiles gp', 'gp.id=g.guardian_id AND gp.tenant_id=g.tenant_id')
            ->where(['g.tenant_id' => $identity['tenant_id'], 'gp.user_id' => $identity['user_id']]);
        if ($withPermissions) $query->select('g.relationship, g.can_view_attendance, g.can_view_academics, g.can_view_fees');
        return $query;
    }

    public function guardianRole(array $identity): bool
    {
        return in_array($identity['role'], ['guardian', 'parent'], true);
    }
}
