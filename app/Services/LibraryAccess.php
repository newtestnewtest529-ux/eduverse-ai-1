<?php
namespace App\Services;

final class LibraryAccess
{
    public static function manage(array $identity): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin', 'librarian'], true);
    }

    public static function manageFines(array $identity): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true);
    }
}
