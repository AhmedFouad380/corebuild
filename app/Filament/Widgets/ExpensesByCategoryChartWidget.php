<?php

namespace App\Filament\Widgets;

use App\Models\ProjectExpense;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class ExpensesByCategoryChartWidget extends ChartWidget
{
    protected static ?string $heading = '📊 توزيع المصروفات حسب التصنيف (ج.م)';

    protected static ?int $sort = 3;

    protected static ?string $maxHeight = '300px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('view_financial_reports');
    }

    protected function getData(): array
    {
        $data = ProjectExpense::query()
            // Left join: an expense without a category still counts, under "بدون تصنيف".
            ->leftJoin('expense_categories', 'project_expenses.expense_category_id', '=', 'expense_categories.id')
            ->where('project_expenses.status', 'approved')
            ->inLiveProjects()
            ->select(DB::raw("COALESCE(expense_categories.name, 'بدون تصنيف') as category_name"), DB::raw('SUM(project_expenses.amount) as total_amount'))
            ->groupBy(DB::raw("COALESCE(expense_categories.name, 'بدون تصنيف')"))
            ->orderByDesc('total_amount')
            ->get();

        $labels = $data->pluck('category_name')->toArray();
        $values = $data->pluck('total_amount')->map(fn ($val) => (float) $val)->toArray();

        $colors = [
            '#f59e0b', '#3b82f6', '#10b981', '#ec4899', '#8b5cf6',
            '#06b6d4', '#84cc16', '#f97316', '#6366f1', '#14b8a6',
        ];

        return [
            'datasets' => [
                [
                    'label' => 'إجمالي المصروفات (ج.م)',
                    'data' => $values,
                    'backgroundColor' => array_slice($colors, 0, count($values)),
                    'borderWidth' => 0,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
