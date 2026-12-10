<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 of docs/plans/project-items-budget-plan.md: invoice lines (material x quantity x
 * price), plus the supplier and craftsman an expense was paid to. Approved lines that name a
 * material feed the material price history. Everything is nullable: old expenses keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_expense_id')->constrained('project_expenses')->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('total', 12, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['material_id', 'project_expense_id']);
        });

        Schema::table('project_expenses', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('vendor_name')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('craftsman_id')->nullable()->after('supplier_id')->constrained('craftsmen')->nullOnDelete();
        });

        Schema::table('material_prices', function (Blueprint $table) {
            // nullOnDelete (not cascade) so a removed line shows up as out of sync and is cleaned
            // by ProjectExpense::syncInvoicePrices(), which also refreshes the material's price.
            $table->foreignId('project_expense_item_id')->nullable()->after('project_expense_id')
                ->constrained('project_expense_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_prices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_expense_item_id');
        });

        Schema::table('project_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('craftsman_id');
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::dropIfExists('project_expense_items');
    }
};
