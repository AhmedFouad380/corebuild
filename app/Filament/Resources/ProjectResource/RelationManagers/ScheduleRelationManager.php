<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\Project;
use App\Models\ProjectItem;
use App\Services\DetailedScheduleService;
use App\Services\InitialScheduleService;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "الجدول الزمني التفصيلي": the project items with a start, a duration and the item each one
 * waits for. Generated from the BOQ, adjusted by hand, then approved.
 */
class ScheduleRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'الجدول الزمني التفصيلي';

    protected static ?string $modelLabel = 'بند';

    public function isReadOnly(): bool
    {
        return false;
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_project_schedule');
    }

    public function table(Table $table): Table
    {
        $service = fn (): DetailedScheduleService => app(DetailedScheduleService::class);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('quantity', '>', 0)->with(['workItem', 'dependsOn']))
            ->description(fn () => $this->summary())
            ->defaultSort('planned_start')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('البند')->weight('bold')
                    ->description(fn (ProjectItem $record) => $record->section?->getLabel()),
                Tables\Columns\TextColumn::make('quantity')->label('الكمية')
                    ->formatStateUsing(fn ($state, ProjectItem $record) => rtrim(rtrim(number_format((float) $state, 2), '0'), '.').' '.$record->unit?->getLabel()),
                Tables\Columns\TextColumn::make('workItem.daily_output')->label('إنتاجية اليوم')->placeholder('افتراضي الباب'),
                Tables\Columns\TextColumn::make('planned_start')->label('البداية')->date('d/m/Y')->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('duration_days')->label('المدة')->suffix(' يوم')->placeholder('—'),
                Tables\Columns\TextColumn::make('planned_end')->label('النهاية')
                    ->getStateUsing(fn (ProjectItem $record) => $record->plannedEnd()?->subDay()->format('d/m/Y'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('dependsOn.name')->label('بعد')->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Tables\Actions\Action::make('generate')
                    ->label('توليد الجدول')
                    ->icon('heroicon-o-bolt')
                    ->authorize(fn () => $this->canManage())
                    ->modalDescription('المدة = الكمية ÷ إنتاجية اليوم في الكتالوج (أو مدة افتراضية للباب)، والأبواب بتمشي بالترتيب: التأسيسات مع بعض، ثم المحارة، ثم الأرضيات والتكسيات... أي تعديل يدوي هيتمسح.')
                    ->form([
                        Forms\Components\DatePicker::make('start')
                            ->label('بداية التنفيذ')
                            ->default(fn () => $service()->suggestedStart($this->getOwnerRecord())->toDateString())
                            ->required(),
                    ])
                    ->action(function (array $data) use ($service) {
                        $count = $service()->generate($this->getOwnerRecord(), CarbonImmutable::parse($data['start']));
                        Notification::make()->title("اتعمل جدول لـ {$count} بند")->success()->send();
                    }),
                Tables\Actions\Action::make('timeline')
                    ->label('عرض Gantt')
                    ->icon('heroicon-o-chart-bar')
                    ->color('gray')
                    ->modalHeading('الجدول الزمني')
                    ->modalWidth('7xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn () => view('filament.resources.projects.initial-schedule', [
                        'schedule' => app(InitialScheduleService::class)->build($this->getOwnerRecord()),
                    ])),
                Tables\Actions\Action::make('approve_schedule')
                    ->label('اعتماد الجدول')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('تاريخ التسليم المتوقع للمشروع هيتحدث لآخر بند. أي تعديل بعد كده بيلغي الاعتماد.')
                    ->authorize(fn () => $this->canManage())
                    ->visible(fn () => $this->getOwnerRecord()->schedule_approved_at === null)
                    ->action(function () use ($service) {
                        $service()->approve($this->getOwnerRecord(), auth()->user());
                        Notification::make()->title('الجدول اتعتمد')->success()->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('reschedule')
                    ->label('تعديل')
                    ->icon('heroicon-o-pencil-square')
                    ->authorize(fn () => $this->canManage())
                    ->fillForm(fn (ProjectItem $record) => [
                        'planned_start' => $record->planned_start?->toDateString(),
                        'duration_days' => $record->duration_days ?? $service()->durationFor($record),
                        'depends_on_id' => $record->depends_on_id,
                    ])
                    ->form(fn (ProjectItem $record) => [
                        Forms\Components\DatePicker::make('planned_start')->label('البداية')->required(),
                        Forms\Components\TextInput::make('duration_days')->label('المدة')->numeric()->minValue(1)->suffix('يوم')->required(),
                        Forms\Components\Select::make('depends_on_id')
                            ->label('بيبدأ بعد')
                            ->helperText('لو البند ده بيستنى بند تاني يخلص')
                            ->options(fn () => $this->getOwnerRecord()->items()->where('quantity', '>', 0)->whereKeyNot($record->id)->pluck('name', 'id'))
                            ->searchable(),
                    ])
                    ->action(function (ProjectItem $record, array $data) use ($service) {
                        $record->update($data);
                        $moved = $service()->cascade($this->getOwnerRecord());
                        Notification::make()->title('اتعدل')->body($moved ? "واتزحلق {$moved} بند بعده" : null)->success()->send();
                    }),
            ])
            ->emptyStateHeading('مفيش بنود بكميات لسه')
            ->emptyStateDescription('الجدول بيتعمل من بنود المشروع بعد الحصر والمقايسة.');
    }

    protected function summary(): HtmlString
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $end = app(DetailedScheduleService::class)->end($project);
        $approval = $project->schedule_approved_at
            ? '✅ معتمد من '.($project->scheduleApprover?->name ?? '—').' يوم '.$project->schedule_approved_at->format('d/m/Y')
            : '⏳ مش معتمد';

        return new HtmlString('التسليم المتوقع: <b>'.($end ? $end->subDay()->format('d/m/Y') : '—').'</b> · '.$approval);
    }
}
