<?php

namespace App\Filament\Resources\ProjectResource\Widgets;

use App\Enums\CraftsmanAssignmentStatus;
use App\Filament\Resources\ProjectResource;
use App\Models\CraftsmanAssignment;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Headline numbers above the projects grid, limited to the projects the user can see.
 */
class ProjectsOverviewWidget extends BaseWidget
{
    protected static ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return auth()->user()?->canSeeProjectFinancials() ? 5 : 4;
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $projects = fn (): Builder => ProjectResource::getEloquentQuery();
        $today = today();

        $running = $projects()->where('status', 'in_progress')->count();
        $planned = $projects()->where('status', 'planned')->count();
        $delayed = $projects()->delayed()->count();
        $dueSoon = $projects()
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereBetween('expected_end_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
            ->count();

        $stats = [
            Stat::make('مشاريع شغالة', $running)
                ->description($planned.' لسه مابدأتش')
                ->descriptionIcon('heroicon-m-clock')
                ->color('info'),
            Stat::make('مشاريع متأخرة', $delayed)
                ->description($delayed ? 'فاتت ميعاد التسليم أو فيها بنود متأخرة' : 'كله ماشي في ميعاده')
                ->descriptionIcon($delayed ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($delayed ? 'danger' : 'success'),
            Stat::make('تسليمات خلال 30 يوم', $dueSoon)
                ->descriptionIcon('heroicon-m-flag')
                ->description('مشاريع ميعاد تسليمها قرب')
                ->color($dueSoon ? 'warning' : 'gray'),
        ];

        if ($user?->can('view_craftsman_assignments')) {
            $assignments = fn (): Builder => CraftsmanAssignment::query()->visibleTo($user);
            $onSite = $assignments()->where('status', CraftsmanAssignmentStatus::Active)->distinct()->count('craftsman_id');
            $late = $assignments()
                ->whereIn('status', CraftsmanAssignmentStatus::occupying())
                ->whereDate('end_date', '<', $today)
                ->count();

            $stats[] = Stat::make('صنايعية في المواقع', $onSite)
                ->description($late ? $late.' متأخرين عن مدتهم' : 'محدش متأخر عن مدته')
                ->descriptionIcon($late ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-user-group')
                ->color($late ? 'danger' : 'success');
        }

        if ($user?->canSeeProjectFinancials()) {
            $spent = (float) $projects()->whereNotIn('status', ['completed', 'cancelled'])->sum('total_expenses_amount');
            $custody = (float) $projects()->whereNotIn('status', ['completed', 'cancelled'])->sum('client_balance');

            $stats[] = Stat::make('مصروف المشاريع الجارية', number_format($spent, 0).' ج.م')
                ->description('رصيد العهد: '.number_format($custody, 0).' ج.م')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($custody < 0 ? 'danger' : 'warning');
        }

        return $stats;
    }
}
