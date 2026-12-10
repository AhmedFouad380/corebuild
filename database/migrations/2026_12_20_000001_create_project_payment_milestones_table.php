<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stage payments: each milestone is an amount due before a stage (sub-phase) can start.
 * Design fees are company revenue, so a collected milestone posts to the company treasury,
 * not to the client's custody balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('design_fee', 12, 2)->nullable()->after('area_m2');
        });

        Schema::create('project_payment_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_sub_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->decimal('amount', 12, 2);
            $table->boolean('is_site_visit')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->date('paid_at')->nullable();
            $table->foreignId('treasury_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('receipt_attachment')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('override_at')->nullable();
            $table->text('override_reason')->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'sort_order']);
        });

        (new RolesAndPermissionsSeeder)->run();

        Role::where('name', 'project_manager')->where('guard_name', 'web')->first()
            ?->givePermissionTo('manage_payment_milestones');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('project_payment_milestones');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('design_fee'));
    }
};
