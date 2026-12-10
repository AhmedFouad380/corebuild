<?php

namespace App\Services;

use App\Models\BudgetLine;
use App\Models\Estimate;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestItem;
use App\Models\ProjectExpenseItem;
use App\Models\PurchaseOrderItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The project budget: generated from the approved estimate, compared with the approved
 * expenses linked to each line.
 *
 * Actual spend of a line = approved invoice lines pointing at it (or at nothing, on an
 * expense that points at it) + approved expenses without invoice lines that point at it.
 * Spending on nothing lands in the "unassigned" bucket.
 *
 * Committed money of a line = purchase orders sent for it and not invoiced yet (approved
 * invoices). The line's remaining amount is budget − actual − committed.
 */
class ProjectBudgetService
{
    public const WARNING_PERCENT = 80;

    /**
     * Builds (or rebuilds, for a newer approved version) the budget from an estimate.
     * Expenses already linked follow their project item into the new lines; lines that are
     * gone but have spending stay with a zero budget so the spending is not lost.
     */
    public function generateFromEstimate(Estimate $estimate): void
    {
        DB::transaction(function () use ($estimate) {
            $project = $estimate->project;
            $old = $project->budgetLines()->get();
            $estimate->loadMissing('items.projectItem');

            $newByProjectItem = [];

            foreach ($estimate->items as $item) {
                $line = BudgetLine::create([
                    'project_id' => $project->id,
                    'estimate_id' => $estimate->id,
                    'estimate_item_id' => $item->id,
                    'project_item_id' => $item->project_item_id,
                    'project_sub_phase_id' => $item->projectItem?->project_sub_phase_id,
                    'craftsman_id' => $item->projectItem?->craftsman_id,
                    'section' => $item->section,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'quantity' => $item->quantity,
                    'materials_budget' => $item->materials_total,
                    'labor_budget' => $item->labor_total,
                    'cost_budget' => $item->cost_total,
                    'contingency_budget' => $item->risk_amount,
                    'sort_order' => $item->sort_order,
                ]);

                if ($item->project_item_id) {
                    $newByProjectItem[$item->project_item_id] = $line->id;
                }
            }

            $order = $estimate->items->count();

            foreach ($old as $line) {
                $target = $line->project_item_id ? ($newByProjectItem[$line->project_item_id] ?? null) : null;

                if ($target) {
                    foreach ($this->lineReferences() as $query) {
                        $query()->where('budget_line_id', $line->id)->update(['budget_line_id' => $target]);
                    }
                    $line->delete();

                    continue;
                }

                $hasSpending = collect($this->lineReferences())
                    ->contains(fn (\Closure $query) => $query()->where('budget_line_id', $line->id)->exists());

                if (! $hasSpending) {
                    $line->delete();

                    continue;
                }

                // No longer in the estimate: keep it, without budget, so its spending shows as over.
                $line->update([
                    'estimate_id' => $estimate->id,
                    'estimate_item_id' => null,
                    'materials_budget' => 0,
                    'labor_budget' => 0,
                    'cost_budget' => 0,
                    'contingency_budget' => 0,
                    'name' => str_ends_with($line->name, '(خارج المقايسة)') ? $line->name : $line->name.' (خارج المقايسة)',
                    'sort_order' => ++$order,
                ]);
            }

            $project->forceFill([
                'budget_total' => $estimate->cost_total,
                'contingency_total' => $estimate->risk_total,
                'budget_locked_at' => now(),
            ])->saveQuietly();
        });
    }

    /**
     * Everything that points at a budget line and must follow it to a newer estimate version.
     *
     * @return list<\Closure(): \Illuminate\Database\Eloquent\Builder>
     */
    private function lineReferences(): array
    {
        return [
            fn () => ProjectExpense::withTrashed(),
            fn () => ProjectExpenseItem::query(),
            fn () => MaterialRequest::query(),
            fn () => MaterialRequestItem::query(),
            fn () => PurchaseOrderItem::query(),
        ];
    }

    /**
     * Money held by purchase orders and not invoiced yet, per budget line id ('' = none).
     *
     * @return Collection<string, float>
     */
    public function committed(Project $project): Collection
    {
        return PurchaseOrderItem::query()
            ->with('order')
            ->whereHas('order', fn ($query) => $query->where('project_id', $project->id)->where('status', '!=', 'draft'))
            ->withSum(['expenseItems as approved_invoiced_quantity' => fn ($query) => $query
                ->whereHas('expense', fn ($expense) => $expense->where('status', 'approved'))], 'quantity')
            ->get()
            ->groupBy(fn (PurchaseOrderItem $item) => (string) ($item->budget_line_id ?? ''))
            ->map(fn (Collection $items) => round($items->sum(fn (PurchaseOrderItem $item) => $item->committedAmount((float) $item->approved_invoiced_quantity)), 2))
            ->filter(fn (float $amount) => $amount > 0);
    }

    /**
     * Approved spend per budget line id ('' = unassigned).
     *
     * @return Collection<string, array{total: float, materials: float, other: float}>
     */
    public function actuals(Project $project): Collection
    {
        $fromLines = DB::table('project_expense_items as i')
            ->join('project_expenses as e', 'e.id', '=', 'i.project_expense_id')
            ->where('e.project_id', $project->id)
            ->where('e.status', 'approved')
            ->whereNull('e.deleted_at')
            ->selectRaw('COALESCE(i.budget_line_id, e.budget_line_id) as line_id')
            ->selectRaw('SUM(i.total) as total')
            ->selectRaw('SUM(CASE WHEN i.material_id IS NOT NULL THEN i.total ELSE 0 END) as materials')
            ->groupBy(DB::raw('COALESCE(i.budget_line_id, e.budget_line_id)'))
            ->get();

        $withoutLines = DB::table('project_expenses as e')
            ->where('e.project_id', $project->id)
            ->where('e.status', 'approved')
            ->whereNull('e.deleted_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('project_expense_items as i')->whereColumn('i.project_expense_id', 'e.id'))
            ->selectRaw('e.budget_line_id as line_id, SUM(e.amount) as total')
            ->groupBy('e.budget_line_id')
            ->get();

        $result = collect();

        foreach ($fromLines->concat($withoutLines) as $row) {
            $key = (string) ($row->line_id ?? '');
            $current = $result->get($key, ['total' => 0.0, 'materials' => 0.0, 'other' => 0.0]);
            $total = (float) $row->total;
            $materials = (float) ($row->materials ?? 0);

            $current['total'] = round($current['total'] + $total, 2);
            $current['materials'] = round($current['materials'] + $materials, 2);
            $current['other'] = round($current['other'] + $total - $materials, 2);
            $result->put($key, $current);
        }

        return $result;
    }

    /**
     * Budget vs actual per line, plus project totals.
     *
     * @return array{lines: Collection, totals: array<string, float|int|null>}
     */
    public function summary(Project $project): array
    {
        $actuals = $this->actuals($project);
        $committed = $this->committed($project);
        $empty = ['total' => 0.0, 'materials' => 0.0, 'other' => 0.0];

        $lines = $project->budgetLines()->with(['craftsman', 'subPhase'])->get()
            ->map(fn (BudgetLine $line) => $this->lineFigures($line, $actuals->get((string) $line->id, $empty), $committed->get((string) $line->id, 0.0)));

        $budget = (float) $project->budget_total;
        $contingency = (float) $project->contingency_total;
        $unassigned = $actuals->get('', $empty)['total'];
        $spent = round($lines->sum('actual') + $unassigned, 2);
        $committedTotal = round($committed->sum(), 2);
        $overruns = round($lines->sum(fn (array $line) => max(0, $line['actual'] - $line['budget'])), 2);

        return [
            'lines' => $lines,
            'totals' => [
                'budget' => $budget,
                'contingency' => $contingency,
                'ceiling' => round($budget + $contingency, 2),
                'spent' => $spent,
                'unassigned' => $unassigned,
                'committed' => $committedTotal,
                'remaining' => round($budget - $spent - $committedTotal, 2),
                'percent' => $budget > 0 ? round($spent / $budget * 100, 1) : null,
                // Line overruns are what the reserve is for; unassigned spend is not counted.
                'contingency_used' => round(min($contingency, $overruns), 2),
                'contingency_left' => round(max(0, $contingency - $overruns), 2),
                'over_lines' => $lines->where('status', 'over')->count() + $lines->where('status', 'over_reserve')->count(),
                'warning_lines' => $lines->where('status', 'warning')->count(),
            ],
        ];
    }

    /**
     * The status counts committed money too: an order already sent will be spent.
     *
     * @param  array{total: float, materials: float, other: float}  $actual
     */
    public function lineFigures(BudgetLine $line, array $actual, float $committed = 0.0): array
    {
        $budget = (float) $line->cost_budget;
        $ceiling = $budget + (float) $line->contingency_budget;
        $spent = $actual['total'];
        $percent = $budget > 0 ? round($spent / $budget * 100, 1) : ($spent > 0 ? null : 0.0);
        $forecast = $spent + $committed;

        return [
            'line' => $line,
            'budget' => $budget,
            'contingency' => (float) $line->contingency_budget,
            'actual' => $spent,
            'actual_materials' => $actual['materials'],
            'actual_other' => $actual['other'],
            'committed' => $committed,
            'remaining' => round($budget - $spent - $committed, 2),
            'percent' => $percent,
            'status' => match (true) {
                $forecast > $ceiling + 0.005 => 'over_reserve',
                $forecast > $budget + 0.005 => 'over',
                $budget > 0 && $forecast >= $budget * self::WARNING_PERCENT / 100 => 'warning',
                default => 'ok',
            },
        ];
    }

    /**
     * Options for the "budget line" pickers. Amounts only for users who see money.
     *
     * @return array<int, string>
     */
    public function lineOptions(?int $projectId, bool $withMoney): array
    {
        $project = $projectId ? Project::find($projectId) : null;

        if (! $project?->hasBudget()) {
            return [];
        }

        if (! $withMoney) {
            return $project->budgetLines()->pluck('name', 'id')->all();
        }

        $actuals = $this->actuals($project);
        $committed = $this->committed($project);

        return $project->budgetLines()->get()
            ->mapWithKeys(function (BudgetLine $line) use ($actuals, $committed) {
                $remaining = (float) $line->cost_budget - ($actuals->get((string) $line->id)['total'] ?? 0) - $committed->get((string) $line->id, 0.0);

                return [$line->id => $line->name.' — متبقي '.number_format($remaining, 0)];
            })
            ->all();
    }

    /**
     * The budget line an invoice line for this material most likely belongs to: the first
     * line whose estimate needs that material.
     */
    public function suggestLineForMaterial(?int $projectId, ?int $materialId): ?int
    {
        if (! $projectId || ! $materialId) {
            return null;
        }

        return BudgetLine::query()
            ->where('project_id', $projectId)
            ->whereHas('estimateItem.materials', fn ($query) => $query->where('material_id', $materialId))
            ->orderBy('sort_order')
            ->value('id');
    }
}
