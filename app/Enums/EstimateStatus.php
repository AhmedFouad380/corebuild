<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EstimateStatus: string implements HasColor, HasLabel
{
    case Issued = 'issued';                         // مقفولة داخلياً، لسه متبعتتش
    case Sent = 'sent';                             // اتبعتت للعميل
    case Approved = 'approved';                     // العميل وافق
    case RevisionRequested = 'revision_requested';  // العميل طلب تعديل
    case Rejected = 'rejected';                     // العميل رفض
    case Superseded = 'superseded';                 // اتلغت بنسخة أحدث

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Issued => 'صادرة (لم ترسل)',
            self::Sent => 'بانتظار موافقة العميل',
            self::Approved => 'معتمدة من العميل',
            self::RevisionRequested => 'العميل طلب تعديل',
            self::Rejected => 'مرفوضة',
            self::Superseded => 'ملغاة بنسخة أحدث',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Issued => 'gray',
            self::Sent => 'warning',
            self::Approved => 'success',
            self::RevisionRequested => 'info',
            self::Rejected => 'danger',
            self::Superseded => 'gray',
        };
    }

    /**
     * @return list<self> statuses a client can see in the portal
     */
    public static function clientVisible(): array
    {
        return [self::Sent, self::Approved, self::RevisionRequested, self::Rejected];
    }

    /**
     * @return list<self> statuses replaced when a newer version is issued
     */
    public static function replaceableByNewVersion(): array
    {
        return [self::Issued, self::Sent, self::RevisionRequested, self::Rejected];
    }
}
