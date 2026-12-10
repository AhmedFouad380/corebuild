<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the price-book, supplier and craftsmen permissions (admin gets them through the
 * seeder) and grants the defaults to existing roles, which the seeder leaves untouched.
 */
return new class extends Migration
{
    private const GRANTS = [
        'project_manager' => [
            'view_materials', 'manage_materials',
            'view_suppliers', 'manage_suppliers',
            'view_craftsmen', 'manage_craftsmen',
        ],
        'supervisor' => ['view_materials', 'view_suppliers', 'view_craftsmen'],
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
