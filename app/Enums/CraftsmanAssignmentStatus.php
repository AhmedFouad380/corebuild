<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CraftsmanAssignmentStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';       // متفق عليه ولسه مانزلش الموقع
    case Active = 'active';         // شغال في الموقع
    case Completed = 'completed';   // خلّص واستلمنا منه
    case Cancelled = 'cancelled';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Planned => 'مخطط',
            self::Active => 'شغال حالياً',
            self::Completed => 'خلّص',
            self::Cancelled => 'ملغي',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Active => 'info',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Statuses that occupy the craftsman's time (used for overlap warnings). */
    public static function occupying(): array
    {
        return [self::Planned, self::Active];
    }
}
