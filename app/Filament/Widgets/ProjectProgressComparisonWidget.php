<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use Filament\Widgets\ChartWidget;

class ProjectProgressComparisonWidget extends ChartWidget
{
    protected static ?string $heading = '🏗️ مقارنة نسب إنجاز المشاريع الجارية (%)';
    protected static ?int $sort = 4;
    protected static ?string $maxHeight = '300px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('view_projects')
            && (bool) auth()->user()?->canSeeProjectProgress();
    }

    protected function getData(): array
    {
        $projects = Project::visibleTo(auth()->user())->whereIn('status', ['in_progress', 'planned', 'on_hold'])
            ->orderByDesc('progress_percentage')
            ->limit(8)
            ->get();

        $labels = $projects->pluck('name')->map(function ($name) {
            return mb_strlen($name) > 20 ? mb_substr($name, 0, 20) . '...' : $name;
        })->toArray();

        $values = $projects->pluck('progress_percentage')->map(fn ($v) => (float) $v)->toArray();

        $backgroundColors = array_map(function ($val) {
            if ($val >= 75) return '#10b981'; // Green
            if ($val >= 40) return '#f59e0b'; // Amber
            return '#3b82f6'; // Blue
        }, $values);

        return [
            'datasets' => [
                [
                    'label' => 'نسبة الإنجاز الفعلية (%)',
                    'data' => $values,
                    'backgroundColor' => $backgroundColors,
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'min' => 0,
                    'max' => 100,
                    'ticks' => [
                        'stepSize' => 20,
                    ],
                ],
            ],
        ];
    }
}
