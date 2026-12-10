<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a takeoff line turns a space's dimensions into a work item quantity.
 */
enum TakeoffBasis: string implements HasLabel
{
    case FloorArea = 'floor_area';          // الطول × العرض
    case CeilingArea = 'ceiling_area';      // نفس مساحة الأرضية
    case WallArea = 'wall_area';            // المحيط × ارتفاع الحزام − الفتحات
    case Perimeter = 'perimeter';           // المحيط (كرانيش، بيت نور)
    case PerimeterNet = 'perimeter_net';    // المحيط − عرض الأبواب (الوزرة)
    case Fixed = 'fixed';                   // كمية ثابتة (نقط، أطقم)

    public function getLabel(): ?string
    {
        return match ($this) {
            self::FloorArea => 'مساحة الأرضية',
            self::CeilingArea => 'مساحة السقف',
            self::WallArea => 'مساحة الحوائط (صافي)',
            self::Perimeter => 'المحيط',
            self::PerimeterNet => 'المحيط ناقص الأبواب',
            self::Fixed => 'كمية ثابتة',
        };
    }

    public function usesBand(): bool
    {
        return $this === self::WallArea;
    }
}
