<?php

namespace Modules\NotificationCenter\Services;

/**
 * The platform owner(s), from config('constants.administrator_usernames').
 *
 * Used for settings shared by every business (bot token, shadow recorder switch). Deliberately
 * NOT $user->can('superadmin'): a business admin can create a role holding a permission named
 * "superadmin" through the role form, which would pass that check.
 */
class PlatformAdmin
{
    public static function check($user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }
        $usernames = array_filter(array_map('trim', explode(',',
            strtolower((string) config('constants.administrator_usernames', '')))));

        return in_array(strtolower(trim((string) $user->username)), $usernames, true);
    }
}
