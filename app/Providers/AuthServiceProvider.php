<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        'App\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Platform-only abilities are decided by the administrator usernames below, never by a
        // permission row (Spatie would grant such a row to every role holding it).
        \Spatie\Permission\Models\Permission::creating(function ($permission) {
            if (\App\Utils\PlatformPermissions::isReserved($permission->name)) {
                \Log::warning('Blocked creating reserved permission', ['name' => $permission->name, 'user_id' => auth()->id()]);

                return false;
            }
        });

        Gate::before(function ($user, $ability) {
            $administrator_usernames = array_filter(array_map('trim', explode(',',
                strtolower((string) config('constants.administrator_usernames', '')))));
            if (in_array(strtolower(trim((string) $user->username)), $administrator_usernames, true)) {
                return true;
            }

            if (! in_array($ability, ['backup', 'superadmin', 'manage_modules'], true)
                && $user->hasRole('Admin#'.$user->business_id)) {
                return true;
            }
        });
    }
}
