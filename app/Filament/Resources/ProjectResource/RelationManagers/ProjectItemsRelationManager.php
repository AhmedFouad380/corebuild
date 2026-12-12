<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\MaterialUnit;
use App\Enums\ProjectType;
use App\Enums\WorkSection;
use App\Filament\Resources\WorkItemResource;
use App\Models\Craftsman;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectSubPhase;
use App\Models\WorkItem;
use App\Services\ProjectItemsService;
use App\Support\Excel\ExportExcelAction;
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
 * The project's bill of quantities: work items picked from the catalog for the project's
 * type, with quantities, craftsmen and the materials each one needs.
 */
class ProjectItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'بنود المشروع والخامات';

    protected static ?string $modelLabel = 'بند';

    protected static ?string $pluralModelLabel = 'بنود المشروع';

    protected static ?string $icon = 'heroicon-o-clipboard-document-list';

    // Planning work: editable from the project's view page too (the policy still applies).
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_project_items');
    }

    private static function canSeeMoney(): bool
    {
        return (bool) auth()->user()?->canSeeProjectFinancials();
    }

    private static function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_project_items');
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('البند')
                    ->schema([
                        Forms\Components\Select::make('work_item_id')
                            ->label('من الكتالوج')
                            ->helperText('اختيار بند من الكتالوج بينزّل بياناته وخاماته، وتقدر تعدّلهم للمشروع ده')
                            ->options(fn () => static::catalogOptions($this->getOwnerRecord()))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, Set $set) => static::fillFromCatalog($state, $set))
                            ->visibleOn('create')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('name')
                            ->label('اسم البند')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(2),
                        Forms\Components\Select::make('section')
                            ->label('الباب')
                            ->options(WorkSection::class)
                            ->required()
                            ->native(false),
                        Forms\Components\TextInput::make('quantity')
                            ->label('الكمية')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required()
                            ->live(onBlur: true),
                        Forms\Components\Select::make('unit')
                            ->label('الوحدة')
                            ->options(MaterialUnit::class)
                            ->required()
                            ->native(false),
                        Forms\Components\TextInput::make('labor_rate')
                            ->label('المصنعية للوحدة')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true)
                            ->visible(fn (): bool => static::canSeeMoney()),
                        Forms\Components\Select::make('craftsman_id')
                            ->label('الصنايعي المسؤول')
                            ->options(fn () => static::craftsmanOptions())
                            ->searchable(),
                        Forms\Components\Select::make('project_sub_phase_id')
                            ->label('بند التنفيذ المرتبط')
                            ->options(fn () => static::subPhaseOptions($this->getOwnerRecord()))
                            ->searchable(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات / المكان')
                            ->placeholder('مثال: الحمام الرئيسي، الصالة والسفرة')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(4),

                Forms\Components\Section::make('الخامات المطلوبة للبند')
                    ->description('الكمية المطلوبة = كمية البند × المعدل × (1 + الهالك)')
                    ->schema([
                        Forms\Components\Repeater::make('materials')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->defaultItems(0)
                            ->addActionLabel('إضافة خامة')
                            ->live()
                            ->columns(12)
                            ->schema([
                                Forms\Components\Select::make('material_id')
                                    ->label('الخامة')
                                    ->relationship('material', 'name', fn (Builder $query) => $query->where('is_active', true))
                                    ->searchable(['name', 'code', 'brand'])
                                    ->required()
                                    ->distinct()
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set) {
                                        $set('unit_price', Material::find($state)?->current_price);
                                    })
                                    ->columnSpan(4),
                                Forms\Components\TextInput::make('quantity_per_unit')
                                    ->label('المعدل للوحدة')
                                    ->numeric()
                                    ->required()
                                    ->gt(0)
                                    ->live(onBlur: true)
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('waste_percent')
                                    ->label('الهالك %')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->columnSpan(2),
                                Forms\Components\Placeholder::make('needed')
                                    ->label('المطلوب')
                                    ->content(fn (Get $get) => static::formatQuantity(static::neededQuantity($get)).' '.Material::find($get('material_id'))?->unit?->shortLabel())
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('unit_price')
                                    ->label('سعر الوحدة')
                                    ->numeric()
                                    ->minValue(0)
                                    ->live(onBlur: true)
                                    ->hint(fn (Get $get) => static::priceHint($get('material_id'), $get('unit_price')))
                                    ->hintColor('warning')
                                    ->visible(fn (): bool => static::canSeeMoney())
                                    ->columnSpan(2),
                            ]),
                    ]),

                Forms\Components\Section::make('التكلفة التقديرية')
                    ->schema([
                        Forms\Components\Placeholder::make('cost_summary')
                            ->hiddenLabel()
                            ->content(fn (Get $get) => static::costSummary($get)),
                    ])
                    ->visible(fn (): bool => static::canSeeMoney()),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['craftsman', 'subPhase'])->withCount('materials'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('البند')
                    ->weight('bold')
                    ->wrap()
                    ->description(fn (ProjectItem $record) => collect([$record->notes, $record->subPhase?->name ? 'التنفيذ: '.$record->subPhase->name : null])->filter()->join(' · ') ?: null)
                    ->searchable(),
                Tables\Columns\TextInputColumn::make('quantity')
                    ->label('الكمية')
                    ->type('number')
                    ->rules(['required', 'numeric', 'min:0'])
                    ->visible(fn (): bool => static::canManage()),
                Tables\Columns\TextColumn::make('quantity_display')
                    ->label('الكمية')
                    ->state(fn (ProjectItem $record) => static::formatQuantity((float) $record->quantity))
                    ->hidden(fn (): bool => static::canManage()),
                Tables\Columns\TextColumn::make('unit')
                    ->label('الوحدة')
                    ->formatStateUsing(fn (MaterialUnit $state) => $state->shortLabel()),
                Tables\Columns\TextColumn::make('craftsman.name')
                    ->label('الصنايعي')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('materials_count')
                    ->label('خامات')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('materials_total')
                    ->label('الخامات')
                    ->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('الخامات'))
                    ->visible(fn (): bool => static::canSeeMoney()),
                Tables\Columns\TextColumn::make('labor_total')
                    ->label('المصنعية')
                    ->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('المصنعية'))
                    ->visible(fn (): bool => static::canSeeMoney()),
                Tables\Columns\TextColumn::make('total')
                    ->label('الإجمالي')
                    ->money('EGP')
                    ->weight('bold')
                    ->color('primary')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('إجمالي التكلفة'))
                    ->visible(fn (): bool => static::canSeeMoney()),
            ])
            ->defaultGroup(
                Tables\Grouping\Group::make('section')
                    ->label('الباب')
                    ->getTitleFromRecordUsing(fn (ProjectItem $record) => $record->section?->getLabel() ?? 'بدون باب')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw(WorkItemResource::sectionOrderSql().' '.$direction))
                    ->collapsible()
            )
            ->defaultSort('sort_order')
            ->filters([
                Tables\Filters\SelectFilter::make('section')
                    ->label('الباب')
                    ->options(WorkSection::class),
                Tables\Filters\SelectFilter::make('craftsman_id')
                    ->label('الصنايعي')
                    ->relationship('craftsman', 'name'),
            ])
            ->headerActions([
                ExportExcelAction::make()
                    ->filename(fn () => 'بنود الأعمال - '.$this->getOwnerRecord()->name)
                    ->columns(fn () => array_filter([
                        'الباب' => fn (ProjectItem $i) => $i->section?->getLabel(),
                        'البند' => 'name',
                        'الكمية' => fn (ProjectItem $i) => (float) $i->quantity,
                        'الوحدة' => fn (ProjectItem $i) => $i->unit?->shortLabel(),
                        'الصنايعي' => 'craftsman.name',
                        'التنفيذ' => 'subPhase.name',
                        'الخامات' => static::canSeeMoney() ? fn (ProjectItem $i) => (float) $i->materials_total : null,
                        'المصنعية' => static::canSeeMoney() ? fn (ProjectItem $i) => (float) $i->labor_total : null,
                        'الإجمالي' => static::canSeeMoney() ? fn (ProjectItem $i) => (float) $i->total : null,
                        'ملاحظات' => 'notes',
                    ]))
                    ->totals(['الخامات', 'المصنعية', 'الإجمالي']),
                $this->addFromCatalogAction(),
                Tables\Actions\CreateAction::make()
                    ->label('بند مخصص')
                    ->icon('heroicon-o-plus')
                    ->color('gray')
                    ->modalWidth('6xl')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['sort_order'] = (int) $this->getOwnerRecord()->items()->max('sort_order') + 1;

                        return $data;
                    }),
                $this->materialsSummaryAction(),
                Tables\Actions\Action::make('refresh_prices')
                    ->label('تحديث الأسعار')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('هيتم تسعير كل خامات بنود المشروع بأسعارها الحالية في شاشة الخامات.')
                    ->authorize(fn (): bool => static::canManage() && static::canSeeMoney())
                    ->action(function () {
                        $changed = app(ProjectItemsService::class)->refreshPrices($this->getOwnerRecord());

                        Notification::make()
                            ->title($changed ? "تم تحديث سعر {$changed} خامة" : 'كل الأسعار محدثة بالفعل')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('6xl'),
                Tables\Actions\EditAction::make()->modalWidth('6xl'),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('لسه مفيش بنود للمشروع')
            ->emptyStateDescription('اضغط "إضافة بنود من الكتالوج" واختار البنود اللي هتشتغل فيها حسب نوع المشروع.');
    }

    private function addFromCatalogAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('add_from_catalog')
            ->label('إضافة بنود من الكتالوج')
            ->icon('heroicon-o-squares-plus')
            ->color('primary')
            ->slideOver()
            ->modalWidth('4xl')
            ->modalHeading('اختار البنود اللي هتشتغل فيها')
            ->modalDescription(fn () => 'البنود المعروضة خاصة بنوع المشروع: '.static::projectTypeLabel($this->getOwnerRecord())
                .'. اكتب الكميات بعد الإضافة من الجدول على طول.')
            ->modalSubmitActionLabel('إضافة البنود المختارة')
            ->authorize(fn (): bool => static::canManage())
            ->form(function (): array {
                $project = $this->getOwnerRecord();
                $added = $project->items()->whereNotNull('work_item_id')->pluck('work_item_id')->all();

                $groups = WorkItem::query()
                    ->withCount('materials')
                    ->where('is_active', true)
                    ->forProjectType($project->project_type)
                    ->orderBy('name')
                    ->get()
                    ->groupBy(fn (WorkItem $item) => $item->section?->value ?? 'other')
                    ->sortBy(fn ($items, string $key) => WorkSection::tryFrom($key)?->order() ?? 999);

                if ($groups->isEmpty()) {
                    return [
                        Forms\Components\Placeholder::make('empty')
                            ->hiddenLabel()
                            ->content('لا توجد بنود في الكتالوج لنوع المشروع ده. ضيف بنود من شاشة "كتالوج البنود".'),
                    ];
                }

                return $groups->map(fn ($items, string $key) => Forms\Components\Section::make(WorkSection::tryFrom($key)?->getLabel() ?? 'بنود أخرى')
                    ->schema([
                        Forms\Components\CheckboxList::make("sections.{$key}")
                            ->hiddenLabel()
                            ->options($items->pluck('name', 'id')->all())
                            ->descriptions($items->mapWithKeys(fn (WorkItem $item) => [
                                $item->id => $item->unit->shortLabel().' · '.$item->materials_count.' خامة'.(in_array($item->id, $added) ? ' · متضاف بالفعل' : ''),
                            ])->all())
                            ->disableOptionWhen(fn (string $value): bool => in_array((int) $value, $added, true))
                            ->bulkToggleable()
                            ->columns(2),
                    ])
                    ->collapsible()
                    ->compact())
                    ->values()
                    ->all();
            })
            ->action(function (array $data) {
                $project = $this->getOwnerRecord();
                $ids = collect($data['sections'] ?? [])->flatten()->filter()->map(fn ($id) => (int) $id)->unique();
                $service = app(ProjectItemsService::class);

                WorkItem::query()->whereIn('id', $ids)->get()
                    ->sortBy(fn (WorkItem $item) => [$item->section?->order() ?? 999, $item->name])
                    ->each(fn (WorkItem $item) => $service->addFromCatalog($project, $item));

                Notification::make()
                    ->title($ids->isEmpty() ? 'لم يتم اختيار بنود' : "تمت إضافة {$ids->count()} بند بخاماتهم")
                    ->body($ids->isEmpty() ? null : 'اكتب كمية كل بند في الجدول عشان الخامات والتكلفة تتحسب.')
                    ->success()
                    ->send();
            });
    }

    private function materialsSummaryAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('materials_summary')
            ->label('الخامات المطلوبة')
            ->icon('heroicon-o-cube')
            ->color('info')
            ->modalHeading('إجمالي الخامات المطلوبة للمشروع')
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('إغلاق')
            ->modalContent(fn () => static::materialsSummaryHtml($this->getOwnerRecord()));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, array<int, string>> active catalog items for the project's type, by section
     */
    public static function catalogOptions(Project $project): array
    {
        return WorkItem::query()
            ->where('is_active', true)
            ->forProjectType($project->project_type)
            ->orderBy('name')
            ->get()
            ->sortBy(fn (WorkItem $item) => $item->section?->order() ?? 999)
            ->groupBy(fn (WorkItem $item) => $item->section?->getLabel() ?? 'بنود أخرى')
            ->map(fn ($items) => $items->pluck('name', 'id')->all())
            ->all();
    }

    private static function fillFromCatalog(?string $workItemId, Set $set): void
    {
        $workItem = $workItemId ? WorkItem::with('materials.material')->find($workItemId) : null;

        if (! $workItem) {
            return;
        }

        $set('name', $workItem->name);
        $set('section', $workItem->section?->value);
        $set('unit', $workItem->unit?->value);
        $set('labor_rate', (float) $workItem->labor_rate);
        $set('materials', $workItem->materials->mapWithKeys(fn ($line) => [(string) Str::uuid() => [
            'material_id' => $line->material_id,
            'quantity_per_unit' => (float) $line->quantity_per_unit,
            'waste_percent' => (float) $line->waste_percent,
            'unit_price' => $line->material?->current_price !== null ? (float) $line->material->current_price : null,
        ]])->all());
    }

    /**
     * @return array<string, array<int, string>> active craftsmen grouped by trade
     */
    private static function craftsmanOptions(): array
    {
        return Craftsman::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Craftsman $craftsman) => $craftsman->trade?->getLabel() ?? 'أخرى')
            ->map(fn ($craftsmen) => $craftsmen->pluck('name', 'id')->all())
            ->all();
    }

    /**
     * @return array<string, array<int, string>> the project's sub-phases grouped by phase
     */
    private static function subPhaseOptions(Project $project): array
    {
        return ProjectSubPhase::query()
            ->whereHas('phase', fn ($q) => $q->where('project_id', $project->id))
            ->with('phase')
            ->orderBy('order_index')
            ->get()
            ->groupBy(fn (ProjectSubPhase $sub) => $sub->phase?->name ?? '—')
            ->map(fn ($subs) => $subs->pluck('name', 'id')->all())
            ->all();
    }

    private static function projectTypeLabel(Project $project): string
    {
        return ProjectType::tryFrom((string) $project->project_type)?->getLabel() ?? 'غير محدد';
    }

    private static function neededQuantity(Get $get): float
    {
        return round(
            (float) $get('../../quantity') * (float) $get('quantity_per_unit') * (1 + (float) $get('waste_percent') / 100),
            3,
        );
    }

    private static function formatQuantity(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ','), '0'), '.') ?: '0';
    }

    private static function priceHint(mixed $materialId, mixed $unitPrice): ?string
    {
        $current = $materialId ? Material::find($materialId)?->current_price : null;

        if ($current === null) {
            return $materialId ? 'الخامة من غير سعر' : null;
        }

        return filled($unitPrice) && (float) $unitPrice !== (float) $current
            ? 'السعر الحالي '.number_format((float) $current, 2)
            : null;
    }

    private static function costSummary(Get $get): HtmlString
    {
        $quantity = (float) $get('quantity');
        $materialsCents = 0;
        $missing = 0;

        foreach ($get('materials') ?? [] as $line) {
            $needed = $quantity * (float) ($line['quantity_per_unit'] ?? 0) * (1 + (float) ($line['waste_percent'] ?? 0) / 100);

            if (blank($line['unit_price'] ?? null)) {
                $missing++;

                continue;
            }

            $materialsCents += (int) round(round($needed, 3) * (float) $line['unit_price'] * 100);
        }

        $laborCents = (int) round($quantity * (float) $get('labor_rate') * 100);
        $money = fn (int $cents) => number_format($cents / 100, 2).' ج.م';

        $html = '<div style="display:flex;gap:24px;flex-wrap:wrap">'
            .'<div>الخامات: <b>'.$money($materialsCents).'</b></div>'
            .'<div>المصنعية: <b>'.$money($laborCents).'</b></div>'
            .'<div>الإجمالي: <b style="font-size:16px">'.$money($materialsCents + $laborCents).'</b></div>';

        if ($quantity > 0) {
            $html .= '<div>تكلفة الوحدة: <b>'.$money((int) round(($materialsCents + $laborCents) / $quantity)).'</b></div>';
        }

        $html .= '</div>';

        if ($missing) {
            $html .= '<div style="margin-top:8px;color:#b45309">⚠ '.$missing.' خامة من غير سعر ومش داخلة في الإجمالي.</div>';
        }

        return new HtmlString($html);
    }

    public static function materialsSummaryHtml(Project $project): HtmlString
    {
        $rows = app(ProjectItemsService::class)->materialsSummary($project);

        if ($rows->isEmpty()) {
            return new HtmlString('<p style="opacity:.7">لا توجد خامات بعد. ضيف بنود واكتب كمياتها.</p>');
        }

        $showMoney = static::canSeeMoney();
        $cell = 'padding:7px 9px;border-bottom:1px solid rgba(127,127,127,.2)';
        $money = fn (?float $value) => $value === null ? '—' : number_format($value, 2);

        $head = '<th style="'.$cell.'">الخامة</th><th style="'.$cell.'">الكمية المطلوبة</th>';
        if ($showMoney) {
            $head .= '<th style="'.$cell.'">سعر التسعير</th><th style="'.$cell.'">السعر الحالي</th><th style="'.$cell.'">الإجمالي</th>';
        }
        $head .= '<th style="'.$cell.'">البنود</th>';

        $body = '';
        $grandCents = 0;
        $missing = 0;

        foreach ($rows as $row) {
            $material = $row['material'];
            $grandCents += (int) round($row['total'] * 100);
            $missing += $row['unit_price'] === null ? 1 : 0;

            $body .= '<tr>'
                .'<td style="'.$cell.';font-weight:600">'.e($material?->name ?? '—').'</td>'
                .'<td style="'.$cell.'">'.static::formatQuantity($row['quantity']).' '.e((string) $material?->unit?->shortLabel()).'</td>';

            if ($showMoney) {
                $current = $row['current_price'];
                $changed = $current !== null && $row['unit_price'] !== null && round($current, 2) !== round($row['unit_price'], 2);

                $body .= '<td style="'.$cell.'">'.($row['unit_price'] === null ? '<span style="color:#dc2626">بدون سعر</span>' : $money($row['unit_price'])).'</td>'
                    .'<td style="'.$cell.($changed ? ';color:#d97706;font-weight:700' : '').'">'.$money($current).'</td>'
                    .'<td style="'.$cell.';font-weight:700">'.$money($row['total']).'</td>';
            }

            $body .= '<td style="'.$cell.';font-size:12px;opacity:.75">'.e(implode('، ', $row['items'])).'</td></tr>';
        }

        $html = '<table style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr style="text-align:start;opacity:.75">'
            .$head.'</tr></thead><tbody>'.$body.'</tbody></table>';

        if ($showMoney) {
            $html .= '<div style="margin-top:12px;font-size:15px">إجمالي تكلفة الخامات: <b>'.number_format($grandCents / 100, 2).' ج.م</b></div>';

            if ($missing) {
                $html .= '<div style="margin-top:6px;color:#b45309">⚠ '.$missing.' خامة من غير سعر. سجّل أسعارها من شاشة الخامات وبعدين اضغط "تحديث الأسعار".</div>';
            }
        }

        return new HtmlString($html);
    }
}
