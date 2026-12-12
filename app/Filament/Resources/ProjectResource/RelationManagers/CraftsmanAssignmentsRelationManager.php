<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\CraftsmanRateType;
use App\Models\Craftsman;
use App\Models\CraftsmanAssignment;
use App\Models\CraftsmanPayment;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Services\CraftsmanPaymentService;
use Carbon\CarbonImmutable;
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
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                                $set('rate_type', Craftsman::find($state)?->rate_type?->value);
                                static::fillFromItems($this->getOwnerRecord()->getKey(), $get, $set);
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
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                                static::fillFromSubPhase($state, $set);
                                static::fillFromItems($this->getOwnerRecord()->getKey(), $get, $set);
                            }),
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
                    ->description('المقدم بتحدده إنت، والباقي بيتصرف بالإنجاز، والمحجوز بيتصرف بعد الاستلام.')
                    ->headerActions([
                        Forms\Components\Actions\Action::make('from_items')
                            ->label('احسبه من البنود')
                            ->icon('heroicon-o-calculator')
                            ->link()
                            ->action(fn (Get $get, Set $set) => static::fillFromItems($this->getOwnerRecord()->getKey(), $get, $set, force: true)),
                    ])
                    ->schema([
                        Forms\Components\Select::make('rate_type')
                            ->label('طريقة الحساب')
                            ->options(CraftsmanRateType::class)
                            ->live()
                            ->native(false),
                        Forms\Components\TextInput::make('unit_rate')
                            ->label(fn (Get $get) => $get('rate_type') === 'daily' ? 'اليومية' : 'سعر الوحدة')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => static::syncTotal($get, $set))
                            ->visible(fn (Get $get) => in_array($get('rate_type'), ['per_unit', 'daily'], true)),
                        Forms\Components\TextInput::make('agreed_quantity')
                            ->label(fn (Get $get) => $get('rate_type') === 'daily' ? 'عدد الأيام المتفق عليها' : 'الكمية المتفق عليها')
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => static::syncTotal($get, $set))
                            ->visible(fn (Get $get) => in_array($get('rate_type'), ['per_unit', 'daily'], true)),
                        Forms\Components\TextInput::make('agreed_amount')
                            ->label('إجمالي الاتفاق')
                            ->helperText(fn (Get $get) => in_array($get('rate_type'), ['per_unit', 'daily'], true) ? 'بيتحسب من السعر × الكمية' : null)
                            ->numeric()
                            ->minValue(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true)
                            ->readOnly(fn (Get $get) => in_array($get('rate_type'), ['per_unit', 'daily'], true) && filled($get('unit_rate')) && filled($get('agreed_quantity'))),
                        Forms\Components\TextInput::make('advance_amount')
                            ->label('المقدم')
                            ->helperText('بيستحق يوم البداية')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true),
                        Forms\Components\TextInput::make('retention_percent')
                            ->label('المحجوز لحد الاستلام')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(50)
                            ->default(10)
                            ->suffix('%')
                            ->live(onBlur: true),
                        Forms\Components\Select::make('budget_line_id')
                            ->label('على بند الميزانية')
                            ->helperText('الدفعات بتتسجل مصروف على البند ده')
                            ->options(fn () => $this->getOwnerRecord()->budgetLines()->orderBy('sort_order')->pluck('name', 'id'))
                            ->searchable(),
                        Forms\Components\Placeholder::make('plan')
                            ->label('خطة الصرف')
                            ->content(fn (Get $get) => static::planText($get))
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['craftsman', 'phase', 'subPhase'])
                ->withSum(['payments as paid_sum' => fn (Builder $q) => $q->where('status', CraftsmanPayment::PAID)], 'paid_amount')
                ->withCount(['payments as due_count' => fn (Builder $q) => $q->where('status', CraftsmanPayment::DUE)]))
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
                    ->description(fn (CraftsmanAssignment $record) => $record->isSettled() ? 'اتسوّى: '.number_format((float) $record->final_amount, 0) : null)
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('الإجمالي')),
                Tables\Columns\TextColumn::make('paid_sum')
                    ->label('اتصرف')
                    ->money('EGP')
                    ->placeholder('—')
                    ->visible(fn (): bool => static::canSeeMoney()),
                Tables\Columns\TextColumn::make('balance')
                    ->label('الباقي له')
                    ->state(fn (CraftsmanAssignment $record) => (float) $record->agreed_amount > 0
                        ? round($record->contractTotal() - (float) $record->paid_sum, 2)
                        : null)
                    ->money('EGP')
                    ->placeholder('—')
                    ->color(fn ($state) => $state !== null && $state < 0 ? 'danger' : null)
                    ->description(fn (CraftsmanAssignment $record) => ($n = (int) $record->due_count) > 0 ? "{$n} دفعة مستحقة" : null)
                    ->visible(fn (): bool => static::canSeeMoney()),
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
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('certify')
                        ->label('دفعة بالإنجاز')
                        ->icon('heroicon-o-chart-bar-square')
                        ->color('primary')
                        ->authorize(fn (CraftsmanAssignment $record) => auth()->user()?->can('update', $record))
                        ->visible(fn (CraftsmanAssignment $record) => (float) $record->agreed_amount > 0 && ! $record->isSettled())
                        ->modalHeading(fn (CraftsmanAssignment $record) => 'دفعة بالإنجاز لـ '.$record->craftsman?->name)
                        ->modalDescription('اكتب الشغل اللي خلص لحد النهارده كله (مش من آخر دفعة). المستحق = قيمته ناقص المحجوز ناقص اللي اتصرف قبل كده.')
                        ->form(fn (CraftsmanAssignment $record) => [
                            static::byQuantity($record)
                                ? Forms\Components\TextInput::make('quantity')
                                    ->label($record->rate_type?->value === 'daily' ? 'الأيام اللي اشتغلها لحد النهارده' : 'الكمية اللي خلصت لحد النهارده')
                                    ->helperText('من '.rtrim(rtrim(number_format((float) $record->agreed_quantity, 3, '.', ''), '0'), '.').' متفق عليها')
                                    ->numeric()->minValue(0)->required()->live(onBlur: true)
                                : Forms\Components\TextInput::make('percent')
                                    ->label('نسبة الإنجاز لحد النهارده')
                                    ->numeric()->minValue(1)->maxValue(100)->suffix('%')->required()->live(onBlur: true),
                            Forms\Components\DatePicker::make('due_date')->label('ميعاد الصرف')->default(today())->required(),
                            Forms\Components\Placeholder::make('preview')
                                ->label('الحساب')
                                ->content(fn (Get $get) => static::previewText($record, $get('percent'), $get('quantity'))),
                            Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2),
                        ])
                        ->action(function (CraftsmanAssignment $record, array $data) {
                            $payment = app(CraftsmanPaymentService::class)->certify(
                                $record,
                                isset($data['percent']) ? (float) $data['percent'] : null,
                                isset($data['quantity']) ? (float) $data['quantity'] : null,
                                CarbonImmutable::parse($data['due_date']),
                                $data['notes'] ?? null,
                            );
                            Notification::make()->title('دفعة مستحقة '.number_format((float) $payment->due_amount, 0).' ج.م')
                                ->body('هتلاقيها في تاب مستحقات الصنايعية في الحسابات.')->success()->send();
                        }),
                    Tables\Actions\Action::make('settle')
                        ->label('استلام وتسوية')
                        ->icon('heroicon-o-flag')
                        ->color('success')
                        ->authorize(fn (CraftsmanAssignment $record) => auth()->user()?->can('update', $record))
                        ->visible(fn (CraftsmanAssignment $record) => (float) $record->agreed_amount > 0 && ! $record->isSettled())
                        ->modalHeading(fn (CraftsmanAssignment $record) => 'استلام شغل '.$record->craftsman?->name.' وتسوية حسابه')
                        ->modalDescription('الحساب النهائي بيتقفل بعد كده، والمحجوز بيرجعله في التسوية.')
                        ->form(fn (CraftsmanAssignment $record) => [
                            static::byQuantity($record)
                                ? Forms\Components\TextInput::make('quantity')
                                    ->label($record->rate_type?->value === 'daily' ? 'إجمالي الأيام الفعلية' : 'الكمية الفعلية (المقاس النهائي)')
                                    ->numeric()->minValue(0)->default((float) $record->agreed_quantity)->required()->live(onBlur: true)
                                : Forms\Components\TextInput::make('amount')
                                    ->label('الحساب النهائي')
                                    ->numeric()->minValue(0)->suffix('ج.م')->default((float) $record->agreed_amount)->required()->live(onBlur: true),
                            Forms\Components\DatePicker::make('handover')->label('اتسلّم يوم')->default(today())->required(),
                            Forms\Components\DatePicker::make('due_date')->label('ميعاد صرف التسوية')->default(today())->required(),
                            Forms\Components\Placeholder::make('preview')
                                ->label('الحساب')
                                ->content(fn (Get $get) => static::settleText($record, $get('quantity'), $get('amount'))),
                            Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2),
                        ])
                        ->action(function (CraftsmanAssignment $record, array $data) {
                            $payment = app(CraftsmanPaymentService::class)->settle(
                                $record,
                                isset($data['quantity']) ? (float) $data['quantity'] : null,
                                isset($data['amount']) ? (float) $data['amount'] : null,
                                CarbonImmutable::parse($data['handover']),
                                CarbonImmutable::parse($data['due_date']),
                                $data['notes'] ?? null,
                            );
                            $balance = $record->refresh()->balance();
                            Notification::make()
                                ->title($payment ? 'تسوية مستحقة '.number_format((float) $payment->due_amount, 0).' ج.م' : 'الحساب اتقفل')
                                ->body($payment ? null : ($balance < 0 ? 'خد أكتر من حسابه بـ '.number_format(abs($balance), 0).' ج.م.' : 'مفيش حاجة باقية له.'))
                                ->success()->send();
                        }),
                    Tables\Actions\Action::make('statement')
                        ->label('حسابه')
                        ->icon('heroicon-o-document-text')
                        ->color('gray')
                        ->visible(fn (CraftsmanAssignment $record) => static::canSeeMoney() && (float) $record->agreed_amount > 0)
                        ->modalHeading(fn (CraftsmanAssignment $record) => 'حساب '.$record->craftsman?->name.($record->scope ? ' — '.$record->scope : ''))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('إغلاق')
                        ->modalContent(fn (CraftsmanAssignment $record) => view('filament.resources.projects.craftsman-account', [
                            'assignment' => $record,
                            'payments' => $record->payments()->orderBy('due_date')->orderBy('id')->get(),
                        ])),
                ])
                    ->label('الحساب')
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->button()
                    ->visible(fn (): bool => static::canSeeMoney()),
                Tables\Actions\EditAction::make()
                    ->modalWidth('4xl')
                    ->after(fn (CraftsmanAssignment $record) => static::notifyOverlaps($record)),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('مفيش صنايعية مربوطين بالمشروع لسه')
            ->emptyStateDescription('اربط كل صنايعي بالمرحلة اللي هيشتغل فيها وحدد مدته، عشان تتابع مين في الموقع ومين متأخر.')
            ->emptyStateIcon('heroicon-o-user-group');
    }

    private static function byQuantity(CraftsmanAssignment $record): bool
    {
        return $record->usesUnitRate() && $record->unit_rate !== null && (float) $record->agreed_quantity > 0;
    }

    /** Fills the agreement from the craftsman's BOQ items, without overwriting what was typed unless asked. */
    private static function fillFromItems(int $projectId, Get $get, Set $set, bool $force = false): void
    {
        if (blank($get('craftsman_id'))) {
            return;
        }

        $suggestion = app(CraftsmanPaymentService::class)->suggestion($projectId, (int) $get('craftsman_id'), filled($get('project_sub_phase_id')) ? (int) $get('project_sub_phase_id') : null);

        if ($force || blank($get('budget_line_id'))) {
            $set('budget_line_id', $suggestion['budget_line_id']);
        }

        if ($suggestion['amount'] <= 0 || (! $force && (float) $get('agreed_amount') > 0)) {
            if ($force && $suggestion['amount'] <= 0) {
                Notification::make()->title('مفيش مصنعية متسجلة للصنايعي ده على بنود المشروع')->warning()->send();
            }

            return;
        }

        if ($suggestion['rate'] !== null && in_array($get('rate_type'), ['per_unit', 'daily'], true)) {
            $set('unit_rate', $suggestion['rate']);
            $set('agreed_quantity', $suggestion['quantity']);
        }

        $set('agreed_amount', $suggestion['amount']);
    }

    private static function syncTotal(Get $get, Set $set): void
    {
        if (filled($get('unit_rate')) && filled($get('agreed_quantity'))) {
            $set('agreed_amount', round((float) $get('unit_rate') * (float) $get('agreed_quantity'), 2));
        }
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 0).' ج.م';
    }

    private static function planText(Get $get): string
    {
        $total = (float) $get('agreed_amount');

        if ($total <= 0) {
            return 'حدد إجمالي الاتفاق الأول.';
        }

        $advance = min($total, (float) $get('advance_amount'));
        $retention = round($total * (float) $get('retention_percent') / 100, 2);
        $progress = max(0, $total - $advance - $retention);

        return 'مقدم '.static::money($advance).' ← بالإنجاز '.static::money($progress).' ← بعد الاستلام '.static::money($retention)
            .' = '.static::money($total);
    }

    private static function previewText(CraftsmanAssignment $record, mixed $percent, mixed $quantity): string
    {
        if (blank($percent) && blank($quantity)) {
            return '—';
        }

        $f = app(CraftsmanPaymentService::class)->preview($record, filled($percent) ? (float) $percent : null, filled($quantity) ? (float) $quantity : null);

        return 'قيمة الشغل '.static::money($f['earned']).' − المحجوز '.static::money($f['retention'])
            .' − اتصرف/مستحق قبل كده '.static::money($f['committed']).' = '
            .($f['due'] > 0 ? 'مستحق '.static::money($f['due']) : 'مفيش مستحق');
    }

    private static function settleText(CraftsmanAssignment $record, mixed $quantity, mixed $amount): string
    {
        $final = static::byQuantity($record) && filled($quantity)
            ? round((float) $quantity * (float) $record->unit_rate, 2)
            : (float) ($amount ?? $record->agreed_amount);
        $committed = app(CraftsmanPaymentService::class)->committed($record);
        $due = round($final - $committed, 2);

        return 'الحساب النهائي '.static::money($final).' − اتصرف/مستحق '.static::money($committed).' = '
            .($due > 0 ? 'باقي له '.static::money($due) : ($due < 0 ? 'خد زيادة '.static::money(abs($due)) : 'خالص'));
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
