<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Work items catalog permissions: project managers manage it, supervisors can look it up.
 */
return new class extends Migration
{
    private const GRANTS = [
        'project_manager' => ['view_work_items', 'manage_work_items'],
        'supervisor' => ['view_work_items'],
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
