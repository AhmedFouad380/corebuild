<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Authorization is now enforced through policies, so permissions must exist in the database
 * before anyone logs in. This creates any missing permission, gives the admin role all of
 * them, and fills in the default permissions of roles that have none yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // Permissions are kept: removing them would lock users out.
    }
};
