<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Project lists are now limited to the user's own projects unless they hold
 * view_all_projects. Admin gets it through the seeder; project managers keep seeing every
 * project, as before. Supervisors and workers are limited to their assignments.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('view_all_projects');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: removing it would hide projects from project managers.
    }
};
