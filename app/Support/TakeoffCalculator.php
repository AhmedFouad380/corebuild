<?php

namespace App\Support;

use App\Enums\MaterialUnit;
use App\Enums\TakeoffBasis;
use App\Enums\TakeoffOpeningKind;

/**
 * The takeoff arithmetic on plain arrays, so the form (live, unsaved state) and
 * TakeoffService (saved records) compute the same numbers.
 *
 * A space: ['length', 'width', 'height', 'area', 'perimeter', 'count'].
 * An opening as it affects a space: ['kind', 'width', 'height', 'sill_height', 'total']
 * where total is how many of it there are across every instance of the space.
 */
class TakeoffCalculator
{
    public static function floorArea(array $space): float
    {
        if (filled($space['area'] ?? null)) {
            return max(0, (float) $space['area']);
        }

        return max(0, (float) ($space['length'] ?? 0)) * max(0, (float) ($space['width'] ?? 0));
    }

    public static function perimeter(array $space): float
    {
        if (filled($space['perimeter'] ?? null)) {
            return max(0, (float) $space['perimeter']);
        }

        $length = (float) ($space['length'] ?? 0);
        $width = (float) ($space['width'] ?? 0);

        return $length > 0 && $width > 0 ? 2 * ($length + $width) : 0.0;
    }

    public static function count(array $space): int
    {
        return max(1, (int) ($space['count'] ?? 1));
    }

    /**
     * Quantity of one takeoff line across every instance of the space.
     *
     * @param  array{basis: TakeoffBasis|string|null, from_height?: mixed, to_height?: mixed, quantity?: mixed}  $line
     * @param  list<array{kind: TakeoffOpeningKind|string|null, width: mixed, height: mixed, sill_height?: mixed, total: int|float}>  $openings
     */
    public static function lineQuantity(array $space, array $line, array $openings = []): float
    {
        $basis = $line['basis'] instanceof TakeoffBasis ? $line['basis'] : TakeoffBasis::tryFrom((string) ($line['basis'] ?? ''));
        $count = static::count($space);

        $quantity = match ($basis) {
            TakeoffBasis::FloorArea, TakeoffBasis::CeilingArea => static::floorArea($space) * $count,
            TakeoffBasis::Perimeter => static::perimeter($space) * $count,
            TakeoffBasis::PerimeterNet => static::perimeter($space) * $count - static::doorWidths($openings),
            TakeoffBasis::WallArea => static::wallBandArea($space, $line['from_height'] ?? null, $line['to_height'] ?? null, $openings),
            TakeoffBasis::Fixed => (float) ($line['quantity'] ?? 0) * $count,
            null => 0.0,
        };

        return round(max(0, $quantity), 3);
    }

    /**
     * Wall area between two heights for every instance of the space, less the part of each
     * opening that falls inside that band.
     */
    public static function wallBandArea(array $space, mixed $from, mixed $to, array $openings = []): float
    {
        $height = (float) ($space['height'] ?? 0);
        $bottom = max(0, (float) ($from ?? 0));
        $top = filled($to) ? (float) $to : $height;

        if ($height > 0) {
            $top = min($top, $height);
        }

        if ($top <= $bottom) {
            return 0.0;
        }

        $gross = static::perimeter($space) * ($top - $bottom) * static::count($space);

        $deducted = 0.0;
        foreach ($openings as $opening) {
            $sill = max(0, (float) ($opening['sill_height'] ?? 0));
            $overlap = min($top, $sill + (float) $opening['height']) - max($bottom, $sill);

            if ($overlap > 0) {
                $deducted += (float) $opening['width'] * $overlap * (float) $opening['total'];
            }
        }

        return round(max(0, $gross - $deducted), 3);
    }

    /**
     * Quantity of the door/window item itself: by area, by width or by count, following the
     * item's unit.
     */
    public static function openingQuantity(array $opening, ?MaterialUnit $unit, int $spaceCount = 1): float
    {
        $total = max(1, (int) ($opening['count'] ?? 1)) * max(1, $spaceCount);

        $quantity = match ($unit) {
            MaterialUnit::SquareMeter => (float) $opening['width'] * (float) $opening['height'] * $total,
            MaterialUnit::LinearMeter => (float) $opening['width'] * $total,
            default => $total,
        };

        return round($quantity, 3);
    }

    /**
     * Short Arabic description of how a line is measured ("حوائط من 0 لـ 2.40 م").
     */
    public static function describe(array $line): string
    {
        $basis = $line['basis'] instanceof TakeoffBasis ? $line['basis'] : TakeoffBasis::tryFrom((string) ($line['basis'] ?? ''));

        if ($basis === TakeoffBasis::WallArea && (filled($line['from_height'] ?? null) || filled($line['to_height'] ?? null))) {
            $from = static::format((float) ($line['from_height'] ?? 0));
            $to = filled($line['to_height'] ?? null) ? static::format((float) $line['to_height']).' م' : 'السقف';

            return "الحوائط من {$from} لـ {$to}";
        }

        return $basis?->getLabel() ?? '—';
    }

    public static function format(float $value, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ','), '0'), '.') ?: '0';
    }

    private static function doorWidths(array $openings): float
    {
        $width = 0.0;

        foreach ($openings as $opening) {
            $kind = $opening['kind'] instanceof TakeoffOpeningKind ? $opening['kind'] : TakeoffOpeningKind::tryFrom((string) ($opening['kind'] ?? ''));

            if ($kind?->cutsSkirting()) {
                $width += (float) $opening['width'] * (float) $opening['total'];
            }
        }

        return $width;
    }
}
