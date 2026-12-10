<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Progress percentages get their own permission. Until now they followed view_all_subphases,
 * so every role holding that permission receives the new one: nobody gains or loses access.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        Role::where('guard_name', 'web')
            ->whereHas('permissions', fn ($query) => $query->where('name', 'view_all_subphases'))
            ->get()
            ->each->givePermissionTo('view_project_progress');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Kept on purpose: removing it would hide progress from managers and supervisors.
    }
};
