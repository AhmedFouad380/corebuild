<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TakeoffOpeningKind: string implements HasLabel
{
    case Door = 'door';
    case Window = 'window';
    case Opening = 'opening';   // فتحة من غير باب (أرش)

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Door => 'باب',
            self::Window => 'شباك',
            self::Opening => 'فتحة',
        };
    }

    /** Doors and open passages reach the floor, so they cut the skirting. */
    public function cutsSkirting(): bool
    {
        return $this !== self::Window;
    }
}
