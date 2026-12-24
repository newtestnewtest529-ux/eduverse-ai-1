<?php
namespace App\Services;

final class FinanceAccess
{
    public static function read(array $identity): bool
    {
        return self::manage($identity) || in_array($identity['role'], ['student', 'librarian'], true) || (new GuardianAccess())->guardianRole($identity);
    }

    public static function manage(array $identity): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin', 'accountant'], true);
    }
}
