<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Company Expense Categories
        Schema::create('company_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 2. Company Expenses (General & Administrative)
        Schema::create('company_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_expense_category_id')->nullable()->constrained('company_expense_categories')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('expense_number', 50)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('expense_date');

            $table->enum('payment_method', ['cash', 'bank_transfer', 'cheque', 'credit_card', 'petty_cash'])->default('cash');
            $table->string('paid_to')->nullable(); // المستلم / المورد / الجهة
            $table->string('invoice_number')->nullable();
            $table->string('receipt_file')->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'rejected'])->default('approved');
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['expense_date', 'status']);
        });

        // 3. User Salary Profile (البيانات المالية والتعاقدية للموظف)
        Schema::create('user_salary_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('job_title')->nullable(); // المسمى الوظيفي
            $table->string('department')->nullable(); // القسم
            $table->date('hire_date')->nullable(); // تاريخ التعيين

            $table->decimal('basic_salary', 12, 2)->default(0.00); // الراتب الأساسي
            $table->decimal('housing_allowance', 12, 2)->default(0.00); // بدل سكن
            $table->decimal('transportation_allowance', 12, 2)->default(0.00); // بدل انتقال
            $table->decimal('other_allowances', 12, 2)->default(0.00); // بدلات أخرى
            $table->decimal('fixed_deductions', 12, 2)->default(0.00); // استقطاعات ثابتة (تأمينات)

            $table->enum('payment_type', ['bank_transfer', 'cash', 'cheque', 'e_wallet'])->default('bank_transfer');
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('iban')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });

        // 4. Employee Advances & Loans (سلف الموظفين)
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('advance_number', 50)->unique();
            $table->decimal('amount', 12, 2); // قيمة السلفة الإجمالية
            $table->date('request_date');
            $table->date('disbursement_date')->nullable(); // تاريخ صرف السلفة
            $table->text('reason')->nullable(); // سبب السلفة

            $table->enum('repayment_type', ['single_payment', 'monthly_installments'])->default('monthly_installments');
            $table->unsignedInteger('installments_count')->default(1); // عدد الأقساط
            $table->decimal('monthly_installment', 12, 2)->default(0.00); // قيمة القسط الشهري
            $table->date('first_deduction_date')->nullable(); // تاريخ بدء الخصم

            $table->decimal('paid_amount', 12, 2)->default(0.00); // المسدد حتى الآن
            $table->decimal('remaining_amount', 12, 2)->default(0.00); // المتبقي

            $table->enum('status', ['pending', 'approved', 'disbursed', 'completed', 'rejected', 'cancelled'])->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });

        // 5. Advance Installments Schedule (جدول أقساط السلفة)
        Schema::create('advance_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_advance_id')->constrained('employee_advances')->cascadeOnDelete();
            $table->unsignedInteger('installment_number');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['pending', 'deducted_from_payroll', 'paid_manually', 'cancelled'])->default('pending');
            $table->date('paid_date')->nullable();
            $table->unsignedBigInteger('payroll_item_id')->nullable(); // ربط بمسير الراتب
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // 6. Monthly Payrolls (مسير الرواتب الشهري العام)
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 50)->unique();
            $table->string('title'); // كشف رواتب شهر 09-2026
            $table->unsignedSmallInteger('month'); // 1 - 12
            $table->unsignedSmallInteger('year'); // 2026
            $table->date('payment_date')->nullable(); // تاريخ الصرف الفعلي

            $table->decimal('total_basic_salaries', 12, 2)->default(0.00);
            $table->decimal('total_allowances', 12, 2)->default(0.00);
            $table->decimal('total_bonuses', 12, 2)->default(0.00); // مكافآت وإضافي
            $table->decimal('total_deductions', 12, 2)->default(0.00); // غياب وجزاءات واستقطاعات
            $table->decimal('total_advance_deductions', 12, 2)->default(0.00); // أقساط سلف مخصومة
            $table->decimal('net_total', 12, 2)->default(0.00); // صافي المستحق الإجمالي

            $table->enum('status', ['draft', 'approved', 'paid', 'cancelled'])->default('draft');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['month', 'year']);
        });

        // 7. Payroll Items (تفاصيل راتب كل موظف في المسير)
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');

            $table->decimal('basic_salary', 12, 2)->default(0.00);
            $table->decimal('housing_allowance', 12, 2)->default(0.00);
            $table->decimal('transportation_allowance', 12, 2)->default(0.00);
            $table->decimal('other_allowances', 12, 2)->default(0.00);
            $table->decimal('total_gross_salary', 12, 2)->default(0.00); // إجمالي الاستحقاقات الأساسية

            $table->decimal('bonus_amount', 12, 2)->default(0.00); // مكافأة / إضافي
            $table->string('bonus_reason')->nullable();

            $table->decimal('fixed_deductions', 12, 2)->default(0.00); // تأمينات واستقطاعات ثابتة
            $table->decimal('penalties_amount', 12, 2)->default(0.00); // جزاءات وغياب
            $table->string('penalties_reason')->nullable();

            $table->decimal('advance_deduction', 12, 2)->default(0.00); // قسط سلفة مخصوم
            $table->decimal('net_salary', 12, 2)->default(0.00); // صافي الراتب النهائي

            $table->enum('status', ['pending', 'paid'])->default('pending');
            $table->date('paid_at')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_receipt')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('advance_installments');
        Schema::dropIfExists('employee_advances');
        Schema::dropIfExists('user_salary_profiles');
        Schema::dropIfExists('company_expenses');
        Schema::dropIfExists('company_expense_categories');
    }
};
