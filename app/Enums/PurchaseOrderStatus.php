<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * draft → sent → partially_received → received. Cancelled from any status but received;
 * a cancelled order keeps what was already received.
 */
enum PurchaseOrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Sent => 'اتبعت للمورد',
            self::PartiallyReceived => 'وصل جزء',
            self::Received => 'وصل بالكامل',
            self::Cancelled => 'ملغي',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Sent => 'info',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
        };
    }

    /** Sent to the supplier and not cancelled: goods can arrive. */
    public function isOpen(): bool
    {
        return $this === self::Sent || $this === self::PartiallyReceived;
    }

    /** Money is held for it in the budget until invoiced. */
    public function commits(): bool
    {
        return $this !== self::Draft;
    }
}
