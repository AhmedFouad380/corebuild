<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/** How much a notification matters: drives its colour and icon in the bell. */
enum NotificationLevel: string implements HasColor, HasIcon, HasLabel
{
    case Urgent = 'urgent';   // something went wrong or is about to
    case Action = 'action';   // someone has to do something
    case Info = 'info';       // for the record

    public function getLabel(): string
    {
        return match ($this) {
            self::Urgent => 'عاجل',
            self::Action => 'محتاج إجراء',
            self::Info => 'للعلم',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Urgent => 'danger',
            self::Action => 'warning',
            self::Info => 'info',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Urgent => 'heroicon-o-exclamation-triangle',
            self::Action => 'heroicon-o-hand-raised',
            self::Info => 'heroicon-o-information-circle',
        };
    }
}
