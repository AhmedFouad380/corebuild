<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Detailed schedule: each project item gets a start, a duration (quantity ÷ the crew's daily
 * output) and the item it waits for. Approving it completes the "detailed schedule" stage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_items', function (Blueprint $table) {
            $table->decimal('daily_output', 10, 2)->nullable()->after('labor_rate');
        });

        Schema::table('project_items', function (Blueprint $table) {
            $table->date('planned_start')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->foreignId('depends_on_id')->nullable()->constrained('project_items')->nullOnDelete();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('schedule_approved_at')->nullable();
            $table->foreignId('schedule_approved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        (new RolesAndPermissionsSeeder)->run();
        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('manage_project_schedule');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_approved_by');
            $table->dropColumn('schedule_approved_at');
        });
        Schema::table('project_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depends_on_id');
            $table->dropColumn(['planned_start', 'duration_days']);
        });
        Schema::table('work_items', fn (Blueprint $table) => $table->dropColumn('daily_output'));
    }
};
