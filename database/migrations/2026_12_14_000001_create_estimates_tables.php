<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4b of docs/plans/project-items-budget-plan.md: an estimate is a locked, numbered
 * version of a project's items with the price risk reserve and the company fee, which the
 * client approves from the portal. Every figure is a snapshot: later price or item changes
 * never alter an issued estimate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('number')->unique();
            $table->unsignedInteger('version');
            $table->string('status', 30)->default('issued');
            $table->string('pricing_model', 30);

            $table->date('expected_start_date');
            $table->decimal('duration_months', 5, 1);
            $table->decimal('material_risk_percent', 5, 2)->default(0);
            $table->decimal('labor_risk_percent', 5, 2)->default(0);
            $table->decimal('monthly_escalation_percent', 5, 2)->default(0);
            $table->decimal('fee_percent', 5, 2)->default(0);

            $table->decimal('materials_total', 14, 2)->default(0);
            $table->decimal('labor_total', 14, 2)->default(0);
            $table->decimal('cost_total', 14, 2)->default(0);
            $table->decimal('risk_total', 14, 2)->default(0);
            $table->decimal('fee_total', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->unsignedInteger('stale_prices_count')->default(0);

            $table->date('valid_until')->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_ip', 45)->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'version']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('estimate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained('estimates')->cascadeOnDelete();
            $table->foreignId('project_item_id')->nullable()->constrained('project_items')->nullOnDelete();
            $table->string('section', 30)->nullable();
            $table->string('name');
            $table->string('unit', 20);
            $table->decimal('quantity', 12, 3);
            $table->string('craftsman_name')->nullable();
            $table->decimal('materials_total', 14, 2)->default(0);
            $table->decimal('labor_total', 14, 2)->default(0);
            $table->decimal('cost_total', 14, 2)->default(0);
            $table->decimal('months_until_start', 5, 1)->default(0);
            $table->decimal('suggested_risk_percent', 5, 2)->default(0);
            $table->decimal('risk_percent', 5, 2)->default(0);
            $table->boolean('risk_overridden')->default(false);
            $table->string('risk_override_reason')->nullable();
            $table->decimal('risk_amount', 14, 2)->default(0);
            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->decimal('client_total', 14, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('estimate_item_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_item_id')->constrained('estimate_items')->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('name');
            $table->string('unit', 20)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('total', 14, 2);
            $table->decimal('last_invoice_price', 12, 2)->nullable();
            $table->decimal('avg_invoice_price', 12, 2)->nullable();
            $table->decimal('trend_percent', 6, 1)->nullable();
            $table->decimal('risk_percent', 5, 2)->default(0);
            $table->decimal('risk_amount', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('approved_estimate_id')->nullable()->after('project_template_id')
                ->constrained('estimates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_estimate_id');
        });

        Schema::dropIfExists('estimate_item_materials');
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('estimates');
    }
};
