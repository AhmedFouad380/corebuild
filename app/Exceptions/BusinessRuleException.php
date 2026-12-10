<?php

namespace App\Exceptions;

use DomainException;

/**
 * A business rule was violated (insufficient treasury balance, a locked record, a missing
 * approval permission...). The message is written for the end user, in Arabic.
 *
 * Inside the Filament panel, AppServiceProvider turns this exception into a danger
 * notification, and the surrounding database transaction is rolled back.
 */
class BusinessRuleException extends DomainException
{
    public static function insufficientBalance(string $treasuryName, float $balance, float $amount): self
    {
        return new self(sprintf(
            'رصيد الخزينة [%s] غير كافٍ لإتمام العملية. الرصيد المتاح: %s ج.م، والمطلوب: %s ج.م.',
            $treasuryName,
            number_format($balance, 2),
            number_format($amount, 2),
        ));
    }

    public static function immutableLedger(): self
    {
        return new self('لا يمكن تعديل أو حذف حركة خزينة مقيدة. لتصحيح حركة، عدّل أو احذف المستند الأصلي ليتم إنشاء قيد عكسي تلقائياً.');
    }

    public static function immutablePriceHistory(): self
    {
        return new self('لا يمكن تعديل سعر مسجل في سجل الأسعار. لتصحيحه سجّل سعراً جديداً، أو احذف السعر الخاطئ إن لم يكن من فاتورة.');
    }

    public static function invoicePriceLocked(): self
    {
        return new self('هذا السعر مسجل من فاتورة معتمدة ولا يمكن حذفه من سجل الأسعار. لتصحيحه عدّل الفاتورة نفسها.');
    }

    public static function unauthorizedStatus(string $statusLabel): self
    {
        return new self("ليس لديك صلاحية لتحويل الحالة إلى [{$statusLabel}].");
    }

    public static function locked(string $reason): self
    {
        return new self($reason);
    }
}
