<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum TreasuryType: string implements HasLabel, HasColor, HasIcon
{
    case CashSafe = 'cash_safe';         // خزنة نقدية (كاش)
    case BankAccount = 'bank_account';   // حساب بنكي
    case EWallet = 'e_wallet';           // محفظة إلكترونية
    case PettyCash = 'petty_cash';       // عهدة نقدية

    public function getLabel(): ?string
    {
        return match ($this) {
            self::CashSafe => 'خزنة نقدية (كاش)',
            self::BankAccount => 'حساب بنكي',
            self::EWallet => 'محفظة إلكترونية (إنستاباي / كاش)',
            self::PettyCash => 'عهدة مكتبية / موقع',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::CashSafe => 'success',
            self::BankAccount => 'primary',
            self::EWallet => 'info',
            self::PettyCash => 'warning',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::CashSafe => 'heroicon-o-banknotes',
            self::BankAccount => 'heroicon-o-building-library',
            self::EWallet => 'heroicon-o-device-phone-mobile',
            self::PettyCash => 'heroicon-o-wallet',
        };
    }
}
