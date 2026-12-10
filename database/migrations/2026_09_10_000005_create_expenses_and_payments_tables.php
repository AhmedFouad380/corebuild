<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('project_phase_id')->nullable()->constrained('project_phases')->nullOnDelete();
            $table->foreignId('project_sub_phase_id')->nullable()->constrained('project_sub_phases')->nullOnDelete();
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');

            $table->string('title');
            $table->text('description')->nullable();
            $table->string('vendor_name')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('expense_date');

            $table->decimal('amount', 12, 2);
            $table->decimal('management_fee_rate', 5, 2)->default(0.00);
            $table->decimal('management_fee_amount', 12, 2)->default(0.00);
            $table->decimal('total_amount_billed', 12, 2)->default(0.00);

            $table->enum('payment_source', ['client_custody', 'company_fund', 'supervisor_pocket'])->default('client_custody');
            $table->enum('status', ['draft', 'pending_review', 'approved', 'rejected'])->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->string('invoice_receipt_file')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'expense_date']);
        });

        Schema::create('client_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('received_by')->constrained('users');

            $table->string('payment_reference')->unique();
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
            $table->enum('payment_method', ['cash', 'bank_transfer', 'cheque', 'online'])->default('bank_transfer');
            $table->string('bank_reference')->nullable();
            $table->text('notes')->nullable();
            $table->string('receipt_attachment')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'payment_date']);
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('claim_number')->unique();
            $table->string('title');
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();

            $table->decimal('subtotal_expenses', 12, 2)->default(0.00);
            $table->decimal('total_management_fee', 12, 2)->default(0.00);
            $table->decimal('grand_total', 12, 2)->default(0.00);
            $table->decimal('deducted_from_advance', 12, 2)->default(0.00);
            $table->decimal('remaining_payable', 12, 2)->default(0.00);

            $table->enum('status', ['draft', 'sent_to_client', 'approved_by_client', 'settled'])->default('draft');
            $table->string('pdf_summary_path')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_claim_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->cascadeOnDelete();
            $table->foreignId('project_expense_id')->constrained('project_expenses')->cascadeOnDelete();
            $table->decimal('billed_amount', 12, 2);
            $table->decimal('billed_fee', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claim_items');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('client_payments');
        Schema::dropIfExists('project_expenses');
        Schema::dropIfExists('expense_categories');
    }
};
