<?php

namespace App\Support\Excel;

use App\Models\ClientPayment;
use App\Models\CompanyExpense;
use App\Models\CraftsmanPayment;
use App\Models\ProjectExpense;
use App\Models\ProjectPaymentMilestone;

/** The columns each important table exports, shared by its resource list and its relation managers. */
class ExportColumns
{
    public const EXPENSE_STATUSES = ['approved' => 'معتمد', 'pending_review' => 'بانتظار المراجعة', 'rejected' => 'مرفوض', 'draft' => 'مسودة'];

    public const EXPENSE_SOURCES = ['client_custody' => 'عهدة العميل', 'company_fund' => 'خزينة الشركة', 'supervisor_pocket' => 'من جيب المشرف'];

    public const CLIENT_PAYMENT_METHODS = ['cash' => 'كاش', 'bank_transfer' => 'تحويل بنكي', 'cheque' => 'شيك'];

    public const COMPANY_PAYMENT_METHODS = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'credit_card' => 'فيزا الشركة', 'cheque' => 'شيك', 'petty_cash' => 'عهدة مكتبية'];

    public const COMPANY_STATUSES = ['approved' => 'معتمد', 'pending_approval' => 'قيد الاعتماد', 'draft' => 'مسودة', 'rejected' => 'مرفوض'];

    private static function seesFees(): bool
    {
        return (bool) auth()->user()?->canSeeProjectFinancials();
    }

    /** @return array<string, string|\Closure> */
    public static function projectExpenses(bool $withProject = true): array
    {
        $fees = self::seesFees();

        return array_filter([
            'التاريخ' => 'expense_date',
            'المشروع' => $withProject ? 'project.name' : null,
            'البيان' => 'title',
            'النوع' => 'type.name',
            'التصنيف' => 'category.name',
            'المورد / الصنايعي' => 'vendor_name',
            'رقم الفاتورة' => 'invoice_number',
            'مصدر الدفع' => fn (ProjectExpense $e) => self::EXPENSE_SOURCES[$e->payment_source] ?? $e->payment_source,
            'الخزينة' => 'treasury.name',
            'الحالة' => fn (ProjectExpense $e) => self::EXPENSE_STATUSES[$e->status] ?? $e->status,
            'المبلغ' => fn (ProjectExpense $e) => (float) $e->amount,
            'نسبة الإشراف %' => $fees ? fn (ProjectExpense $e) => (float) $e->management_fee_rate : null,
            'أتعاب الإشراف' => $fees ? fn (ProjectExpense $e) => (float) $e->management_fee_amount : null,
            'الإجمالي على العميل' => $fees ? fn (ProjectExpense $e) => (float) $e->total_amount_billed : null,
        ]);
    }

    /** @return list<string> */
    public static function projectExpenseTotals(): array
    {
        return ['المبلغ', 'أتعاب الإشراف', 'الإجمالي على العميل'];
    }

    public static function clientPayments(bool $withProject = true): array
    {
        return array_filter([
            'رقم السند' => 'payment_reference',
            'التاريخ' => 'payment_date',
            'المشروع' => $withProject ? 'project.name' : null,
            'العميل' => 'client.name',
            'الخزينة' => 'treasury.name',
            'طريقة الدفع' => fn (ClientPayment $p) => self::CLIENT_PAYMENT_METHODS[$p->payment_method] ?? $p->payment_method,
            'مرجع التحويل' => 'bank_reference',
            'المبلغ' => fn (ClientPayment $p) => (float) $p->amount,
            'ملاحظات' => 'notes',
        ]);
    }

    public static function treasuryTransactions(bool $withTreasury = true): array
    {
        return array_filter([
            'رقم الحركة' => 'transaction_number',
            'التاريخ' => 'transaction_date',
            'الخزينة' => $withTreasury ? 'treasury.name' : null,
            'البيان' => 'title',
            'المشروع' => 'project.name',
            'نوع الحركة' => 'transaction_type',
            'الاتجاه' => 'type',
            'الحالة' => 'status',
            'المبلغ' => fn ($t) => (float) $t->amount,
            'الرصيد بعدها' => fn ($t) => (float) $t->balance_after,
        ]);
    }

    public static function companyExpenses(): array
    {
        return [
            'الرقم' => 'expense_number',
            'التاريخ' => 'expense_date',
            'البيان' => 'title',
            'التصنيف' => 'category.name',
            'مدفوع لـ' => 'paid_to',
            'طريقة الدفع' => fn (CompanyExpense $e) => self::COMPANY_PAYMENT_METHODS[$e->payment_method] ?? $e->payment_method,
            'الخزينة' => 'treasury.name',
            'الحالة' => fn (CompanyExpense $e) => self::COMPANY_STATUSES[$e->status] ?? $e->status,
            'المبلغ' => fn (CompanyExpense $e) => (float) $e->amount,
        ];
    }

    public static function craftsmanPayments(bool $withProject = true, bool $withCraftsman = true): array
    {
        return array_filter([
            'المشروع' => $withProject ? 'project.name' : null,
            'الصنايعي' => $withCraftsman ? 'craftsman.name' : null,
            'النوع' => fn (CraftsmanPayment $p) => $p->kindLabel(),
            'الدفعة' => 'title',
            'نسبة الإنجاز %' => fn (CraftsmanPayment $p) => $p->progress_percent !== null ? (float) $p->progress_percent : null,
            'المستحق' => fn (CraftsmanPayment $p) => (float) $p->due_amount,
            'الميعاد' => 'due_date',
            'الحالة' => fn (CraftsmanPayment $p) => CraftsmanPayment::STATUSES[$p->status][0] ?? $p->status,
            'اتصرف فعلاً' => fn (CraftsmanPayment $p) => $p->paid_amount !== null ? (float) $p->paid_amount : null,
            'يوم الصرف' => 'paid_at',
            'الفرق' => fn (CraftsmanPayment $p) => $p->difference(),
            'ملاحظات' => 'notes',
        ]);
    }

    public static function milestones(): array
    {
        return [
            '#' => 'sort_order',
            'الدفعة' => 'title',
            'المبلغ' => fn (ProjectPaymentMilestone $m) => (float) $m->amount,
            'زيارة موقع' => fn (ProjectPaymentMilestone $m) => $m->is_site_visit ? 'نعم' : 'لا',
            'اتحصّلت يوم' => 'paid_at',
            'الخزينة' => 'treasury.name',
            'طريقة الدفع' => fn (ProjectPaymentMilestone $m) => ProjectPaymentMilestone::PAYMENT_METHODS[$m->payment_method] ?? $m->payment_method,
            'رقم الإيصال' => 'payment_reference',
        ];
    }
}
