<?php

namespace Database\Seeders;

use App\Models\CompanyExpenseCategory;
use App\Models\CompanyExpense;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\User;
use App\Models\UserSalaryProfile;
use Illuminate\Database\Seeder;

class CompanyFinancialsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Company Expense Categories
        $categories = [
            ['name' => 'إيجارات مقرات ومستودعات', 'code' => 'RENT', 'description' => 'إيجار المقر الرئيسي، المكاتب، ومخازن المعدات'],
            ['name' => 'مرافق وفواتير (كهرباء / مياه / إنترنت)', 'code' => 'UTIL', 'description' => 'فواتير استهلاك الكهرباء والمياه والاتصالات السلكية واللاسلكية'],
            ['name' => 'أدوات مكتبية ومستلزمات حاسوب', 'code' => 'OFFICE', 'description' => 'أوراق، أحبار، برمجيات، وأجهزة مكتبية'],
            ['name' => 'تسويق وإعلانات واستقطاب عملاء', 'code' => 'MKT', 'description' => 'إعلانات السوشيال ميديا، الحملات التسويقية، والمطبوعات'],
            ['name' => 'ضيافة وبوفيه ونظافة المقر', 'code' => 'HOSP', 'description' => 'مستلزمات البوفيه، المشروبات، ومنتجات النظافة'],
            ['name' => 'صيانة وتشغيل أصول الشركة', 'code' => 'MAINT', 'description' => 'صيانة سيارات الشركة، أجهزة التكييف، والأجهزة الإلكترونية'],
            ['name' => 'رسوم حكومية ورخص وضرائب', 'code' => 'GOV', 'description' => 'تجديد السجلات، الاشتراكات المهنية، والرسوم النظامية'],
            ['name' => 'مصروفات بنكية وتمويلية', 'code' => 'BANK', 'description' => 'رسوم الحسابات والتحويلات البنكية'],
        ];

        foreach ($categories as $cat) {
            CompanyExpenseCategory::firstOrCreate(
                ['name' => $cat['name']],
                $cat
            );
        }

        // 2. Setup Salary Profiles for existing users (Supervisor & Worker)
        $supervisor = User::where('email', 'engineer@construction.com')->first();
        if ($supervisor) {
            UserSalaryProfile::updateOrCreate(
                ['user_id' => $supervisor->id],
                [
                    'job_title' => 'مهندس موقع ومشرف تنفيذي',
                    'department' => 'الإدارة الهندسية والمشاريع',
                    'hire_date' => now()->subMonths(6),
                    'basic_salary' => 12000.00,
                    'housing_allowance' => 1500.00,
                    'transportation_allowance' => 1500.00,
                    'other_allowances' => 500.00,
                    'fixed_deductions' => 800.00,
                    'payment_type' => 'bank_transfer',
                    'bank_name' => 'البنك الأهلي المصري',
                    'account_number' => '100293848123',
                    'iban' => 'EG380002000100293848123000',
                    'is_active' => true,
                ]
            );
        }

        $worker = User::where('email', 'worker@construction.com')->first();
        if ($worker) {
            UserSalaryProfile::updateOrCreate(
                ['user_id' => $worker->id],
                [
                    'job_title' => 'فني تنفيذ وتشطيبات',
                    'department' => 'قسم التشغيل والتنفيذ',
                    'hire_date' => now()->subMonths(4),
                    'basic_salary' => 7000.00,
                    'housing_allowance' => 0.00,
                    'transportation_allowance' => 1000.00,
                    'other_allowances' => 0.00,
                    'fixed_deductions' => 300.00,
                    'payment_type' => 'cash',
                    'is_active' => true,
                ]
            );
        }

        $admin = User::where('email', 'admin@construction.com')->first();
        if ($admin) {
            UserSalaryProfile::updateOrCreate(
                ['user_id' => $admin->id],
                [
                    'job_title' => 'المدير العام والتنفيذي',
                    'department' => 'الإدارة العليا',
                    'hire_date' => now()->subYears(2),
                    'basic_salary' => 25000.00,
                    'housing_allowance' => 3000.00,
                    'transportation_allowance' => 2000.00,
                    'other_allowances' => 0.00,
                    'fixed_deductions' => 1500.00,
                    'payment_type' => 'bank_transfer',
                    'bank_name' => 'CIB البنك التجاري الدولي',
                    'account_number' => '9988776655',
                    'is_active' => true,
                ]
            );
        }

        // 3. Sample Company Expenses
        $rentCat = CompanyExpenseCategory::where('code', 'RENT')->first();
        $utilCat = CompanyExpenseCategory::where('code', 'UTIL')->first();

        if ($rentCat && $admin) {
            CompanyExpense::firstOrCreate(
                ['expense_number' => 'CEXP-202609-0001'],
                [
                    'company_expense_category_id' => $rentCat->id,
                    'created_by' => $admin->id,
                    'approved_by' => $admin->id,
                    'title' => 'إيجار مقر الشركة الرئيسي لشهر سبتمبر',
                    'description' => 'إيجار المقر الإداري بالتجمع الخامس',
                    'amount' => 18000.00,
                    'expense_date' => now()->startOfMonth(),
                    'payment_method' => 'bank_transfer',
                    'paid_to' => 'شركة القاهرة للعقارات',
                    'invoice_number' => 'RENT-SEP-26',
                    'status' => 'approved',
                    'approved_at' => now()->startOfMonth(),
                ]
            );
        }

        if ($utilCat && $admin) {
            CompanyExpense::firstOrCreate(
                ['expense_number' => 'CEXP-202609-0002'],
                [
                    'company_expense_category_id' => $utilCat->id,
                    'created_by' => $admin->id,
                    'approved_by' => $admin->id,
                    'title' => 'فاتورة الإنترنت السريع وشبكة المقر',
                    'description' => 'باقة WE فايبر للشركات',
                    'amount' => 1250.00,
                    'expense_date' => now()->subDays(5),
                    'payment_method' => 'credit_card',
                    'paid_to' => 'الشركة المصرية للاتصالات WE',
                    'status' => 'approved',
                    'approved_at' => now()->subDays(5),
                ]
            );
        }

        // 4. Sample Advance for Worker
        if ($worker && $admin) {
            $advance = EmployeeAdvance::firstOrCreate(
                ['advance_number' => 'ADV-202609-0001'],
                [
                    'user_id' => $worker->id,
                    'created_by' => $admin->id,
                    'approved_by' => $admin->id,
                    'amount' => 3000.00,
                    'request_date' => now()->subDays(15),
                    'disbursement_date' => now()->subDays(14),
                    'reason' => 'ظروف عائلية طارئة ومصاريف دراسية',
                    'repayment_type' => 'monthly_installments',
                    'installments_count' => 3,
                    'monthly_installment' => 1000.00,
                    'first_deduction_date' => now()->startOfMonth(),
                    'paid_amount' => 0.00,
                    'remaining_amount' => 3000.00,
                    'status' => 'disbursed',
                    'approved_at' => now()->subDays(14),
                ]
            );

            if ($advance->installments()->count() === 0) {
                $advance->generateInstallments();
            }
        }
    }
}
