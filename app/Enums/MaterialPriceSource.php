<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MaterialPriceSource: string implements HasLabel, HasColor
{
    case Invoice = 'invoice';              // من فاتورة مشروع معتمدة (تلقائي)
    case SupplierQuote = 'supplier_quote'; // عرض سعر من مورد
    case MarketSurvey = 'market_survey';   // معاينة / سؤال في السوق
    case Manual = 'manual';                // تحديث يدوي

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Invoice => 'فاتورة معتمدة',
            self::SupplierQuote => 'عرض سعر مورد',
            self::MarketSurvey => 'سعر سوق',
            self::Manual => 'تحديث يدوي',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Invoice => 'success',
            self::SupplierQuote => 'info',
            self::MarketSurvey => 'warning',
            self::Manual => 'gray',
        };
    }

    /**
     * Sources a user may enter by hand. Invoice prices only come from approved expenses.
     *
     * @return array<string, string>
     */
    public static function manualOptions(): array
    {
        $options = [];

        foreach ([self::SupplierQuote, self::MarketSurvey, self::Manual] as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
