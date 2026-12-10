<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What the company does for the client on a project: design only, execution only, or both.
 * A design + execution project stays one record from the site visit to handover.
 */
enum ServiceScope: string implements HasLabel
{
    case Design = 'design';
    case Execution = 'execution';
    case DesignExecution = 'design_execution';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Design => 'تصميم',
            self::Execution => 'تنفيذ',
            self::DesignExecution => 'تصميم + تنفيذ',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Design => 'info',
            self::Execution => 'warning',
            self::DesignExecution => 'success',
        };
    }

    public function includesDesign(): bool
    {
        return $this !== self::Execution;
    }

    public function includesExecution(): bool
    {
        return $this !== self::Design;
    }
}
