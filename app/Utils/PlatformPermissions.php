<?php

namespace App\Utils;

/**
 * Abilities that belong to the platform owner only. They are granted by
 * config('constants.administrator_usernames') in AuthServiceProvider's Gate::before —
 * never by a permission row. If a row with one of these names existed, Spatie's permission
 * check would grant it to any role holding it, so such rows must never be created or assigned.
 */
class PlatformPermissions
{
    public const RESERVED = ['superadmin', 'backup', 'manage_modules'];

    public static function isReserved($name): bool
    {
        return in_array(strtolower(trim((string) $name)), self::RESERVED, true);
    }

    /** Drop reserved names from permission input (roles forms, imports). */
    public static function filter($permissions): array
    {
        return array_values(array_filter((array) $permissions, fn ($p) => ! self::isReserved($p)));
    }
}
