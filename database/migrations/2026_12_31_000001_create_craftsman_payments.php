<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a craftsman is paid on a booking: the agreement (total, unit rate and quantity, advance,
 * retention held until handover), then each payment: the advance, progress claims and the
 * final settlement, each with what was due and what he was actually paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('craftsman_assignments', function (Blueprint $table) {
            $table->decimal('unit_rate', 12, 2)->nullable()->after('agreed_amount');
            $table->decimal('agreed_quantity', 12, 3)->nullable()->after('unit_rate');
            $table->decimal('advance_amount', 12, 2)->default(0)->after('agreed_quantity');
            $table->decimal('retention_percent', 5, 2)->default(10)->after('advance_amount');
            $table->foreignId('budget_line_id')->nullable()->after('retention_percent')->constrained()->nullOnDelete();
            $table->decimal('final_amount', 12, 2)->nullable()->after('budget_line_id');
            $table->date('handed_over_at')->nullable()->after('final_amount');
        });

        Schema::create('craftsman_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('craftsman_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('craftsman_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // advance | progress | final
            $table->string('title');
            $table->decimal('progress_percent', 5, 2)->nullable();
            $table->decimal('work_quantity', 12, 3)->nullable();
            $table->decimal('earned_amount', 12, 2)->nullable();
            $table->decimal('due_amount', 12, 2);
            $table->date('due_date');
            $table->string('status', 20)->default('due'); // due | paid | cancelled
            $table->decimal('paid_amount', 12, 2)->nullable();
            $table->date('paid_at')->nullable();
            $table->foreignId('project_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('craftsman_payments');

        Schema::table('craftsman_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_line_id');
            $table->dropColumn(['unit_rate', 'agreed_quantity', 'advance_amount', 'retention_percent', 'final_amount', 'handed_over_at']);
        });
    }
};
