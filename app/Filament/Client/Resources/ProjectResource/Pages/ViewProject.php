<?php

namespace App\Filament\Client\Resources\ProjectResource\Pages;

use App\Filament\Client\Resources\ProjectResource;
use App\Filament\Client\Resources\ProjectResource\Widgets\ProjectPhasesWidget;
use App\Services\InitialScheduleService;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('initial_schedule')
                ->label('الجدول الزمني')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->modalHeading('الجدول الزمني المبدئي')
                ->modalWidth('7xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('إغلاق')
                ->modalContent(fn () => view('filament.resources.projects.initial-schedule', [
                    'schedule' => app(InitialScheduleService::class)->build($this->getRecord()),
                ])),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectPhasesWidget::class,
        ];
    }
}
