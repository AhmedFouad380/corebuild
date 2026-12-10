<?php

use Database\Seeders\DesignProjectTemplateSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The takeoff is approved by two parties (site engineer, technical office) before the BOQ.
 * Some stages complete themselves when something happens elsewhere (stage completes_on):
 * the takeoff approved, the estimate approved by the client, the detailed schedule approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // site | office
            $table->foreignId('approved_by')->constrained('users');
            $table->timestamp('approved_at');
            $table->timestamps();

            $table->unique(['project_id', 'role']);
        });

        foreach (['sub_phase_templates', 'project_sub_phases'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('completes_on', 30)->nullable();
            });
        }

        $stages = DB::table('sub_phase_templates')
            ->join('phase_templates', 'phase_templates.id', '=', 'sub_phase_templates.phase_template_id')
            ->join('project_templates', 'project_templates.id', '=', 'phase_templates.project_template_id')
            ->where('project_templates.name', DesignProjectTemplateSeeder::NAME)
            ->pluck('sub_phase_templates.id', 'sub_phase_templates.name');

        foreach (DesignProjectTemplateSeeder::COMPLETION_RULES as $name => $rule) {
            if (isset($stages[$name])) {
                DB::table('sub_phase_templates')->where('id', $stages[$name])->update(['completes_on' => $rule]);
            }
        }

        (new RolesAndPermissionsSeeder)->run();
        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo(['approve_takeoff_site', 'approve_takeoff_office']);
        Role::where('name', 'supervisor')->where('guard_name', 'web')->first()
            ?->givePermissionTo('approve_takeoff_site');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_approvals');

        foreach (['sub_phase_templates', 'project_sub_phases'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('completes_on'));
        }
    }
};
