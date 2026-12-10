<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DeliverableStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case WithClient = 'with_client';
    case ChangesRequested = 'changes_requested';
    case AwaitingExtraApproval = 'awaiting_extra_approval';
    case Approved = 'approved';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::WithClient => 'مع العميل',
            self::ChangesRequested => 'مطلوب تعديل',
            self::AwaitingExtraApproval => 'تعديل زيادة – مستني موافقة المدير',
            self::Approved => 'معتمد',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::WithClient => 'info',
            self::ChangesRequested => 'warning',
            self::AwaitingExtraApproval => 'danger',
            self::Approved => 'success',
        };
    }

    /** A new version can be uploaded: nothing sent yet, or the client asked for changes. */
    public function acceptsNewVersion(): bool
    {
        return in_array($this, [self::Draft, self::ChangesRequested], true);
    }
}
