<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\CraftsmanRateType;
use App\Models\Craftsman;
use App\Models\CraftsmanAssignment;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Who works on which phase and for how long: the craftsman, the period, the agreed amount,
 * and a warning when he is already booked elsewhere on the same days.
 */
class CraftsmanAssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'craftsmanAssignments';

    protected static ?string $title = 'الصنايعية والمدد';

    protected static ?string $modelLabel = 'صنايعي على مرحلة';

    protected static ?string $pluralModelLabel = 'الصنايعية والمدد';

    protected static ?string $icon = 'heroicon-o-user-group';

    // Scheduling is planning work: editable from the project's view page too (the policy still applies).
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_craftsman_assignments');
    }

    private static function canSeeMoney(): bool
    {
        return (bool) auth()->user()?->canSeeProjectFinancials();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('الصنايعي والمرحلة')
                    ->schema([
                        Forms\Components\Select::make('craftsman_id')
                            ->label('الصنايعي')
                            ->options(fn () => static::craftsmanOptions())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set) {
                                $set('rate_type', Craftsman::find($state)?->rate_type?->value);
                            }),
                        Forms\Components\Select::make('project_phase_id')
                            ->label('المرحلة')
                            ->options(fn () => $this->getOwnerRecord()->phases()->visibleTo(auth()->user())->orderBy('order_index')->pluck('name', 'id'))
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('project_sub_phase_id', null)),
                        Forms\Components\Select::make('project_sub_phase_id')
                            ->label('البند التنفيذي (اختياري)')
                            ->helperText('لو اخترته، تاريخ البند ومدته بينزلوا تلقائياً')
                            ->options(fn (Get $get) => static::subPhaseOptions($get('project_phase_id')))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, Set $set) => static::fillFromSubPhase($state, $set)),
                        Forms\Components\TextInput::make('scope')
                            ->label('المطلوب منه')
                            ->placeholder('مثال: تأسيس سباكة الحمامين والمطبخ')
                            ->maxLength(255),
                    ])->columns(2),

                Forms\Components\Section::make('المدة')
                    ->schema([
                        Forms\Components\DatePicker::make('start_date')
                            ->label('تاريخ البداية')
                            ->required()
                            ->default(today())
                            ->live(),
                        Forms\Components\TextInput::make('duration_days')
                            ->label('المدة')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->default(7)
                            ->suffix('يوم')
                            ->live(onBlur: true),
                        Forms\Components\Placeholder::make('end_date_preview')
                            ->label('هيخلص يوم')
                            ->content(fn (Get $get) => static::endDatePreview($get)),
                        Forms\Components\Select::make('status')
                            ->label('الحالة')
                            ->options(CraftsmanAssignmentStatus::class)
                            ->default(CraftsmanAssignmentStatus::Planned->value)
                            ->required()
                            ->live()
                            ->native(false),
                        Forms\Components\DatePicker::make('actual_start_date')
                            ->label('بدأ فعلياً يوم')
                            ->visible(fn (Get $get) => in_array($get('status'), ['active', 'completed'], true)),
                        Forms\Components\DatePicker::make('actual_end_date')
                            ->label('خلّص فعلياً يوم')
                            ->visible(fn (Get $get) => $get('status') === 'completed'),
                        Forms\Components\Placeholder::make('overlaps')
                            ->hiddenLabel()
                            ->content(fn (Get $get, ?CraftsmanAssignment $record) => static::overlapsWarning($get, $record))
                            ->visible(fn (Get $get, ?CraftsmanAssignment $record) => static::overlapsWarning($get, $record) !== null)
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('الاتفاق المالي')
                    ->schema([
                        Forms\Components\Select::make('rate_type')
                            ->label('طريقة الحساب')
                            ->options(CraftsmanRateType::class)
                            ->native(false),
                        Forms\Components\TextInput::make('agreed_amount')
                            ->label('المبلغ المتفق عليه')
                            ->helperText('إجمالي الاتفاق على الشغل ده (اختياري)')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('ج.م'),
                    ])
                    ->columns(2)
                    ->visible(fn (): bool => static::canSeeMoney()),

                Forms\Components\Textarea::make('notes')
                    ->label('ملاحظات')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (CraftsmanAssignment $record) => $record->craftsman?->name)
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['craftsman', 'phase', 'subPhase']))
            ->columns([
                Tables\Columns\TextColumn::make('craftsman.name')
                    ->label('الصنايعي')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (CraftsmanAssignment $record) => $record->craftsman?->trade?->getLabel())
                    ->url(fn (CraftsmanAssignment $record) => $record->craftsman?->phone ? 'tel:'.$record->craftsman->phone : null),
                Tables\Columns\TextColumn::make('scope')
                    ->label('الشغل')
                    ->wrap()
                    ->placeholder('—')
                    ->description(fn (CraftsmanAssignment $record) => $record->subPhase?->name),
                Tables\Columns\TextColumn::make('start_date')
                    ->label('من')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->label('إلى')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('duration_days')
                    ->label('المدة')
                    ->suffix(' يوم')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('timing')
                    ->label('الموقف')
                    ->state(fn (CraftsmanAssignment $record) => $record->timingLabel())
                    ->badge()
                    ->color(fn (CraftsmanAssignment $record) => match (true) {
                        $record->isLate() => 'danger',
                        $record->status === CraftsmanAssignmentStatus::Completed => 'success',
                        $record->status === CraftsmanAssignmentStatus::Active => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
                Tables\Columns\IconColumn::make('has_overlap')
                    ->label('تعارض')
                    ->state(fn (CraftsmanAssignment $record) => $record->overlaps()->isNotEmpty())
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('warning')
                    ->falseIcon('heroicon-o-check')
                    ->falseColor('gray')
                    ->tooltip(fn (CraftsmanAssignment $record) => static::overlapsText($record->overlaps()))
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('agreed_amount')
                    ->label('المتفق عليه')
                    ->money('EGP')
                    ->placeholder('—')
                    ->visible(fn (): bool => static::canSeeMoney())
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('الإجمالي')),
            ])
            ->defaultSort('start_date')
            ->defaultGroup(
                Tables\Grouping\Group::make('project_phase_id')
                    ->label('المرحلة')
                    ->getTitleFromRecordUsing(fn (CraftsmanAssignment $record) => $record->phase?->name ?? 'بدون مرحلة')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderBy(
                        ProjectPhase::select('order_index')->whereColumn('project_phases.id', 'craftsman_assignments.project_phase_id'),
                        $direction,
                    ))
                    ->collapsible()
            )
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(CraftsmanAssignmentStatus::class),
                Tables\Filters\SelectFilter::make('project_phase_id')
                    ->label('المرحلة')
                    ->options(fn () => $this->getOwnerRecord()->phases()->orderBy('order_index')->pluck('name', 'id')),
                Tables\Filters\Filter::make('late')
                    ->label('المتأخرين بس')
                    ->query(fn (Builder $query) => $query
                        ->whereIn('status', CraftsmanAssignmentStatus::occupying())
                        ->whereDate('end_date', '<', today())),
            ])
            ->headerActions([
                Tables\Actions\Action::make('timeline')
                    ->label('الجدول الزمني')
                    ->icon('heroicon-o-chart-bar')
                    ->color('gray')
                    ->modalHeading('الجدول الزمني للصنايعية')
                    ->modalWidth('7xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn () => view('filament.resources.projects.craftsmen-timeline', [
                        'assignments' => $this->getOwnerRecord()->craftsmanAssignments()->with(['craftsman', 'phase'])->get(),
                    ])),
                Tables\Actions\CreateAction::make()
                    ->label('ربط صنايعي بمرحلة')
                    ->icon('heroicon-o-plus')
                    ->modalWidth('4xl')
                    ->after(fn (CraftsmanAssignment $record) => static::notifyOverlaps($record)),
            ])
            ->actions([
                Tables\Actions\Action::make('start')
                    ->label('بدأ')
                    ->icon('heroicon-o-play')
                    ->color('info')
                    ->authorize(fn (CraftsmanAssignment $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (CraftsmanAssignment $record) => $record->status === CraftsmanAssignmentStatus::Planned)
                    ->form([
                        Forms\Components\DatePicker::make('actual_start_date')
                            ->label('بدأ يوم')
                            ->default(today())
                            ->required(),
                    ])
                    ->action(fn (CraftsmanAssignment $record, array $data) => $record->update([
                        'status' => CraftsmanAssignmentStatus::Active,
                        'actual_start_date' => $data['actual_start_date'],
                    ])),
                Tables\Actions\Action::make('complete')
                    ->label('خلّص')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->authorize(fn (CraftsmanAssignment $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (CraftsmanAssignment $record) => in_array($record->status, CraftsmanAssignmentStatus::occupying(), true))
                    ->form([
                        Forms\Components\DatePicker::make('actual_end_date')
                            ->label('خلّص يوم')
                            ->default(today())
                            ->required(),
                    ])
                    ->action(fn (CraftsmanAssignment $record, array $data) => $record->update([
                        'status' => CraftsmanAssignmentStatus::Completed,
                        'actual_end_date' => $data['actual_end_date'],
                    ])),
                Tables\Actions\EditAction::make()
                    ->modalWidth('4xl')
                    ->after(fn (CraftsmanAssignment $record) => static::notifyOverlaps($record)),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('مفيش صنايعية مربوطين بالمشروع لسه')
            ->emptyStateDescription('اربط كل صنايعي بالمرحلة اللي هيشتغل فيها وحدد مدته، عشان تتابع مين في الموقع ومين متأخر.')
            ->emptyStateIcon('heroicon-o-user-group');
    }

    public static function craftsmanOptions(): array
    {
        return Craftsman::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Craftsman $craftsman) => [$craftsman->id => $craftsman->name.' — '.$craftsman->trade?->getLabel()])
            ->all();
    }

    private static function subPhaseOptions(mixed $phaseId): array
    {
        if (blank($phaseId)) {
            return [];
        }

        return ProjectSubPhase::query()
            ->where('project_phase_id', $phaseId)
            ->visibleTo(auth()->user())
            ->orderBy('order_index')
            ->pluck('name', 'id')
            ->all();
    }

    private static function fillFromSubPhase(?string $subPhaseId, Set $set): void
    {
        $subPhase = $subPhaseId ? ProjectSubPhase::find($subPhaseId) : null;

        if ($subPhase === null) {
            return;
        }

        $set('scope', $subPhase->name);

        if ($subPhase->start_date) {
            $set('start_date', $subPhase->start_date->toDateString());
        }

        if ($subPhase->duration_days) {
            $set('duration_days', $subPhase->duration_days);
        }
    }

    private static function endDatePreview(Get $get): string
    {
        $start = $get('start_date');
        $days = (int) $get('duration_days');

        if (blank($start) || $days < 1) {
            return '—';
        }

        return CraftsmanAssignment::endDateFor($start, $days)->translatedFormat('l d/m/Y');
    }

    private static function overlapsWarning(Get $get, ?CraftsmanAssignment $record): ?HtmlString
    {
        $start = $get('start_date');
        $days = (int) $get('duration_days');

        if (blank($get('craftsman_id')) || blank($start) || $days < 1
            || ! in_array($get('status'), ['planned', 'active'], true)) {
            return null;
        }

        $overlaps = CraftsmanAssignment::overlapsFor(
            (int) $get('craftsman_id'),
            Carbon::parse($start),
            CraftsmanAssignment::endDateFor($start, $days),
            $record?->getKey(),
        );

        if ($overlaps->isEmpty()) {
            return null;
        }

        return new HtmlString(
            '<div style="padding:10px 14px;border-radius:10px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.4);color:#b45309;font-weight:600;">'
            .'⚠️ الصنايعي ده محجوز في نفس الفترة: '.e(static::overlapsText($overlaps))
            .'<div style="font-weight:400;font-size:12px;margin-top:4px;">تقدر تكمّل عادي، ده تنبيه بس.</div></div>'
        );
    }

    private static function overlapsText($overlaps): ?string
    {
        if ($overlaps->isEmpty()) {
            return null;
        }

        return $overlaps
            ->map(fn (CraftsmanAssignment $other) => ($other->project?->name ?? 'مشروع').' ('.$other->start_date->format('d/m').' ← '.$other->end_date->format('d/m').')')
            ->join('، ');
    }

    private static function notifyOverlaps(CraftsmanAssignment $record): void
    {
        $overlaps = $record->overlaps();

        if ($overlaps->isEmpty()) {
            return;
        }

        Notification::make()
            ->title('تنبيه: الصنايعي محجوز في نفس الفترة')
            ->body(static::overlapsText($overlaps))
            ->warning()
            ->persistent()
            ->send();
    }
}
