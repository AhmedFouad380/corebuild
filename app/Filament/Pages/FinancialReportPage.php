<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\ExpenseCategory;
use App\Models\ExpenseType;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectPaymentMilestone;
use App\Support\Excel\ExcelExport;
use App\Support\Excel\ExportColumns;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class FinancialReportPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationLabel = 'التقارير المالية والعهد والأرباح';

    protected static ?string $title = 'التقارير المالية وحسابات العهد والأرباح';

    protected static ?string $navigationGroup = 'التقارير والإحصائيات';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.financial-report-page';

    public ?int $project_id = null;

    public ?int $client_id = null;

    public ?int $expense_type_id = null;

    public ?int $expense_category_id = null;

    public ?string $from_date = null;

    public ?string $until_date = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_financial_reports');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(6)
                    ->schema([
                        Select::make('project_id')
                            ->label('المشروع')
                            ->options(fn () => Project::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id'))
                            ->placeholder('جميع المشاريع')
                            ->searchable()
                            ->reactive(),

                        Select::make('client_id')
                            ->label('العميل')
                            ->options(fn () => Client::query()->whereIn('id', Project::query()->visibleTo(auth()->user())->select('client_id'))->orderBy('name')->pluck('name', 'id'))
                            ->placeholder('جميع العملاء')
                            ->searchable()
                            ->reactive(),

                        Select::make('expense_type_id')
                            ->label('نوع المصروف')
                            ->options(ExpenseType::pluck('name', 'id'))
                            ->placeholder('جميع الأنواع')
                            ->searchable()
                            ->reactive(),

                        Select::make('expense_category_id')
                            ->label('تصنيف المصروف')
                            ->options(ExpenseCategory::pluck('name', 'id'))
                            ->placeholder('جميع التصنيفات')
                            ->searchable()
                            ->reactive(),

                        DatePicker::make('from_date')
                            ->label('من تاريخ')
                            ->reactive(),

                        DatePicker::make('until_date')
                            ->label('إلى تاريخ')
                            ->reactive(),
                    ]),
            ]);
    }

    public function resetFilters(): void
    {
        $this->project_id = null;
        $this->client_id = null;
        $this->expense_type_id = null;
        $this->expense_category_id = null;
        $this->from_date = null;
        $this->until_date = null;
        $this->form->fill();
    }

    public function getExpensesQuery()
    {
        return ProjectExpense::query()
            ->visibleTo(auth()->user())
            ->inLiveProjects()
            ->with(['project', 'category', 'type'])
            ->where('status', 'approved')
            ->when($this->project_id, fn ($q, $id) => $q->where('project_id', $id))
            ->when($this->client_id, fn ($q, $id) => $q->whereHas('project', fn ($pq) => $pq->where('client_id', $id)))
            ->when($this->expense_type_id, fn ($q, $id) => $q->where('expense_type_id', $id))
            ->when($this->expense_category_id, fn ($q, $id) => $q->where('expense_category_id', $id))
            ->when($this->from_date, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($this->until_date, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))
            ->orderBy('expense_date', 'desc');
    }

    public function getPaymentsQuery()
    {
        return ClientPayment::query()
            ->visibleTo(auth()->user())
            ->inLiveProjects()
            ->with(['project', 'client'])
            ->when($this->project_id, fn ($q, $id) => $q->where('project_id', $id))
            ->when($this->client_id, fn ($q, $id) => $q->where('client_id', $id))
            ->when($this->from_date, fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
            ->when($this->until_date, fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))
            ->orderBy('payment_date', 'desc');
    }

    public function getProjectsSummary()
    {
        $projects = Project::query()
            ->visibleTo(auth()->user())
            ->with(['client', 'contract'])
            ->when($this->project_id, fn ($q, $id) => $q->where('id', $id))
            ->when($this->client_id, fn ($q, $id) => $q->where('client_id', $id))
            ->get();

        return $projects->map(function ($project) {
            $hasFilter = filled($this->from_date) || filled($this->until_date) || filled($this->expense_category_id) || filled($this->expense_type_id);

            $expensesQuery = $project->expenses()
                ->where('status', 'approved')
                ->when($this->expense_type_id, fn ($q, $id) => $q->where('expense_type_id', $id))
                ->when($this->expense_category_id, fn ($q, $id) => $q->where('expense_category_id', $id))
                ->when($this->from_date, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
                ->when($this->until_date, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d));

            $paymentsQuery = $project->clientPayments()
                ->when($this->from_date, fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
                ->when($this->until_date, fn ($q, $d) => $q->whereDate('payment_date', '<=', $d));

            $periodExpenses = (float) $expensesQuery->sum('amount');
            $periodFees = (float) $expensesQuery->sum('management_fee_amount');
            $periodBilled = $periodExpenses + $periodFees;
            $periodPaid = (float) $paymentsQuery->sum('amount');
            $periodBalance = $periodPaid - $periodBilled;
            $designFees = (float) $project->paymentMilestones()->whereNotNull('paid_at')
                ->when($this->from_date, fn ($q, $d) => $q->whereDate('paid_at', '>=', $d))
                ->when($this->until_date, fn ($q, $d) => $q->whereDate('paid_at', '<=', $d))
                ->sum('amount');

            // If filters are active, use filtered values. Otherwise lifetime values.
            $project->display_expenses = $hasFilter ? $periodExpenses : (float) $project->total_expenses_amount;
            $project->display_fees = $hasFilter ? $periodFees : (float) $project->total_management_fees;
            $project->display_billed = $hasFilter ? $periodBilled : (float) $project->total_cost_to_client;
            $project->display_paid = $hasFilter ? $periodPaid : (float) $project->total_paid_by_client;
            // A balance needs every expense: with a type or category filter it would mean nothing.
            $project->display_balance = $this->filtersExpenseKind() ? null : ($hasFilter ? $periodBalance : (float) $project->client_balance);
            $project->display_design_fees = $designFees;
            $project->has_activity = ($periodExpenses > 0 || $periodPaid > 0 || $designFees > 0);

            return $project;
        });
    }

    public function filtersExpenseKind(): bool
    {
        return filled($this->expense_type_id) || filled($this->expense_category_id);
    }

    /** Collected design and visit fees: company revenue, not client custody. */
    public function getDesignFeesQuery()
    {
        return ProjectPaymentMilestone::query()
            ->visibleTo(auth()->user())
            ->inLiveProjects()
            ->with('project.client')
            ->whereNotNull('paid_at')
            ->when($this->project_id, fn ($q, $id) => $q->where('project_id', $id))
            ->when($this->client_id, fn ($q, $id) => $q->whereHas('project', fn ($pq) => $pq->where('client_id', $id)))
            ->when($this->from_date, fn ($q, $d) => $q->whereDate('paid_at', '>=', $d))
            ->when($this->until_date, fn ($q, $d) => $q->whereDate('paid_at', '<=', $d))
            ->orderBy('paid_at', 'desc');
    }

    public function getSummaryStats(): array
    {
        $expenses = $this->getExpensesQuery();
        $payments = $this->getPaymentsQuery();

        $totalExpenses = (float) (clone $expenses)->sum('amount');
        $totalFees = (float) (clone $expenses)->sum('management_fee_amount');
        $totalBilled = $totalExpenses + $totalFees;
        $totalPaid = (float) (clone $payments)->sum('amount');
        $designFees = $this->filtersExpenseKind() ? 0.0 : (float) $this->getDesignFeesQuery()->sum('amount');

        return [
            'total_expenses' => $totalExpenses,
            'total_fees' => $totalFees,
            'design_fees' => $designFees,
            'revenue' => $totalFees + $designFees,
            'total_billed' => $totalBilled,
            'total_paid' => $totalPaid,
            'net_balance' => $this->filtersExpenseKind() ? null : $totalPaid - $totalBilled,
        ];
    }

    /** The report as an Excel file: summary, projects, expenses, client payments and design fees. */
    public function exportExcel()
    {
        $stats = $this->getSummaryStats();
        $filters = array_filter([
            $this->project_id ? 'المشروع: '.Project::find($this->project_id)?->name : null,
            $this->client_id ? 'العميل: '.Client::find($this->client_id)?->name : null,
            $this->expense_type_id ? 'نوع المصروف: '.ExpenseType::find($this->expense_type_id)?->name : null,
            $this->expense_category_id ? 'التصنيف: '.ExpenseCategory::find($this->expense_category_id)?->name : null,
            $this->from_date ? 'من '.$this->from_date : null,
            $this->until_date ? 'إلى '.$this->until_date : null,
        ]);

        $expenses = $this->getExpensesQuery()->get();
        $payments = $this->getPaymentsQuery()->get();
        $designFees = $this->getDesignFeesQuery()->get();
        $projects = $this->getProjectsSummary();

        return ExcelExport::download('التقرير المالي', [
            [
                'title' => 'الملخص',
                'meta' => ['التقرير المالي', $filters === [] ? 'كل المشاريع وكل الفترات' : implode(' — ', $filters)],
                'headings' => ['البند', 'المبلغ'],
                'rows' => array_filter([
                    ['إجمالي المصروفات المعتمدة', $stats['total_expenses']],
                    ['أتعاب الإشراف', $stats['total_fees']],
                    ['رسوم تصميم متحصّلة', $stats['design_fees']],
                    ['إيرادات الشركة (إشراف + تصميم)', $stats['revenue']],
                    ['دفعات عهدة العملاء', $stats['total_paid']],
                    $stats['net_balance'] !== null ? ['صافي رصيد العهدة', $stats['net_balance']] : null,
                ]),
            ],
            [
                'title' => 'المشاريع',
                'headings' => ['الكود', 'المشروع', 'العميل', 'نسبة الإشراف %', 'المصروفات', 'أتعاب الإشراف', 'إجمالي المطالبة', 'العهدة المسددة', 'رسوم تصميم', 'رصيد العهدة'],
                'rows' => $projects->map(fn ($p) => [$p->project_code, $p->name, $p->client?->name, (float) $p->management_fee_percentage,
                    $p->display_expenses, $p->display_fees, $p->display_billed, $p->display_paid, $p->display_design_fees, $p->display_balance])->all(),
                'totals' => ['الإجمالي', null, null, null, $projects->sum('display_expenses'), $projects->sum('display_fees'), $projects->sum('display_billed'),
                    $projects->sum('display_paid'), $projects->sum('display_design_fees'), $this->filtersExpenseKind() ? null : $projects->sum('display_balance')],
            ],
            [
                'title' => 'المصروفات',
                'headings' => ['التاريخ', 'المشروع', 'النوع', 'التصنيف', 'البيان', 'المورد / الصنايعي', 'رقم الفاتورة', 'المبلغ', 'نسبة الإشراف %', 'الإشراف', 'الإجمالي على العميل'],
                'rows' => $expenses->map(fn ($e) => [$e->expense_date, $e->project?->name, $e->type?->name, $e->category?->name, $e->title, $e->vendor_name,
                    $e->invoice_number, (float) $e->amount, (float) $e->management_fee_rate, (float) $e->management_fee_amount, (float) $e->total_amount_billed])->all(),
                'totals' => ['الإجمالي', null, null, null, null, null, null, round($expenses->sum('amount'), 2), null,
                    round($expenses->sum('management_fee_amount'), 2), round($expenses->sum('total_amount_billed'), 2)],
            ],
            [
                'title' => 'دفعات العملاء',
                'headings' => ['التاريخ', 'المشروع', 'العميل', 'رقم السند', 'طريقة الدفع', 'المبلغ', 'ملاحظات'],
                'rows' => $payments->map(fn ($p) => [$p->payment_date, $p->project?->name, $p->client?->name, $p->payment_reference,
                    ExportColumns::CLIENT_PAYMENT_METHODS[$p->payment_method] ?? $p->payment_method, (float) $p->amount, $p->notes])->all(),
                'totals' => ['الإجمالي', null, null, null, null, round($payments->sum('amount'), 2), null],
            ],
            [
                'title' => 'رسوم التصميم',
                'headings' => ['تاريخ التحصيل', 'المشروع', 'العميل', 'الدفعة', 'المبلغ'],
                'rows' => $designFees->map(fn ($m) => [$m->paid_at, $m->project?->name, $m->project?->client?->name, $m->title, (float) $m->amount])->all(),
                'totals' => ['الإجمالي', null, null, null, round($designFees->sum('amount'), 2)],
            ],
        ]);
    }
}
