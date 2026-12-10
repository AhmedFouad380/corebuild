<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * draft → submitted → approved / rejected → ordered → partially_received → received.
 * Cancelled from draft, submitted or approved while nothing is ordered.
 * From approved on, the status follows the purchase orders (MaterialRequest::refreshStatus()).
 */
enum MaterialRequestStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Submitted => 'مستني الاعتماد',
            self::Approved => 'معتمد – مستني أمر شراء',
            self::Rejected => 'مرفوض',
            self::Ordered => 'اتطلب من المورد',
            self::PartiallyReceived => 'وصل جزء',
            self::Received => 'وصل بالكامل',
            self::Cancelled => 'ملغي',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Submitted => 'warning',
            self::Approved => 'info',
            self::Rejected => 'danger',
            self::Ordered => 'primary',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
        };
    }

    /** Approved and past it: the request is followed by purchase orders. */
    public function isApproved(): bool
    {
        return in_array($this, [self::Approved, self::Ordered, self::PartiallyReceived, self::Received], true);
    }

    /** Counts against the budget quantities (drafts, rejected and cancelled do not). */
    public function isActive(): bool
    {
        return $this === self::Submitted || $this->isApproved();
    }
}
