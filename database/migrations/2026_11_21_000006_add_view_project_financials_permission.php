<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Project money figures (totals, supervision fee rate and amounts, custody balance) now need
 * view_project_financials. Admin gets it through the seeder and project managers keep it;
 * supervisors and workers no longer see these figures.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('view_project_financials');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: removing it would hide project figures from project managers.
    }
};
