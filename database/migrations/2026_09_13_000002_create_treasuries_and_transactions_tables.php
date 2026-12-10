<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. جدول الخزائن والحسابات المالية للشركة (Treasuries)
        Schema::create('treasuries', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // اسم الخزينة
            $table->string('code')->unique()->nullable(); // TR-COMPANY / TR-CUSTODY
            
            // تخزين كـ string متوافق مع PHP Enum: TreasuryPurpose & TreasuryType
            $table->string('purpose', 50)->default('company_main'); // TreasuryPurpose Enum
            $table->string('type', 30)->default('cash_safe');       // TreasuryType Enum
            
            // بيانات الحساب البنكي / المحفظة
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('iban')->nullable();
            
            // الأرصدة ورأس المال
            $table->decimal('opening_balance', 14, 2)->default(0.00);
            $table->decimal('current_balance', 14, 2)->default(0.00);
            $table->string('currency', 10)->default('EGP');
            
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
        });

        // 2. جدول سجل حركات ومعاملات الخزينة (Treasury Transactions Ledger)
        Schema::create('treasury_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('treasury_id')->constrained('treasuries')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('transaction_number', 50)->unique();
            
            // تخزين كـ string بأطوال محددة لتوافق فهارس MySQL
            $table->string('transaction_type', 50); // TreasuryTransactionType Enum
            $table->string('type', 20);             // TransactionDirection Enum ('inflow' / 'outflow')
            $table->string('status', 20)->default('completed'); // TransactionStatus Enum

            $table->decimal('amount', 14, 2);
            $table->decimal('balance_before', 14, 2);
            $table->decimal('balance_after', 14, 2);

            $table->date('transaction_date');
            $table->string('title');
            $table->text('description')->nullable();

            // الربط بالمعاملات والمشاريع
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->nullableMorphs('sourceable'); // يربط بـ ProjectExpense, ClientPayment, CompanyExpense, Payroll, إلخ

            // الخزينة المقابلة في التحويلات
            $table->foreignId('counterpart_treasury_id')->nullable()->constrained('treasuries')->nullOnDelete();

            $table->string('payment_reference')->nullable();
            $table->string('receipt_file')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['treasury_id', 'transaction_date']);
            $table->index(['transaction_type', 'type']);
            $table->index('project_id');
        });

        // 3. ربط الجداول الحالية بالخزينة (Foreign Keys)
        Schema::table('client_payments', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('client_id')->constrained('treasuries')->nullOnDelete();
        });

        Schema::table('project_expenses', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('expense_category_id')->constrained('treasuries')->nullOnDelete();
        });

        Schema::table('company_expenses', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('company_expense_category_id')->constrained('treasuries')->nullOnDelete();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('reference_number')->constrained('treasuries')->nullOnDelete();
        });

        Schema::table('employee_advances', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('user_id')->constrained('treasuries')->nullOnDelete();
        });

        Schema::table('advance_installments', function (Blueprint $table) {
            $table->foreignId('treasury_id')->nullable()->after('amount')->constrained('treasuries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('advance_installments', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::table('employee_advances', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::table('company_expenses', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::table('project_expenses', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::table('client_payments', function (Blueprint $table) {
            $table->dropForeign(['treasury_id']);
            $table->dropColumn('treasury_id');
        });

        Schema::dropIfExists('treasury_transactions');
        Schema::dropIfExists('treasuries');
    }
};
