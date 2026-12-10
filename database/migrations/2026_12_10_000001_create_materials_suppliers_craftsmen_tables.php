<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of docs/plans/project-items-budget-plan.md: the price book (materials and their
 * price history), suppliers and craftsmen. Nothing here touches existing tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone')->nullable()->index();
            $table->text('address')->nullable();
            $table->string('tax_number')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->nullable()->unique();
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->string('unit', 20);
            $table->string('brand')->nullable();
            $table->text('specification')->nullable();

            // Cached from the latest material_prices row (see MaterialPrice::created).
            $table->decimal('current_price', 12, 2)->nullable();
            $table->string('current_price_source', 30)->nullable();
            $table->timestamp('current_price_at')->nullable();

            // Default price-volatility risk for estimates (phase 4).
            $table->decimal('price_risk_percent', 5, 2)->default(0);

            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('material_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->decimal('unit_price', 12, 2);
            $table->string('source', 30);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('project_expense_id')->nullable()->constrained('project_expenses')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['material_id', 'recorded_at']);
            $table->index(['material_id', 'source', 'recorded_at']);
        });

        Schema::create('craftsmen', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable()->index();
            $table->string('national_id')->nullable();
            $table->string('trade', 30);
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('rate_type', 20)->default('per_unit');
            $table->decimal('default_rate', 12, 2)->default(0);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('craftsmen');
        Schema::dropIfExists('material_prices');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('suppliers');
    }
};
