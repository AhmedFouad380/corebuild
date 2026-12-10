<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kinds of spaces in a takeoff. Each one comes with the usual finishes (presetLines) so the
 * engineer starts from a sensible list and edits it.
 */
enum TakeoffSpaceType: string implements HasLabel
{
    case Reception = 'reception';
    case Living = 'living';
    case Bedroom = 'bedroom';
    case Dressing = 'dressing';
    case Bathroom = 'bathroom';
    case Kitchen = 'kitchen';
    case Corridor = 'corridor';
    case Balcony = 'balcony';
    case Other = 'other';
    case General = 'general';   // بنود عامة على المشروع كله (لوحة كهربا، نظافة...)

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Reception => 'ريسبشن / صالة',
            self::Living => 'معيشة',
            self::Bedroom => 'غرفة نوم',
            self::Dressing => 'دريسنج',
            self::Bathroom => 'حمام',
            self::Kitchen => 'مطبخ',
            self::Corridor => 'طرقة / مدخل',
            self::Balcony => 'بلكونة / تراس',
            self::Other => 'أخرى',
            self::General => 'بنود عامة',
        };
    }

    public function hasDimensions(): bool
    {
        return $this !== self::General;
    }

    /**
     * The usual finishes of this kind of space, by catalog code.
     *
     * @return list<array{code: string, basis: TakeoffBasis, from_height?: float, to_height?: float, quantity?: float}>
     */
    public function presetLines(): array
    {
        $dry = fn (int $sockets, int $lights, int $ac, int $data) => array_values(array_filter([
            ['code' => 'WI-PORCELAIN-FLOOR', 'basis' => TakeoffBasis::FloorArea],
            ['code' => 'WI-SKIRTING', 'basis' => TakeoffBasis::PerimeterNet],
            ['code' => 'WI-PAINT-PLASTIC', 'basis' => TakeoffBasis::WallArea],
            ['code' => 'WI-GYPSUM-CEILING', 'basis' => TakeoffBasis::CeilingArea],
            ['code' => 'WI-PAINT-PLASTIC', 'basis' => TakeoffBasis::CeilingArea],
            ['code' => 'WI-GYPSUM-CORNICE', 'basis' => TakeoffBasis::Perimeter],
            $sockets ? ['code' => 'WI-ELEC-POINT', 'basis' => TakeoffBasis::Fixed, 'quantity' => $sockets] : null,
            $lights ? ['code' => 'WI-ELEC-LIGHT', 'basis' => TakeoffBasis::Fixed, 'quantity' => $lights] : null,
            $ac ? ['code' => 'WI-ELEC-AC', 'basis' => TakeoffBasis::Fixed, 'quantity' => $ac] : null,
            $data ? ['code' => 'WI-ELEC-DATA', 'basis' => TakeoffBasis::Fixed, 'quantity' => $data] : null,
        ]));

        return match ($this) {
            self::Reception, self::Living => $dry(6, 6, 1, 1),
            self::Bedroom => $dry(4, 3, 1, 1),
            self::Dressing => $dry(1, 2, 0, 0),
            self::Corridor => [
                ['code' => 'WI-PORCELAIN-FLOOR', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-SKIRTING', 'basis' => TakeoffBasis::PerimeterNet],
                ['code' => 'WI-PAINT-PLASTIC', 'basis' => TakeoffBasis::WallArea],
                ['code' => 'WI-PAINT-PLASTIC', 'basis' => TakeoffBasis::CeilingArea],
                ['code' => 'WI-ELEC-LIGHT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 2],
            ],
            self::Bathroom => [
                ['code' => 'WI-WPROOF', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-TILE-FLOOR', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-TILE-WALL', 'basis' => TakeoffBasis::WallArea],
                ['code' => 'WI-GYPSUM-CEILING', 'basis' => TakeoffBasis::CeilingArea],
                ['code' => 'WI-PAINT-OIL', 'basis' => TakeoffBasis::CeilingArea],
                ['code' => 'WI-BATHROOM-ROUGH', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
                ['code' => 'WI-SANITARY-INSTALL', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
                ['code' => 'WI-HEATER-INSTALL', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
                ['code' => 'WI-ELEC-POINT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 2],
                ['code' => 'WI-ELEC-LIGHT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 2],
            ],
            self::Kitchen => [
                ['code' => 'WI-WPROOF', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-TILE-FLOOR', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-TILE-WALL', 'basis' => TakeoffBasis::WallArea, 'from_height' => 0.85, 'to_height' => 1.5],
                ['code' => 'WI-PAINT-OIL', 'basis' => TakeoffBasis::WallArea, 'from_height' => 1.5],
                ['code' => 'WI-PAINT-OIL', 'basis' => TakeoffBasis::CeilingArea],
                ['code' => 'WI-KITCHEN-ROUGH', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
                ['code' => 'WI-ELEC-POINT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 6],
                ['code' => 'WI-ELEC-LIGHT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 2],
            ],
            self::Balcony => [
                ['code' => 'WI-WPROOF', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-TILE-FLOOR', 'basis' => TakeoffBasis::FloorArea],
                ['code' => 'WI-PAINT-EXT', 'basis' => TakeoffBasis::WallArea],
                ['code' => 'WI-ELEC-LIGHT', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
            ],
            self::General => [
                ['code' => 'WI-ELEC-PANEL', 'basis' => TakeoffBasis::Fixed, 'quantity' => 1],
            ],
            self::Other => [],
        };
    }
}
