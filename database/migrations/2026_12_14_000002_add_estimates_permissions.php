<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Estimates: project managers issue, send and record decisions; clients see the estimates
 * sent to them in the portal and approve them there.
 */
return new class extends Migration
{
    private const GRANTS = [
        'project_manager' => ['view_estimates', 'create_estimates', 'approve_estimates', 'override_estimate_risk'],
        'client' => ['view_estimates'],
    ];

    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        foreach (self::GRANTS as $roleName => $permissions) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()
                ?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: the permissions are harmless without the screens.
    }
};
