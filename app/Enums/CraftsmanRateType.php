<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CraftsmanRateType: string implements HasLabel
{
    case PerUnit = 'per_unit';   // بالمتر / بالوحدة
    case Daily = 'daily';        // يومية
    case LumpSum = 'lump_sum';   // مقطوعية على البند

    public function getLabel(): ?string
    {
        return match ($this) {
            self::PerUnit => 'بالوحدة (متر / عدد)',
            self::Daily => 'يومية',
            self::LumpSum => 'مقطوعية',
        };
    }

    public function rateSuffix(): string
    {
        return match ($this) {
            self::PerUnit => 'ج.م / وحدة',
            self::Daily => 'ج.م / يوم',
            self::LumpSum => 'ج.م',
        };
    }
}
