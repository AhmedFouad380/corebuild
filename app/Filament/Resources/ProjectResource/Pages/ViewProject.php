<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Enums\ServiceScope;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Models\ProjectTemplate;
use App\Services\ExecutionHandoverService;
use App\Services\ExecutionPhasesBuilder;
use App\Services\InitialScheduleService;
use Carbon\CarbonImmutable;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('statement')
                ->label('كشف الحساب')
                ->icon('heroicon-o-document-chart-bar')
                ->color('success')
                ->visible(fn (): bool => ProjectStatement::canView($this->record))
                ->url(fn () => ProjectResource::getUrl('statement', ['record' => $this->record])),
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
            Actions\Action::make('start_execution')
                ->label('بدء التنفيذ')
                ->icon('heroicon-o-rocket-launch')
                ->color('success')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('clone_templates') && (bool) auth()->user()?->can('edit_projects'))
                ->visible(fn (): bool => (bool) $this->record->service_scope?->includesDesign() && $this->record->execution_started_at === null)
                ->modalHeading('بدء التنفيذ في نفس المشروع')
                ->modalDescription(fn () => app(ExecutionPhasesBuilder::class)->hasGeneratedPhases($this->record)
                    ? 'مراحل التنفيذ اتبنت من المقايسة المعتمدة، والجدول التفصيلي المعتمد هيتنقل لتاريخ البداية.'
                    : 'مراحل التنفيذ هتتضاف من القالب بعد مراحل التصميم، وبنود المقايسة وميزانيتها هتترتبط بمراحلها، والجدول التفصيلي المعتمد هيتنقل لتاريخ البداية.')
                ->form(fn () => [
                    Forms\Components\Placeholder::make('blockers')
                        ->label('لسه ناقص')
                        ->content(fn () => new HtmlString('<ul style="list-style:disc;padding-inline-start:18px;color:#dc2626">'
                            .collect(app(ExecutionHandoverService::class)->blockers($this->record))->map(fn ($b) => '<li>'.e($b).'</li>')->join('')
                            .'</ul>'))
                        ->visible(fn () => app(ExecutionHandoverService::class)->blockers($this->record) !== []),
                    Forms\Components\Select::make('template_id')
                        ->label('قالب مراحل التنفيذ')
                        ->options(fn () => ProjectTemplate::query()
                            ->where('is_active', true)
                            ->where(fn ($q) => $q->whereNull('service_scope')->orWhere('service_scope', '!=', ServiceScope::Design->value))
                            ->pluck('name', 'id'))
                        ->visible(fn () => ! app(ExecutionPhasesBuilder::class)->hasGeneratedPhases($this->record))
                        ->required(),
                    Forms\Components\DatePicker::make('start')
                        ->label('بداية التنفيذ')
                        ->default(fn () => $this->record->items()->min('planned_start') ?? today()->toDateString())
                        ->required(),
                ])
                ->modalSubmitActionLabel('ابدأ التنفيذ')
                ->action(function (array $data) {
                    app(ExecutionHandoverService::class)->start(
                        $this->record,
                        filled($data['template_id'] ?? null) ? ProjectTemplate::findOrFail($data['template_id']) : null,
                        CarbonImmutable::parse($data['start']),
                        auth()->user(),
                    );
                    $this->record->refresh();
                    Notification::make()->title('التنفيذ بدأ')->body('مراحل التنفيذ اتضافت في تاب المراحل.')->success()->send();
                }),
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
