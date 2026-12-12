<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employees on the payroll are their own records, apart from system users: most of them never log
 * in. Advances and payroll lines now belong to an employee. Salary profiles become employees,
 * and any user who already had an advance or a payroll line gets one, so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('national_id', 20)->nullable();
            $table->string('job_title')->nullable();
            $table->string('department')->nullable();
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->decimal('fixed_deductions', 12, 2)->default(0);
            $table->string('payment_method', 20)->default('cash');
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('employee_advances', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->after('id')->constrained('employees');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->after('payroll_id')->constrained('employees');
        });

        $this->moveData();

        Schema::table('employee_advances', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['user_id', 'status']);
        });
        Schema::table('employee_advances', function (Blueprint $table) {
            $table->dropColumn('user_id');
            $table->index(['employee_id', 'status']);
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn('user_id');
        });

        Schema::dropIfExists('user_salary_profiles');
    }

    private function moveData(): void
    {
        $now = now();
        $byUser = [];

        $make = function (int $userId, array $profile = []) use (&$byUser, $now): int {
            if (isset($byUser[$userId])) {
                return $byUser[$userId];
            }

            $name = DB::table('users')->where('id', $userId)->value('name') ?? "موظف #{$userId}";
            $id = DB::table('employees')->insertGetId([
                'code' => 'TMP-'.$userId,
                'name' => $name,
                'job_title' => $profile['job_title'] ?? null,
                'department' => $profile['department'] ?? null,
                'hire_date' => $profile['hire_date'] ?? null,
                'basic_salary' => $profile['basic_salary'] ?? 0,
                'allowances' => (float) ($profile['housing_allowance'] ?? 0) + (float) ($profile['transportation_allowance'] ?? 0) + (float) ($profile['other_allowances'] ?? 0),
                'fixed_deductions' => $profile['fixed_deductions'] ?? 0,
                'payment_method' => $profile['payment_type'] ?? 'cash',
                'bank_name' => $profile['bank_name'] ?? null,
                'account_number' => $profile['account_number'] ?? ($profile['iban'] ?? null),
                'user_id' => $userId,
                'is_active' => (bool) ($profile['is_active'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('employees')->where('id', $id)->update(['code' => sprintf('EMP-%04d', $id)]);

            return $byUser[$userId] = $id;
        };

        if (Schema::hasTable('user_salary_profiles')) {
            foreach (DB::table('user_salary_profiles')->orderBy('id')->get() as $profile) {
                $make((int) $profile->user_id, (array) $profile);
            }
        }

        foreach (['employee_advances', 'payroll_items'] as $table) {
            foreach (DB::table($table)->whereNotNull('user_id')->orderBy('id')->get(['id', 'user_id']) as $row) {
                DB::table($table)->where('id', $row->id)->update(['employee_id' => $make((int) $row->user_id)]);
            }
        }
    }

    public function down(): void
    {
        Schema::create('user_salary_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('job_title')->nullable();
            $table->string('department')->nullable();
            $table->date('hire_date')->nullable();
            $table->decimal('basic_salary', 12, 2)->default(0.00);
            $table->decimal('housing_allowance', 12, 2)->default(0.00);
            $table->decimal('transportation_allowance', 12, 2)->default(0.00);
            $table->decimal('other_allowances', 12, 2)->default(0.00);
            $table->decimal('fixed_deductions', 12, 2)->default(0.00);
            $table->enum('payment_type', ['bank_transfer', 'cash', 'cheque', 'e_wallet'])->default('bank_transfer');
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('iban')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Lines whose employee has no user account can't go back; they are dropped with the column.
        Schema::table('employee_advances', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('payroll_id')->constrained('users');
        });
        foreach (['employee_advances', 'payroll_items'] as $table) {
            DB::table($table)->update([
                'user_id' => DB::raw('(select employees.user_id from employees where employees.id = '.$table.'.employee_id)'),
            ]);
        }
        Schema::table('employee_advances', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropIndex(['employee_id', 'status']);
            $table->dropColumn('employee_id');
            $table->index(['user_id', 'status']);
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropColumn('employee_id');
        });
        Schema::dropIfExists('employees');
    }
};
