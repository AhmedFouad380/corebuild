<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Matches the projects.project_type column values.
 */
enum ProjectType: string implements HasLabel
{
    case Finishing = 'finishing';
    case Construction = 'construction';
    case Renovation = 'renovation';
    case Commercial = 'commercial';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Finishing => 'تشطيب وديكور',
            self::Construction => 'بناء ومقاولات عامة',
            self::Renovation => 'ترميم وتجديد',
            self::Commercial => 'تجاري وإداري',
        };
    }
}
