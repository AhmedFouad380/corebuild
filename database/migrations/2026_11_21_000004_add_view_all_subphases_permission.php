<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Inside a project, sub-phases are now limited to the user's own assignments unless they
 * hold view_all_subphases. Admin gets it through the seeder; project managers and
 * supervisors keep seeing every sub-phase. Workers only see the ones assigned to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        Role::whereIn('name', ['project_manager', 'supervisor'])->where('guard_name', 'web')->get()
            ->each->givePermissionTo('view_all_subphases');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: removing it would hide sub-phases from managers and supervisors.
    }
};
