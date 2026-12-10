<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum TreasuryPurpose: string implements HasLabel, HasColor, HasIcon
{
    case CompanyMain = 'company_main';       // خزينة الشركة ورأس المال والأرباح
    case ClientCustody = 'client_custody';   // خزينة عهد ومشاريع العملاء
    case PettyCash = 'petty_cash';           // عهدة نقدية للموقع / المكتب
    case BankAccount = 'bank_account';       // حساب بنكي

    public function getLabel(): ?string
    {
        return match ($this) {
            self::CompanyMain => 'خزينة الشركة ورأس المال والأرباح',
            self::ClientCustody => 'خزينة عهد ومشاريع العملاء',
            self::PettyCash => 'عهدة نقدية للموقع / المكتب',
            self::BankAccount => 'حساب بنكي',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::CompanyMain => 'success',
            self::ClientCustody => 'warning',
            self::PettyCash => 'info',
            self::BankAccount => 'primary',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::CompanyMain => 'heroicon-o-building-library',
            self::ClientCustody => 'heroicon-o-shield-check',
            self::PettyCash => 'heroicon-o-wallet',
            self::BankAccount => 'heroicon-o-credit-card',
        };
    }
}
