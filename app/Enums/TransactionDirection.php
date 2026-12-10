<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TransactionDirection: string implements HasLabel, HasColor
{
    case Inflow = 'inflow';   // وارد (+)
    case Outflow = 'outflow'; // منصرف (-)

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Inflow => 'وارد (+)',
            self::Outflow => 'منصرف (-)',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Inflow => 'success',
            self::Outflow => 'danger',
        };
    }
}
