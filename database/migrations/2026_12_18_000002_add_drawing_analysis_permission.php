<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Each analysis costs money on the Claude API, so it has its own permission
 * (admins get every permission through the seeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('run_drawing_analysis');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: the permission is harmless without the screens.
    }
};
