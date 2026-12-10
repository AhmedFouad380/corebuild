<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Services\TakeoffApprovalService;

use App\Enums\TakeoffBasis;
use App\Enums\TakeoffOpeningKind;
use App\Enums\TakeoffSpaceType;
use App\Models\Project;
use App\Models\TakeoffSpace;
use App\Models\WorkItem;
use App\Services\Takeoff\DrawingAnalysisImporter;
use App\Services\TakeoffService;
use App\Support\TakeoffCalculator;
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
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The takeoff form ("استمارة الحصر"): the project's spaces with their dimensions, the finish of
 * each surface and the doors and windows. Its quantities update the project's items after
 * the engineer reviews them.
 */
class TakeoffSpacesRelationManager extends RelationManager
{
    protected static string $relationship = 'takeoffSpaces';

    protected static ?string $title = 'استمارة الحصر';

    protected static ?string $modelLabel = 'أوضة';

    protected static ?string $pluralModelLabel = 'الأوض والفراغات';

    protected static ?string $icon = 'heroicon-o-square-3-stack-3d';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_project_items');
    }

    private static function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_project_items');
    }

    public function form(Form $form): Form
    {
        $project = $this->getOwnerRecord();

        return $form
            ->schema([
                Forms\Components\Section::make('الأوضة وأبعادها')
                    ->description('الأبعاد بالمتر. لو الأوضة مش مستطيلة اكتب مساحتها ومحيطها مباشرة.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('الاسم')
                            ->placeholder('مثال: حمام ماستر')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(2),
                        Forms\Components\Select::make('type')
                            ->label('النوع')
                            ->options(TakeoffSpaceType::class)
                            ->required()
                            ->native(false)
                            ->live()
                            ->helperText('اختيار النوع بينزّل التشطيبات المعتادة ليه وتقدر تعدّلها')
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($project) {
                                $type = TakeoffSpaceType::tryFrom((string) $state);

                                if (! $type || filled($get('items'))) {
                                    return;
                                }

                                $set('items', collect(app(TakeoffService::class)->presetRows($type, $project))
                                    ->mapWithKeys(fn (array $row) => [(string) Str::uuid() => $row])
                                    ->all());
                            })
                            ->columnSpan(2),
                        Forms\Components\TextInput::make('count')
                            ->label('عدد التكرار')
                            ->helperText('أوض متطابقة')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(1)
                            ->required()
                            ->live(onBlur: true),
                        Forms\Components\Placeholder::make('source_label')
                            ->label('المصدر')
                            ->content(fn (?TakeoffSpace $record) => static::sourceLabel($record)),
                        Forms\Components\TextInput::make('length')
                            ->label('الطول')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م')
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
                        Forms\Components\TextInput::make('width')
                            ->label('العرض')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م')
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
                        Forms\Components\TextInput::make('height')
                            ->label('الارتفاع')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م')
                            ->default(fn () => (float) ($project->takeoffSpaces()->whereNotNull('height')->latest('id')->value('height') ?? 2.9))
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
                        Forms\Components\TextInput::make('area')
                            ->label('المساحة')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م²')
                            ->placeholder(fn (Get $get) => TakeoffCalculator::format(TakeoffCalculator::floorArea(['length' => $get('length'), 'width' => $get('width')])))
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
                        Forms\Components\TextInput::make('perimeter')
                            ->label('المحيط')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م')
                            ->placeholder(fn (Get $get) => TakeoffCalculator::format(TakeoffCalculator::perimeter(['length' => $get('length'), 'width' => $get('width')])))
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
                        Forms\Components\Placeholder::make('geometry')
                            ->hiddenLabel()
                            ->content(fn (Get $get) => static::geometrySummary($get))
                            ->visible(fn (Get $get) => static::hasDimensions($get('type')))
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(6),

                Forms\Components\Section::make('التشطيبات والبنود')
                    ->description('كل سطر = بند من الكتالوج وطريقة قياسه. الحوائط بتتحسب صافي بعد خصم الأبواب والشبابيك، ولو حددت حزام (من/لـ) بيتخصم الجزء اللي جواه بس.')
                    ->schema([
                        Forms\Components\Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->defaultItems(0)
                            ->addActionLabel('إضافة بند')
                            ->live()
                            ->columns(12)
                            ->schema([
                                Forms\Components\Select::make('work_item_id')
                                    ->label('البند')
                                    ->options(fn () => ProjectItemsRelationManager::catalogOptions($project))
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->columnSpan(4),
                                Forms\Components\Select::make('basis')
                                    ->label('يتقاس بـ')
                                    ->options(TakeoffBasis::class)
                                    ->default(TakeoffBasis::FloorArea->value)
                                    ->required()
                                    ->native(false)
                                    ->live()
                                    ->columnSpan(3),
                                Forms\Components\TextInput::make('from_height')
                                    ->label('من ارتفاع')
                                    ->numeric()
                                    ->minValue(0)
                                    ->placeholder('0')
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get) => $get('basis') === TakeoffBasis::WallArea->value)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('to_height')
                                    ->label('لـ ارتفاع')
                                    ->numeric()
                                    ->minValue(0)
                                    ->placeholder('السقف')
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get) => $get('basis') === TakeoffBasis::WallArea->value)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('quantity')
                                    ->label('الكمية لكل أوضة')
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(fn (Get $get) => $get('basis') === TakeoffBasis::Fixed->value)
                                    ->live(onBlur: true)
                                    ->visible(fn (Get $get) => $get('basis') === TakeoffBasis::Fixed->value)
                                    ->columnSpan(2),
                                Forms\Components\Placeholder::make('computed')
                                    ->label('الكمية')
                                    ->content(fn (Get $get) => static::lineQuantityLabel($get))
                                    ->columnSpan(2),
                            ]),
                    ])
                    ->collapsible(),

                Forms\Components\Section::make('الأبواب والشبابيك')
                    ->description('العدد لكل أوضة واحدة. الباب اللي بين أوضتين اختار الأوضة التانية عشان يتخصم من حيطانها كمان. اختيار بند للفتحة بيضيف الباب أو الشباك نفسه للكميات.')
                    ->schema([
                        Forms\Components\Repeater::make('openings')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->defaultItems(0)
                            ->addActionLabel('إضافة باب / شباك')
                            ->live()
                            ->columns(12)
                            ->schema([
                                Forms\Components\TextInput::make('code')
                                    ->label('الكود')
                                    ->placeholder('D1')
                                    ->maxLength(20)
                                    ->columnSpan(1),
                                Forms\Components\Select::make('kind')
                                    ->label('النوع')
                                    ->options(TakeoffOpeningKind::class)
                                    ->default(TakeoffOpeningKind::Door->value)
                                    ->required()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('sill_height', $state === TakeoffOpeningKind::Window->value ? 0.9 : 0))
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('width')
                                    ->label('العرض')
                                    ->numeric()
                                    ->gt(0)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('height')
                                    ->label('الارتفاع')
                                    ->numeric()
                                    ->gt(0)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('sill_height')
                                    ->label('الجلسة')
                                    ->helperText('من الأرض')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('count')
                                    ->label('العدد')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->default(1)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                                Forms\Components\Select::make('other_space_id')
                                    ->label('بيفتح على')
                                    ->options(fn () => $project->takeoffSpaces()->pluck('name', 'id')->all())
                                    ->searchable()
                                    ->columnSpan(2),
                                Forms\Components\Select::make('work_item_id')
                                    ->label('بند التوريد')
                                    ->options(fn () => ProjectItemsRelationManager::catalogOptions($project))
                                    ->searchable()
                                    ->columnSpan(3),
                            ]),
                    ])
                    ->collapsible()
                    ->visible(fn (Get $get) => static::hasDimensions($get('type'))),
            ]);
    }

    public function table(Table $table): Table
    {
        $service = app(TakeoffService::class);

        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['openings', 'sharedOpenings.space'])
                ->withCount(['items', 'openings']))
            ->description(fn () => static::tableSummary($this->getOwnerRecord()))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الأوضة')
                    ->weight('bold')
                    ->description(fn (TakeoffSpace $record) => collect([$record->type?->getLabel(), $record->notes])->filter()->join(' · '))
                    ->searchable(),
                Tables\Columns\TextColumn::make('count')
                    ->label('التكرار')
                    ->formatStateUsing(fn (int $state) => '×'.$state)
                    ->badge()
                    ->color(fn (int $state) => $state > 1 ? 'warning' : 'gray'),
                Tables\Columns\TextColumn::make('dimensions')
                    ->label('الأبعاد (ط × ع × ارتفاع)')
                    ->state(fn (TakeoffSpace $record) => static::dimensionsLabel($record)),
                Tables\Columns\TextColumn::make('floor_area')
                    ->label('الأرضية')
                    ->state(fn (TakeoffSpace $record) => $record->type?->hasDimensions()
                        ? TakeoffCalculator::format($record->floorArea() * $record->count).' م²'
                        : '—'),
                Tables\Columns\TextColumn::make('wall_area')
                    ->label('الحوائط صافي')
                    ->state(fn (TakeoffSpace $record) => $record->type?->hasDimensions()
                        ? TakeoffCalculator::format(TakeoffCalculator::wallBandArea($record->attributesForCalculator(), null, null, $service->openingsAffecting($record))).' م²'
                        : '—'),
                Tables\Columns\TextColumn::make('items_count')
                    ->label('بنود')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('openings_count')
                    ->label('فتحات')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('source')
                    ->label('المصدر')
                    ->badge()
                    ->formatStateUsing(fn (TakeoffSpace $record) => static::sourceLabel($record))
                    ->color(fn (TakeoffSpace $record) => match (true) {
                        $record->isUnreviewedDraft() => 'warning',
                        $record->source === 'ai' => 'success',
                        default => 'gray',
                    })
                    ->tooltip(fn (TakeoffSpace $record) => $record->isUnreviewedDraft() ? 'مسودة: مش داخلة في الكميات لحد ما تأكدها' : null),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order', fn (): bool => static::canManage())
            ->paginated(false)
            ->headerActions([
                Tables\Actions\Action::make('approve_takeoff_site')
                    ->label('اعتماد الحصر (المهندس التنفيذي)')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('بتعتمد إن الكميات في الاستمارة صح. أي تعديل بعد كده بيلغي الاعتماد من الجهتين.')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can(TakeoffApprovalService::ROLES['site']['permission']))
                    ->visible(fn (): bool => ! app(TakeoffApprovalService::class)->approvals($this->getOwnerRecord())->has('site'))
                    ->action(function () {
                        app(TakeoffApprovalService::class)->approve($this->getOwnerRecord(), 'site', auth()->user());
                        Notification::make()->title('اتسجل اعتمادك للحصر')->success()->send();
                    }),
                Tables\Actions\Action::make('approve_takeoff_office')
                    ->label('اعتماد الحصر (المكتب الفني)')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('بتعتمد إن الكميات في الاستمارة صح. أي تعديل بعد كده بيلغي الاعتماد من الجهتين.')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can(TakeoffApprovalService::ROLES['office']['permission']))
                    ->visible(fn (): bool => ! app(TakeoffApprovalService::class)->approvals($this->getOwnerRecord())->has('office'))
                    ->action(function () {
                        app(TakeoffApprovalService::class)->approve($this->getOwnerRecord(), 'office', auth()->user());
                        Notification::make()->title('اتسجل اعتمادك للحصر')->success()->send();
                    }),
                Tables\Actions\CreateAction::make()
                    ->label('إضافة أوضة')
                    ->icon('heroicon-o-plus')
                    ->modalWidth('7xl')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['sort_order'] = (int) $this->getOwnerRecord()->takeoffSpaces()->max('sort_order') + 1;
                        $data['source'] = 'manual';

                        return $data;
                    }),
                $this->quantitiesAction(),
            ])
            ->actions([
                Tables\Actions\Action::make('confirm')
                    ->label('تأكيد')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (TakeoffSpace $record) => $record->isUnreviewedDraft())
                    ->authorize(fn (): bool => static::canManage())
                    ->requiresConfirmation()
                    ->modalHeading(fn (TakeoffSpace $record) => 'تأكيد مراجعة '.$record->name)
                    ->modalDescription('بعد التأكيد الأوضة هتدخل في الكميات. اتأكد من الأبعاد والتشطيبات والفتحات الأول.')
                    ->action(function (TakeoffSpace $record) {
                        app(DrawingAnalysisImporter::class)->confirm([$record]);

                        Notification::make()->title('اتأكدت الأوضة ودخلت في الكميات')->success()->send();
                    }),
                Tables\Actions\EditAction::make()->modalWidth('7xl'),
                Tables\Actions\Action::make('duplicate')
                    ->label('تكرار')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->authorize(fn (): bool => static::canManage())
                    ->modalHeading(fn (TakeoffSpace $record) => 'نسخة من '.$record->name)
                    ->modalDescription('بتتنسخ الأبعاد والتشطيبات والفتحات، وتقدر تعدّلها بعد كده.')
                    ->form(fn (TakeoffSpace $record) => [
                        Forms\Components\TextInput::make('name')
                            ->label('اسم الأوضة الجديدة')
                            ->default($record->name.' 2')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (TakeoffSpace $record, array $data) {
                        app(TakeoffService::class)->duplicate($record->load(['items', 'openings']), $data['name']);

                        Notification::make()->title('تم نسخ الأوضة')->success()->send();
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('confirm_selected')
                    ->label('تأكيد المراجعة')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->authorize(fn (): bool => static::canManage())
                    ->requiresConfirmation()
                    ->modalDescription('الأوض المختارة اللي جاية من الذكاء الاصطناعي هتدخل في الكميات.')
                    ->deselectRecordsAfterCompletion()
                    ->action(function ($records) {
                        $count = app(DrawingAnalysisImporter::class)->confirm($records);

                        Notification::make()->title("اتأكد {$count} أوضة")->success()->send();
                    }),
                Tables\Actions\DeleteBulkAction::make(),
            ])
            ->emptyStateHeading('لسه مفيش أوض في الاستمارة')
            ->emptyStateDescription('ضيف أوض المشروع بأبعادها، واختار نوع كل أوضة عشان تنزل تشطيباتها المعتادة. بعدها اضغط "الكميات وتحديث البنود".');
    }

    private function quantitiesAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('quantities')
            ->label('الكميات وتحديث البنود')
            ->icon('heroicon-o-calculator')
            ->color('success')
            ->slideOver()
            ->modalWidth('5xl')
            ->modalHeading('كميات الحصر مقارنة ببنود المشروع')
            ->modalDescription('اختار البنود اللي عايز تحدّث كمياتها في "بنود المشروع والخامات". البند الجديد بيتضاف من الكتالوج بخاماته.')
            ->modalSubmitActionLabel('تحديث البنود المختارة')
            ->modalSubmitAction(fn ($action) => static::canManage() ? $action : false)
            ->modalCancelActionLabel('إغلاق')
            ->form(function (): array {
                $rows = app(TakeoffService::class)->comparison($this->getOwnerRecord());

                $drafts = $this->getOwnerRecord()->takeoffSpaces()->where('source', 'ai')->whereNull('reviewed_at')->count();

                $schema = [
                    Forms\Components\Placeholder::make('drafts_warning')
                        ->hiddenLabel()
                        ->content(new HtmlString('<div style="padding:10px 12px;border-radius:10px;background:rgba(245,158,11,.12);color:#b45309;font-weight:600">'
                            ."⚠ فيه {$drafts} أوضة من الذكاء الاصطناعي لسه ما اتأكدتش، ومش داخلة في الكميات دي.</div>"))
                        ->visible($drafts > 0),
                    Forms\Components\Placeholder::make('comparison')
                        ->hiddenLabel()
                        ->content(static::comparisonHtml($rows)),
                ];

                if (static::canManage() && $rows->isNotEmpty()) {
                    $selectable = $rows->reject(fn (array $row) => in_array($row['status'], ['same', 'ambiguous'], true));

                    $schema[] = Forms\Components\CheckboxList::make('work_items')
                        ->label('البنود اللي هتتحدث')
                        ->options($selectable->mapWithKeys(fn (array $row) => [$row['work_item']->id => $row['work_item']->name])->all())
                        ->descriptions($selectable->mapWithKeys(fn (array $row) => [
                            $row['work_item']->id => ($row['status'] === 'new' ? 'جديد: ' : 'من '.TakeoffCalculator::format((float) $row['current'], 3).' لـ ')
                                .TakeoffCalculator::format($row['quantity'], 3).' '.$row['work_item']->unit->shortLabel(),
                        ])->all())
                        ->default($selectable->keys()->map(fn ($id) => (string) $id)->values()->all())
                        ->bulkToggleable()
                        ->columns(2);
                }

                return $schema;
            })
            ->action(function (array $data) {
                abort_unless(static::canManage(), 403);

                $result = app(TakeoffService::class)->apply($this->getOwnerRecord(), $data['work_items'] ?? []);

                $notification = Notification::make()
                    ->title("اتضاف {$result['added']} بند واتحدث {$result['updated']} بند")
                    ->success();

                if ($result['skipped']) {
                    $notification->body('متحدثوش لأن البند متكرر في بنود المشروع (عدّلهم بإيدك): '.implode('، ', $result['skipped']))->warning();
                }

                $notification->send();
            });
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private static function hasDimensions(mixed $type): bool
    {
        $type = $type instanceof TakeoffSpaceType ? $type : TakeoffSpaceType::tryFrom((string) $type);

        return $type?->hasDimensions() ?? true;
    }

    /**
     * The space being edited as calculator input, from the form state at the space level.
     */
    private static function spaceFromForm(Get $get, string $prefix = ''): array
    {
        return [
            'length' => $get($prefix.'length'),
            'width' => $get($prefix.'width'),
            'height' => $get($prefix.'height'),
            'area' => $get($prefix.'area'),
            'perimeter' => $get($prefix.'perimeter'),
            'count' => $get($prefix.'count'),
        ];
    }

    /**
     * The form's own openings, counted across every instance of the space.
     */
    private static function openingsFromForm(Get $get, string $prefix = ''): array
    {
        $count = TakeoffCalculator::count(['count' => $get($prefix.'count')]);

        return collect($get($prefix.'openings') ?? [])
            ->filter(fn ($opening) => (float) ($opening['width'] ?? 0) > 0 && (float) ($opening['height'] ?? 0) > 0)
            ->map(fn ($opening) => [
                'kind' => $opening['kind'] ?? null,
                'width' => (float) $opening['width'],
                'height' => (float) $opening['height'],
                'sill_height' => (float) ($opening['sill_height'] ?? 0),
                'total' => max(1, (int) ($opening['count'] ?? 1)) * $count,
            ])
            ->values()
            ->all();
    }

    private static function geometrySummary(Get $get): HtmlString
    {
        $space = static::spaceFromForm($get);
        $count = TakeoffCalculator::count($space);
        $area = TakeoffCalculator::floorArea($space);
        $perimeter = TakeoffCalculator::perimeter($space);
        $walls = TakeoffCalculator::wallBandArea($space, null, null, static::openingsFromForm($get));
        $suffix = $count > 1 ? " (لـ {$count} أوض)" : '';

        return new HtmlString('<div style="display:flex;gap:20px;flex-wrap:wrap;font-size:13px">'
            .'<span>الأرضية: <b>'.TakeoffCalculator::format($area * $count).' م²</b>'.$suffix.'</span>'
            .'<span>المحيط: <b>'.TakeoffCalculator::format($perimeter).' م</b></span>'
            .'<span>الحوائط صافي: <b>'.TakeoffCalculator::format($walls).' م²</b>'.$suffix.'</span>'
            .'</div>');
    }

    private static function lineQuantityLabel(Get $get): string
    {
        $workItem = filled($get('work_item_id')) ? WorkItem::withTrashed()->find($get('work_item_id')) : null;

        $quantity = TakeoffCalculator::lineQuantity(
            static::spaceFromForm($get, '../../'),
            ['basis' => $get('basis'), 'from_height' => $get('from_height'), 'to_height' => $get('to_height'), 'quantity' => $get('quantity')],
            static::openingsFromForm($get, '../../'),
        );

        return TakeoffCalculator::format($quantity, 3).' '.($workItem?->unit?->shortLabel() ?? '');
    }

    private static function dimensionsLabel(TakeoffSpace $record): string
    {
        if (! $record->type?->hasDimensions()) {
            return '—';
        }

        $parts = filled($record->length) && filled($record->width)
            ? TakeoffCalculator::format((float) $record->length).' × '.TakeoffCalculator::format((float) $record->width)
            : 'مساحة '.TakeoffCalculator::format($record->floorArea());

        return $parts.(filled($record->height) ? ' × '.TakeoffCalculator::format((float) $record->height) : '');
    }

    private static function sourceLabel(?TakeoffSpace $record): string
    {
        return match (true) {
            $record === null || $record->source !== 'ai' => 'يدوي',
            $record->reviewed_at === null => 'ذكاء اصطناعي – مسودة',
            default => 'ذكاء اصطناعي – متأكد',
        };
    }

    private static function tableSummary(Project $project): ?string
    {
        $spaces = $project->takeoffSpaces()->get();

        if ($spaces->isEmpty()) {
            return null;
        }

        $counted = $spaces->reject(fn (TakeoffSpace $space) => $space->isUnreviewedDraft());
        $area = $counted->filter(fn (TakeoffSpace $space) => $space->type?->hasDimensions())
            ->sum(fn (TakeoffSpace $space) => $space->floorArea() * $space->count);
        $drafts = $spaces->count() - $counted->count();

        $approvals = app(TakeoffApprovalService::class)->approvals($project);
        $approvalText = collect(TakeoffApprovalService::ROLES)
            ->map(fn (array $role, string $key) => isset($approvals[$key])
                ? "✅ {$role['label']}: {$approvals[$key]->approver?->name} ({$approvals[$key]->approved_at->format('d/m')})"
                : "⏳ {$role['label']}: لسه")
            ->join(' · ');

        return 'إجمالي المساحة: '.TakeoffCalculator::format($area).' م² · عدد الأوض: '.$counted->sum('count')
            .($drafts ? " · {$drafts} مسودة من الذكاء الاصطناعي مستنية مراجعة (مش محسوبة)" : '')
            .' — اعتماد الحصر: '.$approvalText;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array>  $rows
     */
    private static function comparisonHtml($rows): HtmlString
    {
        if ($rows->isEmpty()) {
            return new HtmlString('<p style="opacity:.7">لسه مفيش كميات. ضيف أوض وتشطيباتها الأول.</p>');
        }

        $cell = 'padding:7px 9px;border-bottom:1px solid rgba(127,127,127,.2);vertical-align:top';
        $badges = [
            'new' => ['جديد', '#2563eb'],
            'changed' => ['هيتغير', '#d97706'],
            'same' => ['زي ما هو', '#16a34a'],
            'ambiguous' => ['متكرر في البنود', '#dc2626'],
        ];

        $body = '';
        foreach ($rows as $row) {
            [$label, $color] = $badges[$row['status']];
            $unit = e($row['work_item']->unit->shortLabel());
            $details = collect($row['lines'])
                ->map(fn (array $line) => e($line['label']).': '.e($line['detail']).' = '.TakeoffCalculator::format($line['quantity'], 3))
                ->join('<br>');

            $body .= '<tr>'
                .'<td style="'.$cell.'"><div style="font-weight:600">'.e($row['work_item']->name).'</div>'
                .'<details style="font-size:12px;opacity:.8;margin-top:2px"><summary style="cursor:pointer">التفصيل ('.count($row['lines']).')</summary>'.$details.'</details></td>'
                .'<td style="'.$cell.';font-weight:700;white-space:nowrap">'.TakeoffCalculator::format($row['quantity'], 3).' '.$unit.'</td>'
                .'<td style="'.$cell.';white-space:nowrap">'.($row['current'] === null ? '—' : TakeoffCalculator::format($row['current'], 3).' '.$unit).'</td>'
                .'<td style="'.$cell.'"><span style="color:'.$color.';font-weight:700;font-size:12px">'.$label.'</span></td>'
                .'</tr>';
        }

        return new HtmlString('<table style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr style="text-align:start;opacity:.75">'
            .'<th style="'.$cell.'">البند</th><th style="'.$cell.'">كمية الحصر</th><th style="'.$cell.'">في بنود المشروع</th><th style="'.$cell.'">الحالة</th>'
            .'</tr></thead><tbody>'.$body.'</tbody></table>');
    }
}
