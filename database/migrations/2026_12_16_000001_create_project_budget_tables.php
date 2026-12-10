<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The project budget, generated from the approved estimate: one line per estimate item with
 * its cost and its share of the price risk reserve (contingency). Spending is tracked by
 * linking expenses, or single invoice lines, to a budget line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('estimate_id')->nullable()->constrained('estimates')->nullOnDelete();
            $table->foreignId('estimate_item_id')->nullable()->constrained('estimate_items')->nullOnDelete();
            $table->foreignId('project_item_id')->nullable()->constrained('project_items')->nullOnDelete();
            $table->foreignId('project_sub_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('craftsman_id')->nullable()->constrained('craftsmen')->nullOnDelete();
            $table->string('section', 30)->nullable();
            $table->string('name');
            $table->string('unit', 20)->nullable();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('materials_budget', 14, 2)->default(0);
            $table->decimal('labor_budget', 14, 2)->default(0);
            $table->decimal('cost_budget', 14, 2)->default(0);       // materials + labor
            $table->decimal('contingency_budget', 14, 2)->default(0); // this line's risk reserve
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'sort_order']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('budget_total', 14, 2)->nullable()->after('approved_estimate_id');
            $table->decimal('contingency_total', 14, 2)->nullable()->after('budget_total');
            $table->timestamp('budget_locked_at')->nullable()->after('contingency_total');
        });

        Schema::table('project_expenses', function (Blueprint $table) {
            $table->foreignId('budget_line_id')->nullable()->after('project_sub_phase_id')->constrained('budget_lines')->nullOnDelete();
        });

        Schema::table('project_expense_items', function (Blueprint $table) {
            $table->foreignId('budget_line_id')->nullable()->after('material_id')->constrained('budget_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_expense_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('budget_line_id'));
        Schema::table('project_expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('budget_line_id'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['budget_total', 'contingency_total', 'budget_locked_at']));
        Schema::dropIfExists('budget_lines');
    }
};
