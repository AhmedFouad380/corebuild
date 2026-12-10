<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Widgets\ProjectsOverviewWidget;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('مشروع جديد')
                ->icon('heroicon-o-plus'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectsOverviewWidget::class,
        ];
    }

    public function getTabs(): array
    {
        $count = fn (callable $scope) => $scope(ProjectResource::getEloquentQuery())->count();

        $tabs = [
            'all' => Tab::make('الكل'),
            'in_progress' => Tab::make('قيد التنفيذ')
                ->icon('heroicon-o-play')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'in_progress')),
            'delayed' => Tab::make('متأخرة')
                ->icon('heroicon-o-exclamation-triangle')
                ->modifyQueryUsing(fn (Builder $query) => $query->delayed()),
            'planned' => Tab::make('لم تبدأ')
                ->icon('heroicon-o-clock')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'planned')),
            'on_hold' => Tab::make('متوقفة')
                ->icon('heroicon-o-pause')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'on_hold')),
            'completed' => Tab::make('مكتملة')
                ->icon('heroicon-o-check-badge')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')),
        ];

        $tabs['in_progress']->badge($count(fn (Builder $q) => $q->where('status', 'in_progress')));
        $tabs['delayed']->badge($count(fn (Builder $q) => $q->delayed()) ?: null)->badgeColor('danger');

        return $tabs;
    }

    // One search box over the fields people actually type: name, code, client, address.
    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        $search = trim((string) $this->getTableSearch());

        if ($search === '') {
            return $query;
        }

        foreach ($this->extractTableSearchWords($search) as $word) {
            $query->where(function (Builder $query) use ($word) {
                $like = '%'.$word.'%';

                $query->where('name', 'like', $like)
                    ->orWhere('project_code', 'like', $like)
                    ->orWhere('location_address', 'like', $like)
                    ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'like', $like));
            });
        }

        return $query;
    }
}
