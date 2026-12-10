<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The client portal shows a client the progress and every sub-phase of their own projects
 * (project visibility already limits them to their own). Clients can't reach the admin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Role::where('name', 'client')->where('guard_name', 'web')->first()
            ?->givePermissionTo(['view_project_progress', 'view_all_subphases']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'client')->where('guard_name', 'web')->first()
            ?->revokePermissionTo(['view_project_progress', 'view_all_subphases']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
