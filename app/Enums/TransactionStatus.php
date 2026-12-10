<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TransactionStatus: string implements HasLabel, HasColor
{
    case Completed = 'completed'; // مكتملة ومقيدة
    case Pending = 'pending';     // معلقة
    case Cancelled = 'cancelled'; // ملغاة
    case Reversed = 'reversed';   // معكوسة بقيد عكسي

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Completed => 'مكتملة ومقيدة',
            self::Pending => 'معلقة',
            self::Cancelled => 'ملغاة',
            self::Reversed => 'معكوسة بقيد عكسي',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Completed => 'success',
            self::Pending => 'warning',
            self::Cancelled => 'danger',
            self::Reversed => 'gray',
        };
    }
}
