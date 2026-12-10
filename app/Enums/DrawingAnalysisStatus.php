<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DrawingAnalysisStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Imported = 'imported';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Pending => 'في الطابور',
            self::Processing => 'جاري التحليل',
            self::Completed => 'جاهز للمراجعة',
            self::Failed => 'فشل',
            self::Imported => 'اتنقل للاستمارة',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Pending, self::Processing => 'info',
            self::Completed => 'warning',
            self::Failed => 'danger',
            self::Imported => 'success',
        };
    }

    public function isRunning(): bool
    {
        return in_array($this, [self::Pending, self::Processing], true);
    }
}
