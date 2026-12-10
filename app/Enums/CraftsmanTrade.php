<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CraftsmanTrade: string implements HasLabel
{
    case Plumber = 'plumber';
    case Electrician = 'electrician';
    case Painter = 'painter';
    case Tiler = 'tiler';
    case Plasterer = 'plasterer';
    case Mason = 'mason';
    case Carpenter = 'carpenter';
    case Gypsum = 'gypsum';
    case Aluminum = 'aluminum';
    case Marble = 'marble';
    case Insulation = 'insulation';
    case Hvac = 'hvac';
    case Smith = 'smith';
    case Laborer = 'laborer';
    case Other = 'other';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Plumber => 'سباك',
            self::Electrician => 'كهربائي',
            self::Painter => 'نقاش',
            self::Tiler => 'مبلط (سيراميك وبورسلين)',
            self::Plasterer => 'محارجي',
            self::Mason => 'بنّاء',
            self::Carpenter => 'نجار',
            self::Gypsum => 'جبس وجبس بورد',
            self::Aluminum => 'ألوميتال',
            self::Marble => 'رخام وجرانيت',
            self::Insulation => 'عزل',
            self::Hvac => 'تكييف',
            self::Smith => 'حداد',
            self::Laborer => 'عامل / مساعد',
            self::Other => 'أخرى',
        };
    }
}
