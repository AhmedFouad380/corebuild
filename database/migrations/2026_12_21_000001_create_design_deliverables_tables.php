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
 * Design deliverables (2D plans, 3D renders per space, execution drawings): versions sent to
 * the client, who approves or asks for changes from the portal. Each deliverable has a number
 * of free revisions; more need a manager's approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sub_phase_templates', 'project_sub_phases'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('requires_client_approval')->default(false);
                $table->unsignedSmallInteger('free_revisions')->nullable(); // null = unlimited
                $table->boolean('per_space')->default(false);
            });
        }

        Schema::create('design_deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_sub_phase_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('status', 30)->default('draft');
            $table->unsignedSmallInteger('free_revisions')->nullable();
            $table->unsignedSmallInteger('revisions_used')->default(0);
            $table->unsignedSmallInteger('extra_revisions_approved')->default(0);
            $table->text('staff_note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_sub_phase_id', 'sort_order']);
        });

        Schema::create('design_deliverable_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_deliverable_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_no');
            $table->json('files');
            $table->json('file_names')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_decision', 30)->nullable();
            $table->text('client_comment')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decided_ip', 45)->nullable();
            $table->boolean('is_extra_revision')->default(false);
            $table->foreignId('extra_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('extra_approved_at')->nullable();
            $table->timestamps();

            $table->unique(['design_deliverable_id', 'version_no'], 'deliverable_version_unique');
        });

        // The design template seeded before this migration: its 2D/3D stages need client approval.
        $stages = DB::table('sub_phase_templates')
            ->join('phase_templates', 'phase_templates.id', '=', 'sub_phase_templates.phase_template_id')
            ->join('project_templates', 'project_templates.id', '=', 'phase_templates.project_template_id')
            ->where('project_templates.name', DesignProjectTemplateSeeder::NAME)
            ->pluck('sub_phase_templates.id', 'sub_phase_templates.name');

        foreach (DesignProjectTemplateSeeder::CLIENT_APPROVAL_STAGES as $name => [$freeRevisions, $perSpace]) {
            if (isset($stages[$name])) {
                DB::table('sub_phase_templates')->where('id', $stages[$name])->update([
                    'requires_client_approval' => true,
                    'free_revisions' => $freeRevisions,
                    'per_space' => $perSpace,
                ]);
            }
        }

        (new RolesAndPermissionsSeeder)->run();
        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('manage_design_deliverables');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('design_deliverable_versions');
        Schema::dropIfExists('design_deliverables');

        foreach (['sub_phase_templates', 'project_sub_phases'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['requires_client_approval', 'free_revisions', 'per_space']));
        }
    }
};
