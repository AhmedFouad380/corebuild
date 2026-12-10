<?php

namespace App\Filament\Client\Widgets;

use App\Models\Project;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class ClientOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $projects = Project::query()
            ->whereHas('client', fn (Builder $client) => $client->where('user_id', auth()->id()))
            ->get(['status', 'progress_percentage', 'total_cost_to_client', 'total_paid_by_client', 'client_balance']);

        $active = $projects->whereIn('status', ['planned', 'in_progress', 'on_hold']);
        $balance = (float) $projects->sum('client_balance');

        return [
            Stat::make('المشاريع الجارية', $active->count())
                ->description('من أصل '.$projects->count().' مشروع')
                ->icon('heroicon-o-building-office-2'),
            Stat::make('متوسط الإنجاز', number_format((float) $active->avg('progress_percentage'), 0).'%')
                ->description('للمشاريع الجارية')
                ->color('info')
                ->icon('heroicon-o-chart-bar'),
            Stat::make('إجمالي ما سددته', number_format((float) $projects->sum('total_paid_by_client'), 2).' ج.م')
                ->description('المستحق: '.number_format((float) $projects->sum('total_cost_to_client'), 2).' ج.م')
                ->color('success')
                ->icon('heroicon-o-banknotes'),
            Stat::make($balance >= 0 ? 'رصيد متبقٍ لك' : 'مبلغ مستحق عليك', number_format(abs($balance), 2).' ج.م')
                ->color($balance >= 0 ? 'success' : 'danger')
                ->icon('heroicon-o-scale'),
        ];
    }
}
