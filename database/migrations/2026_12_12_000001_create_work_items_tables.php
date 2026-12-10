<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 of docs/plans/project-items-budget-plan.md: the work items catalog. A work item
 * ("ceramic floor tiling, per m²") lists the materials one unit consumes (rate + waste) and
 * the labor rate, so its cost follows today's material prices. Estimates (phase 4) use it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->nullable()->unique();
            $table->string('name');
            $table->string('trade', 30)->nullable();
            $table->string('unit', 20);
            $table->decimal('labor_rate', 12, 2)->default(0);
            $table->foreignId('sub_phase_template_id')->nullable()->constrained('sub_phase_templates')->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('work_item_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_item_id')->constrained('work_items')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->decimal('quantity_per_unit', 12, 4);
            $table->decimal('waste_percent', 5, 2)->default(0);
            $table->string('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['work_item_id', 'material_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_item_materials');
        Schema::dropIfExists('work_items');
    }
};
