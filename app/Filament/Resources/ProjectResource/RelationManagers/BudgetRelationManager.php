<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\EstimateResource;
use App\Filament\Resources\ProjectExpenseResource;
use App\Filament\Resources\WorkItemResource;
use App\Models\BudgetLine;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseItem;
use App\Services\ProjectBudgetService;
use App\Support\Excel\ExportExcelAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Budget (from the approved estimate) against the approved spending, line by line.
 */
class BudgetRelationManager extends RelationManager
{
    protected static string $relationship = 'budgetLines';

    protected static ?string $title = 'الميزانية';

    protected static ?string $modelLabel = 'بند ميزانية';

    protected static ?string $icon = 'heroicon-o-chart-pie';

    /** @var array{lines: Collection, totals: array}|null */
    private ?array $summary = null;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->canSeeProjectFinancials();
    }

    private function summary(): array
    {
        return $this->summary ??= app(ProjectBudgetService::class)->summary($this->getOwnerRecord());
    }

    private function figures(BudgetLine $line): array
    {
        return $this->summary()['lines']->first(fn (array $row) => $row['line']->id === $line->id)
            ?? app(ProjectBudgetService::class)->lineFigures($line, ['total' => 0.0, 'materials' => 0.0, 'other' => 0.0], 0.0);
    }

    public function table(Table $table): Table
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $money = fn ($value) => number_format((float) $value, 0).' ج.م';

        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['craftsman', 'subPhase']))
            ->header(fn () => $project->hasBudget()
                ? view('filament.resources.projects.budget-header', ['project' => $project, 'totals' => $this->summary()['totals']])
                : null)
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('البند')
                    ->weight('bold')
                    ->wrap()
                    ->description(fn (BudgetLine $record) => collect([
                        $record->craftsman ? 'الصنايعي: '.$record->craftsman->name : null,
                        $record->subPhase ? 'التنفيذ: '.$record->subPhase->name : null,
                    ])->filter()->join(' · ') ?: null),
                Tables\Columns\TextColumn::make('cost_budget')
                    ->label('المقدّر')
                    ->formatStateUsing(fn ($state) => $money($state))
                    ->description(fn (BudgetLine $record) => 'خامات '.number_format((float) $record->materials_budget, 0).' · مصنعية '.number_format((float) $record->labor_budget, 0)),
                Tables\Columns\TextColumn::make('contingency_budget')
                    ->label('الاحتياطي')
                    ->formatStateUsing(fn ($state) => $money($state))
                    ->color('warning'),
                Tables\Columns\TextColumn::make('actual')
                    ->label('الفعلي')
                    ->state(fn (BudgetLine $record) => $this->figures($record)['actual'])
                    ->formatStateUsing(fn ($state) => $money($state))
                    ->weight('bold')
                    ->description(function (BudgetLine $record) {
                        $f = $this->figures($record);

                        return $f['actual'] > 0 ? 'خامات '.number_format($f['actual_materials'], 0).' · أخرى '.number_format($f['actual_other'], 0) : null;
                    }),
                Tables\Columns\TextColumn::make('committed')
                    ->label('ملتزم بيه')
                    ->tooltip('أوامر شراء اتبعتت للمورد ولسه فاتورتها ما اتعتمدتش')
                    ->state(fn (BudgetLine $record) => $this->figures($record)['committed'])
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? $money($state) : '—')
                    ->color('primary'),
                Tables\Columns\TextColumn::make('remaining')
                    ->label('المتبقي')
                    ->state(fn (BudgetLine $record) => $this->figures($record)['remaining'])
                    ->formatStateUsing(fn ($state) => $money($state))
                    ->color(fn ($state) => $state < 0 ? 'danger' : null),
                Tables\Columns\ViewColumn::make('progress')
                    ->label('المصروف %')
                    ->state(fn (BudgetLine $record) => $this->figures($record))
                    ->view('filament.resources.projects.budget-progress-column'),
                Tables\Columns\TextColumn::make('status')
                    ->label('الموقف')
                    ->state(fn (BudgetLine $record) => $this->figures($record)['status'])
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'over_reserve' => 'تعدّى الاحتياطي',
                        'over' => 'بيسحب من الاحتياطي',
                        'warning' => 'قرب يخلص',
                        default => 'في الحدود',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'over_reserve' => 'danger',
                        'over' => 'warning',
                        'warning' => 'info',
                        default => 'success',
                    }),
            ])
            ->defaultGroup(
                Tables\Grouping\Group::make('section')
                    ->label('الباب')
                    ->getTitleFromRecordUsing(fn (BudgetLine $record) => $record->section?->getLabel() ?? 'بنود أخرى')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw(WorkItemResource::sectionOrderSql().' '.$direction))
                    ->collapsible()
            )
            ->headerActions([
                ExportExcelAction::make()
                    ->filename(fn () => 'الميزانية - '.$this->getOwnerRecord()->name)
                    ->visible(fn () => $project->hasBudget())
                    ->columns([
                        'الباب' => fn (BudgetLine $l) => $l->section?->getLabel() ?? 'بنود أخرى',
                        'البند' => 'name',
                        'الصنايعي' => 'craftsman.name',
                        'خامات مقدّرة' => fn (BudgetLine $l) => (float) $l->materials_budget,
                        'مصنعية مقدّرة' => fn (BudgetLine $l) => (float) $l->labor_budget,
                        'المقدّر' => fn (BudgetLine $l) => (float) $l->cost_budget,
                        'الاحتياطي' => fn (BudgetLine $l) => (float) $l->contingency_budget,
                        'الفعلي' => fn (BudgetLine $l) => round((float) $this->figures($l)['actual'], 2),
                        'ملتزم بيه' => fn (BudgetLine $l) => round((float) $this->figures($l)['committed'], 2),
                        'المتبقي' => fn (BudgetLine $l) => round((float) $this->figures($l)['remaining'], 2),
                        'الموقف' => fn (BudgetLine $l) => match ($this->figures($l)['status']) {
                            'over_reserve' => 'تعدّى الاحتياطي',
                            'over' => 'بيسحب من الاحتياطي',
                            'warning' => 'قرب يخلص',
                            default => 'في الحدود',
                        },
                    ])
                    ->totals(['خامات مقدّرة', 'مصنعية مقدّرة', 'المقدّر', 'الاحتياطي', 'الفعلي', 'ملتزم بيه', 'المتبقي']),
                // For estimates approved before budgets existed; new approvals build it on their own.
                Tables\Actions\Action::make('generate')
                    ->label('اعمل الميزانية من المقايسة المعتمدة')
                    ->icon('heroicon-o-sparkles')
                    ->color('warning')
                    ->visible(fn () => ! $project->hasBudget() && $project->approved_estimate_id !== null)
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('create_estimates'))
                    ->requiresConfirmation()
                    ->action(function () use ($project) {
                        app(ProjectBudgetService::class)->generateFromEstimate($project->approvedEstimate);
                        $this->summary = null;
                    }),
                Tables\Actions\Action::make('unassigned')
                    ->label(fn () => 'مصروفات مش مربوطة ببند ('.number_format($this->summary()['totals']['unassigned'], 0).')')
                    ->icon('heroicon-o-question-mark-circle')
                    ->color('gray')
                    ->visible(fn () => $project->hasBudget() && $this->summary()['totals']['unassigned'] > 0)
                    ->modalHeading('مصروفات معتمدة مش مربوطة ببند ميزانية')
                    ->modalDescription('افتح الفاتورة واختار بند الميزانية بتاعها (أو بند لكل سطر)، عشان تتحسب على البند الصح.')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalWidth('4xl')
                    ->modalContent(fn () => view('filament.resources.projects.budget-expenses', [
                        'rows' => $this->spendingRows($project, null),
                    ])),
                Tables\Actions\Action::make('estimate')
                    ->label('المقايسة المعتمدة')
                    ->icon('heroicon-o-document-check')
                    ->color('gray')
                    ->visible(fn () => $project->approved_estimate_id !== null)
                    ->url(fn () => EstimateResource::getUrl('view', ['record' => $project->approved_estimate_id])),
            ])
            ->actions([
                Tables\Actions\Action::make('spending')
                    ->label('المصروفات')
                    ->icon('heroicon-o-receipt-percent')
                    ->color('gray')
                    ->modalHeading(fn (BudgetLine $record) => 'المصروف على: '.$record->name)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalWidth('4xl')
                    ->modalContent(fn (BudgetLine $record) => view('filament.resources.projects.budget-expenses', [
                        'rows' => $this->spendingRows($project, $record->id),
                    ])),
            ])
            ->emptyStateHeading('لسه مفيش ميزانية للمشروع')
            ->emptyStateDescription('الميزانية بتتعمل لوحدها لما العميل يوافق على المقايسة (من تاب "المقايسات").')
            ->emptyStateIcon('heroicon-o-chart-pie');
    }

    /**
     * Approved spending on a line (null = unassigned): invoice lines and whole expenses.
     *
     * @return Collection<int, array{date: ?string, title: string, detail: ?string, amount: float, url: ?string}>
     */
    private function spendingRows(Project $project, ?int $lineId): Collection
    {
        $canOpen = (bool) auth()->user()?->can('viewAny', ProjectExpense::class);
        $url = fn (ProjectExpense $expense) => $canOpen ? ProjectExpenseResource::getUrl('edit', ['record' => $expense]) : null;

        $items = ProjectExpenseItem::query()
            ->with('expense')
            ->whereHas('expense', fn (Builder $q) => $q->where('project_id', $project->id)->where('status', 'approved'))
            ->where(fn (Builder $q) => $lineId
                ? $q->where('budget_line_id', $lineId)->orWhere(fn (Builder $q) => $q->whereNull('budget_line_id')->whereHas('expense', fn (Builder $e) => $e->where('budget_line_id', $lineId)))
                : $q->whereNull('budget_line_id')->whereHas('expense', fn (Builder $e) => $e->whereNull('budget_line_id')))
            ->get()
            ->map(fn (ProjectExpenseItem $item) => [
                'date' => $item->expense->expense_date?->format('Y-m-d'),
                'title' => $item->expense->title,
                'detail' => $item->description.' · '.rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.').' × '.number_format((float) $item->unit_price, 2),
                'amount' => (float) $item->total,
                'url' => $url($item->expense),
            ]);

        $expenses = ProjectExpense::query()
            ->where('project_id', $project->id)
            ->where('status', 'approved')
            ->whereDoesntHave('items')
            ->where('budget_line_id', $lineId)
            ->get()
            ->map(fn (ProjectExpense $expense) => [
                'date' => $expense->expense_date?->format('Y-m-d'),
                'title' => $expense->title,
                'detail' => $expense->vendor_name,
                'amount' => (float) $expense->amount,
                'url' => $url($expense),
            ]);

        return $items->concat($expenses)->sortByDesc('date')->values();
    }
}
