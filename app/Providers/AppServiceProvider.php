<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $role = fn ($user) => strtolower(trim((string) $user->role));

        // true = power user can add, false = admin only can add
        $modules = [
            'category'      => true,
            'enduse'        => true,
            'items'         => true,
            'purpose'       => true,
            'qualifier'     => true,
            'uom'           => true,
            'signatories'   => true,

            'company'       => false,
            'department'    => false,
            'employee'      => false,
            'users'         => false,
        ];

        foreach ($modules as $module => $powerUserCanAdd) {
            Gate::define("$module.add", fn ($user) =>
                $role($user) === 'admin' || ($powerUserCanAdd && $role($user) === 'power user'));
        }

        // edit, delete, approve, decline
        Gate::define('masterfile.manage', fn ($user) => $role($user) === 'admin');
    }
}