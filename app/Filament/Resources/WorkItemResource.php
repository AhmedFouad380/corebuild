<?php

namespace App\Filament\Resources;

use App\Enums\CraftsmanTrade;
use App\Enums\MaterialUnit;
use App\Enums\ProjectType;
use App\Enums\WorkSection;
use App\Filament\Resources\WorkItemResource\Pages;
use App\Models\Material;
use App\Models\SubPhaseTemplate;
use App\Models\WorkItem;
use App\Services\WorkItemCosting;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class WorkItemResource extends Resource
{
    protected static ?string $model = WorkItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-squares-plus';
    protected static ?string $modelLabel = 'بند';
    protected static ?string $pluralModelLabel = 'كتالوج البنود';
    protected static ?string $navigationGroup = 'الخامات والتوريد';
    protected static ?int $navigationSort = 0;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات البند')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم البند')
                            ->placeholder('مثال: سيراميك أرضيات 60×60 شامل اللاصق والترويب')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(2),
                        Forms\Components\TextInput::make('code')
                            ->label('الكود')
                            ->unique(ignoreRecord: true)
                            ->maxLength(50),
                        Forms\Components\Select::make('unit')
                            ->label('وحدة البند')
                            ->options(MaterialUnit::class)
                            ->required()
                            ->live()
                            ->native(false),
                        Forms\Components\Select::make('section')
                            ->label('الباب')
                            ->options(WorkSection::class)
                            ->required()
                            ->searchable()
                            ->native(false),
                        Forms\Components\Select::make('trade')
                            ->label('الحرفة')
                            ->options(CraftsmanTrade::class)
                            ->searchable()
                            ->native(false),
                        Forms\Components\TextInput::make('labor_rate')
                            ->label('المصنعية للوحدة')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true),
                        Forms\Components\TextInput::make('daily_output')
                            ->label('إنتاجية اليوم')
                            ->helperText('كام وحدة الصنايعي (أو الفريق) بيخلّص في اليوم. منها بتتحسب مدة البند في الجدول التفصيلي')
                            ->numeric()
                            ->minValue(0.01),
                        Forms\Components\Select::make('sub_phase_template_id')
                            ->label('بند القالب المرتبط')
                            ->helperText('عشان البند ينزل في مكانه في مراحل المشروع ومعاه أسئلة الاستلام')
                            ->options(fn () => static::subPhaseTemplateOptions())
                            ->searchable()
                            ->columnSpan(2),
                        Forms\Components\Toggle::make('is_active')
                            ->label('نشط')
                            ->default(true)
                            ->inline(false),
                        Forms\Components\CheckboxList::make('project_types')
                            ->label('أنواع المشاريع اللي البند بيظهر فيها')
                            ->helperText('لو مفيش ولا نوع متعلّم، البند بيظهر في كل الأنواع')
                            ->options(ProjectType::class)
                            ->columns(4)
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('description')
                            ->label('المواصفات ونطاق العمل')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('الخامات المستهلكة لكل وحدة')
                    ->description('معدل الاستهلاك لوحدة واحدة من البند، والهالك بيتضاف عليه')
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
                                    ->preload()
                                    ->required()
                                    ->distinct()
                                    ->live()
                                    ->columnSpan(5),
                                Forms\Components\TextInput::make('quantity_per_unit')
                                    ->label('المعدل للوحدة')
                                    ->numeric()
                                    ->required()
                                    ->gt(0)
                                    ->live(onBlur: true)
                                    ->suffix(fn (Get $get) => Material::find($get('material_id'))?->unit?->shortLabel())
                                    ->columnSpan(3),
                                Forms\Components\TextInput::make('waste_percent')
                                    ->label('الهالك')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->default(0)
                                    ->suffix('%')
                                    ->live(onBlur: true)
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('notes')
                                    ->label('ملاحظة')
                                    ->columnSpan(2),
                            ]),
                    ]),

                Forms\Components\Section::make('تكلفة الوحدة بأسعار النهارده')
                    ->schema([
                        Forms\Components\Placeholder::make('cost_preview')
                            ->hiddenLabel()
                            ->content(fn (Get $get) => static::breakdownHtml(
                                app(WorkItemCosting::class)->forFormState($get('materials') ?? [], $get('labor_rate')),
                                MaterialUnit::tryFrom((string) ($get('unit') instanceof MaterialUnit ? $get('unit')->value : $get('unit')))?->shortLabel(),
                            )),
                    ])
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_materials')),
            ]);
    }

    public static function table(Table $table): Table
    {
        $costing = app(WorkItemCosting::class);

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('البند')
                    ->description(fn (WorkItem $record) => $record->code)
                    ->searchable(['name', 'code'])
                    ->sortable()
                    ->weight('bold')
                    ->wrap(),
                Tables\Columns\TextColumn::make('trade')
                    ->label('الحرفة')
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('project_types')
                    ->label('أنواع المشاريع')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state) => ProjectType::tryFrom($state)?->getLabel() ?? $state)
                    ->placeholder('كل الأنواع')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('unit')
                    ->label('الوحدة')
                    ->formatStateUsing(fn (MaterialUnit $state) => $state->shortLabel()),
                Tables\Columns\TextColumn::make('materials_count')
                    ->label('خامات')
                    ->counts('materials')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('labor_rate')
                    ->label('المصنعية / وحدة')
                    ->money('EGP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('unit_cost')
                    ->label('التكلفة / وحدة')
                    ->state(fn (WorkItem $record) => $costing->forWorkItem($record)['unit_cost'])
                    ->money('EGP')
                    ->weight('bold')
                    ->description(function (WorkItem $record) use ($costing): ?string {
                        $cost = $costing->forWorkItem($record);

                        return collect([
                            $cost['missing_prices'] ? "{$cost['missing_prices']} خامة بدون سعر" : null,
                            $cost['stale_prices'] ? "{$cost['stale_prices']} سعر قديم" : null,
                        ])->filter()->join(' · ') ?: null;
                    })
                    ->color(function (WorkItem $record) use ($costing): string {
                        $cost = $costing->forWorkItem($record);

                        return $cost['missing_prices'] || $cost['stale_prices'] ? 'danger' : 'success';
                    })
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_materials')),
                Tables\Columns\TextColumn::make('subPhaseTemplate.name')
                    ->label('بند القالب')
                    ->limit(30)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean()
                    ->toggleable(),
            ])
            ->defaultSort('name')
            ->defaultGroup(
                Tables\Grouping\Group::make('section')
                    ->label('الباب')
                    ->getTitleFromRecordUsing(fn (WorkItem $record) => $record->section?->getLabel() ?? 'بدون باب')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw(static::sectionOrderSql().' '.$direction))
                    ->collapsible()
            )
            ->filters([
                Tables\Filters\SelectFilter::make('project_type')
                    ->label('نوع المشروع')
                    ->options(ProjectType::class)
                    ->query(fn (Builder $query, array $data) => $query->forProjectType($data['value'] ?? null)),
                Tables\Filters\SelectFilter::make('section')
                    ->label('الباب')
                    ->options(WorkSection::class),
                Tables\Filters\SelectFilter::make('trade')
                    ->label('الحرفة')
                    ->options(CraftsmanTrade::class),
                Tables\Filters\TernaryFilter::make('is_active')->label('نشط'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('calculate')
                    ->label('احسب كمية')
                    ->icon('heroicon-o-calculator')
                    ->color('info')
                    ->modalHeading(fn (WorkItem $record) => "حساب تكلفة: {$record->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('view_materials'))
                    ->form([
                        Forms\Components\TextInput::make('quantity')
                            ->label('الكمية')
                            ->numeric()
                            ->default(1)
                            ->minValue(0)
                            ->live(debounce: 500)
                            ->suffix(fn (WorkItem $record) => $record->unit->shortLabel()),
                        Forms\Components\Placeholder::make('breakdown')
                            ->hiddenLabel()
                            ->content(fn (Get $get, WorkItem $record) => static::breakdownHtml(
                                app(WorkItemCosting::class)->forWorkItem($record, max(0, (float) $get('quantity'))),
                                $record->unit->shortLabel(),
                            )),
                    ]),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * ORDER BY expression putting sections in execution order (WorkSection case order).
     */
    public static function sectionOrderSql(string $column = 'section'): string
    {
        $cases = collect(WorkSection::cases())
            ->map(fn (WorkSection $section) => "WHEN '{$section->value}' THEN {$section->order()}")
            ->join(' ');

        return "CASE {$column} {$cases} ELSE 999 END";
    }

    /**
     * @return array<string, array<int, string>> sub-phase templates grouped by "template › phase"
     */
    public static function subPhaseTemplateOptions(): array
    {
        return SubPhaseTemplate::query()
            ->with('phaseTemplate.template')
            ->orderBy('phase_template_id')
            ->orderBy('order_index')
            ->get()
            ->groupBy(fn (SubPhaseTemplate $sub) => ($sub->phaseTemplate?->template?->name ?? '—').' › '.($sub->phaseTemplate?->name ?? '—'))
            ->map(fn ($subs) => $subs->pluck('name', 'id')->all())
            ->all();
    }

    /**
     * Cost table for a WorkItemCosting result.
     */
    public static function breakdownHtml(array $cost, ?string $unitLabel = null): HtmlString
    {
        $money = fn (?float $value) => $value === null ? '—' : number_format($value, 2);
        $qty = fn (float $value) => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
        $cell = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.2)';

        $rows = '';
        foreach ($cost['materials'] as $line) {
            $price = $line['unit_price'] === null
                ? '<span style="color:#dc2626;font-weight:700">بدون سعر</span>'
                : $money($line['unit_price']).($line['is_stale'] ? ' <span style="color:#d97706" title="سعر قديم">⚠</span>' : '');

            $rows .= '<tr>'
                ."<td style=\"{$cell}\">".e($line['name']).'</td>'
                ."<td style=\"{$cell}\" dir=\"ltr\">".$qty($line['quantity_per_unit']).($line['waste_percent'] ? ' +'.$qty($line['waste_percent']).'%' : '').'</td>'
                ."<td style=\"{$cell}\">".$qty($line['quantity']).' '.e((string) $line['unit']).'</td>'
                ."<td style=\"{$cell}\">".$price.'</td>'
                ."<td style=\"{$cell};font-weight:700\">".$money($line['total']).'</td>'
                .'</tr>';
        }

        if ($rows === '') {
            $rows = "<tr><td colspan=\"5\" style=\"{$cell};opacity:.7\">لا توجد خامات مضافة</td></tr>";
        }

        $quantityLabel = $qty($cost['quantity']).($unitLabel ? ' '.e($unitLabel) : '');

        $html = '<table style="width:100%;border-collapse:collapse;font-size:13px">'
            .'<thead><tr style="text-align:start;opacity:.75">'
            ."<th style=\"{$cell}\">الخامة</th><th style=\"{$cell}\">المعدل + الهالك</th><th style=\"{$cell}\">الكمية المطلوبة</th><th style=\"{$cell}\">سعر الوحدة</th><th style=\"{$cell}\">الإجمالي</th>"
            .'</tr></thead><tbody>'.$rows.'</tbody></table>';

        $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:12px">';
        foreach ([
            ['الكمية', $quantityLabel],
            ['الخامات', $money($cost['materials_total']).' ج.م'],
            ['المصنعية', $money($cost['labor_total']).' ج.م'],
            ['الإجمالي', '<b>'.$money($cost['total']).' ج.م</b>'],
            ['تكلفة الوحدة', '<b>'.$money($cost['unit_cost']).' ج.م</b>'],
        ] as [$label, $value]) {
            $html .= '<div style="border:1px solid rgba(127,127,127,.25);border-radius:8px;padding:8px 10px">'
                .'<div style="font-size:12px;opacity:.7">'.$label.'</div><div style="font-size:16px">'.$value.'</div></div>';
        }
        $html .= '</div>';

        $warnings = array_filter([
            $cost['missing_prices'] ? "{$cost['missing_prices']} خامة بدون سعر ومحسوبة بصفر، سجّل سعرها من شاشة الخامات." : null,
            $cost['stale_prices'] ? "{$cost['stale_prices']} خامة سعرها قديم (أكتر من ".Material::staleAfterDays().' يوم)، حدّثه قبل التسعير.' : null,
        ]);

        if ($warnings !== []) {
            $html .= '<div style="margin-top:10px;color:#b45309;font-size:13px">⚠ '.implode('<br>⚠ ', array_map('e', $warnings)).'</div>';
        }

        return new HtmlString($html);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['materials.material', 'subPhaseTemplate'])
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkItems::route('/'),
            'create' => Pages\CreateWorkItem::route('/create'),
            'edit' => Pages\EditWorkItem::route('/{record}/edit'),
        ];
    }
}
