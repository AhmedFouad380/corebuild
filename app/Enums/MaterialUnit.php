<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Unit a material is bought and priced in. Work items (phase 3) convert their own unit
 * (m², linear meter...) to these through a consumption rate.
 */
enum MaterialUnit: string implements HasLabel
{
    case SquareMeter = 'm2';
    case LinearMeter = 'linear_m';
    case CubicMeter = 'm3';
    case Piece = 'piece';
    case Bag = 'bag';
    case Kilogram = 'kg';
    case Ton = 'ton';
    case Liter = 'liter';
    case Gallon = 'gallon';
    case Roll = 'roll';
    case Sheet = 'sheet';
    case Box = 'box';
    case Set = 'set';
    case Lump = 'lump';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::SquareMeter => 'متر مربع (م²)',
            self::LinearMeter => 'متر طولي (م.ط)',
            self::CubicMeter => 'متر مكعب (م³)',
            self::Piece => 'قطعة / عدد',
            self::Bag => 'شيكارة / كيس',
            self::Kilogram => 'كيلوجرام',
            self::Ton => 'طن',
            self::Liter => 'لتر',
            self::Gallon => 'جالون / بستلة',
            self::Roll => 'لفة',
            self::Sheet => 'لوح',
            self::Box => 'كرتونة',
            self::Set => 'طقم',
            self::Lump => 'مقطوعية',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::SquareMeter => 'م²',
            self::LinearMeter => 'م.ط',
            self::CubicMeter => 'م³',
            self::Piece => 'عدد',
            self::Bag => 'شيكارة',
            self::Kilogram => 'كجم',
            self::Ton => 'طن',
            self::Liter => 'لتر',
            self::Gallon => 'بستلة',
            self::Roll => 'لفة',
            self::Sheet => 'لوح',
            self::Box => 'كرتونة',
            self::Set => 'طقم',
            self::Lump => 'مقطوعية',
        };
    }
}
