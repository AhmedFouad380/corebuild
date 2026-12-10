<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work items get a BOQ section and the project types they apply to, and a project gets its
 * own list of work items (its bill of quantities): quantity, craftsman, and a copy of the
 * catalog materials with the price used, so later catalog edits never change a project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_items', function (Blueprint $table) {
            $table->string('section', 30)->nullable()->after('trade')->index();
            // Empty / null = every project type.
            $table->json('project_types')->nullable()->after('section');
        });

        Schema::create('project_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('work_item_id')->nullable()->constrained('work_items')->nullOnDelete();
            $table->foreignId('project_sub_phase_id')->nullable()->constrained('project_sub_phases')->nullOnDelete();
            $table->foreignId('craftsman_id')->nullable()->constrained('craftsmen')->nullOnDelete();
            $table->string('section', 30)->nullable();
            $table->string('name');
            $table->string('unit', 20);
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('labor_rate', 12, 2)->default(0);
            $table->decimal('labor_total', 14, 2)->default(0);
            $table->decimal('materials_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'section']);
        });

        Schema::create('project_item_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_item_id')->constrained('project_items')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->decimal('quantity_per_unit', 12, 4);
            $table->decimal('waste_percent', 5, 2)->default(0);
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->timestamp('price_at')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->string('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['material_id', 'project_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_item_materials');
        Schema::dropIfExists('project_items');

        Schema::table('work_items', function (Blueprint $table) {
            $table->dropIndex(['section']);
            $table->dropColumn(['section', 'project_types']);
        });
    }
};
