<?php

namespace Database\Seeders;

use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryTransactionType;
use App\Enums\TreasuryType;
use App\Models\Treasury;
use App\Models\User;
use Illuminate\Database\Seeder;

class TreasuriesSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@construction.com')->first();
        $adminId = $admin ? $admin->id : 1;

        // 1. الخزينة الرئيسية للشركة ورأس المال والأرباح
        $mainTreasury = Treasury::firstOrCreate(
            ['code' => 'TR-COMPANY-MAIN'],
            [
                'name' => 'خزينة الشركة ورأس المال والأرباح',
                'purpose' => TreasuryPurpose::CompanyMain,
                'type' => TreasuryType::CashSafe,
                'opening_balance' => 200000.00,
                'current_balance' => 200000.00,
                'currency' => 'EGP',
                'is_primary' => true,
                'is_active' => true,
                'notes' => 'الخزينة النقدية الرئيسية للشركة لإيداعات رأس المال وصرف المصروفات العامة والرواتب واستقبال أرباح المشاريع.',
            ]
        );

        if ($mainTreasury->transactions()->count() === 0) {
            $mainTreasury->recordTransaction(
                transactionType: TreasuryTransactionType::CapitalDeposit,
                amount: 200000.00,
                title: 'إيداع رأس مال تأسيسي للشركة (الرصيد الافتتاحي)',
                description: 'تمويل رأس المال المبدئي من المالك',
                createdBy: $adminId
            );
        }

        // 2. خزينة عهد ومشاريع العملاء
        Treasury::firstOrCreate(
            ['code' => 'TR-CLIENT-CUSTODY'],
            [
                'name' => 'خزينة عهد ومشاريع العملاء',
                'purpose' => TreasuryPurpose::ClientCustody,
                'type' => TreasuryType::CashSafe,
                'opening_balance' => 0.00,
                'current_balance' => 0.00,
                'currency' => 'EGP',
                'is_primary' => false,
                'is_active' => true,
                'notes' => 'خزينة مخصصة حصراً لاستلام دفعات وعهد العملاء والصرف منها على فواتير وخامات ومصنعيات المشاريع في حدود العهدة.',
            ]
        );

        // 3. حساب بنكي CIB للشركة
        Treasury::firstOrCreate(
            ['code' => 'BANK-CIB-CORP'],
            [
                'name' => 'حساب بنك CIB - الحساب التجاري للشركة',
                'purpose' => TreasuryPurpose::BankAccount,
                'type' => TreasuryType::BankAccount,
                'bank_name' => 'البنك التجاري الدولي CIB',
                'account_number' => '1000-8899-7766',
                'iban' => 'EG9200100088997766000001',
                'opening_balance' => 50000.00,
                'current_balance' => 50000.00,
                'currency' => 'EGP',
                'is_primary' => false,
                'is_active' => true,
                'notes' => 'حساب المعاملات والتحويلات البنكية للمقر الرئيسي.',
            ]
        );
    }
}
