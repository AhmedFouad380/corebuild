<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Craftsman scheduling on projects: project managers plan it, supervisors see who is coming
 * to their site and when (the agreed amounts still need view_project_financials).
 */
return new class extends Migration
{
    private const GRANTS = [
        'project_manager' => ['view_craftsman_assignments', 'manage_craftsman_assignments'],
        'supervisor' => ['view_craftsman_assignments'],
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
