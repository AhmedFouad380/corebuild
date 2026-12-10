<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\ExpenseCategory;
use App\Models\ExpenseType;
use App\Models\Project;
use App\Models\ProjectExpense;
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
                            ->options(Project::pluck('name', 'id'))
                            ->placeholder('جميع المشاريع')
                            ->searchable()
                            ->reactive(),

                        Select::make('client_id')
                            ->label('العميل')
                            ->options(Client::pluck('name', 'id'))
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

            // If filters are active, use filtered values. Otherwise lifetime values.
            $project->display_expenses = $hasFilter ? $periodExpenses : (float) $project->total_expenses_amount;
            $project->display_fees = $hasFilter ? $periodFees : (float) $project->total_management_fees;
            $project->display_billed = $hasFilter ? $periodBilled : (float) $project->total_cost_to_client;
            $project->display_paid = $hasFilter ? $periodPaid : (float) $project->total_paid_by_client;
            $project->display_balance = $hasFilter ? $periodBalance : (float) $project->client_balance;
            $project->has_activity = ($periodExpenses > 0 || $periodPaid > 0);

            return $project;
        });
    }

    public function getSummaryStats(): array
    {
        $expenses = $this->getExpensesQuery();
        $payments = $this->getPaymentsQuery();

        $totalExpenses = (float) (clone $expenses)->sum('amount');
        $totalFees = (float) (clone $expenses)->sum('management_fee_amount');
        $totalBilled = $totalExpenses + $totalFees;
        $totalPaid = (float) (clone $payments)->sum('amount');
        $netBalance = $totalPaid - $totalBilled;

        return [
            'total_expenses' => $totalExpenses,
            'total_fees' => $totalFees,
            'total_billed' => $totalBilled,
            'total_paid' => $totalPaid,
            'net_balance' => $netBalance,
        ];
    }
}
