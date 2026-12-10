<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Project bill of quantities: project managers build it, supervisors see the items and the
 * materials they need (money still needs view_project_financials).
 */
return new class extends Migration
{
    private const GRANTS = [
        'project_manager' => ['view_project_items', 'manage_project_items'],
        'supervisor' => ['view_project_items'],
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
