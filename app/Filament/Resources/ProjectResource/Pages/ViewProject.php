<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Services\InitialScheduleService;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('initial_schedule')
                ->label('الجدول المبدئي')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->modalHeading('الجدول الزمني المبدئي')
                ->modalWidth('7xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('إغلاق')
                ->modalContent(fn () => view('filament.resources.projects.initial-schedule', [
                    'schedule' => app(InitialScheduleService::class)->build($this->record),
                ])),
            Actions\Action::make('print_estimate')
                ->label('طباعة المقايسة المعتمدة')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('estimates.print', $this->record->approved_estimate_id), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->approved_estimate_id !== null && auth()->user()?->can('view_estimates')),
            Actions\Action::make('open_map')
                ->label('الخريطة')
                ->icon('heroicon-o-map-pin')
                ->color('gray')
                ->url(fn () => "https://www.google.com/maps?q={$this->record->latitude},{$this->record->longitude}", shouldOpenInNewTab: true)
                ->visible(fn () => filled($this->record->latitude) && filled($this->record->longitude)),
            Actions\EditAction::make()
                ->label('تعديل بيانات المشروع')
                ->icon('heroicon-m-pencil-square')
                ->color('warning'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectPhasesCardsWidget::class,
        ];
    }

    // The summary header below already shows the name, code and client.
    public function getTitle(): string|Htmlable
    {
        return 'متابعة المشروع';
    }

    public function getBreadcrumb(): string
    {
        return $this->record->name;
    }
}
