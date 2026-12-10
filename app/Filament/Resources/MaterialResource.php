<?php

namespace App\Filament\Resources;

use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Filament\Resources\MaterialResource\Pages;
use App\Filament\Resources\MaterialResource\RelationManagers;
use App\Models\Material;
use App\Models\Supplier;
use App\Services\MaterialPriceBook;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class MaterialResource extends Resource
{
    protected static ?string $model = Material::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';
    protected static ?string $modelLabel = 'خامة';
    protected static ?string $pluralModelLabel = 'الخامات والأسعار';
    protected static ?string $navigationGroup = 'الخامات والتوريد';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات الخامة')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم الخامة')
                            ->placeholder('مثال: سيراميك أرضيات 60×60 فرز أول')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('code')
                            ->label('الكود')
                            ->unique(ignoreRecord: true)
                            ->maxLength(50),
                        Forms\Components\Select::make('expense_category_id')
                            ->label('التصنيف')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload(),
                        Forms\Components\Select::make('unit')
                            ->label('وحدة الشراء')
                            ->options(MaterialUnit::class)
                            ->required()
                            ->native(false),
                        Forms\Components\TextInput::make('brand')
                            ->label('الماركة')
                            ->placeholder('مثال: كليوباترا، جوتن، السويدي'),
                        Forms\Components\TextInput::make('price_risk_percent')
                            ->label('نسبة مخاطرة تقلب السعر')
                            ->helperText('تستخدم كنسبة افتراضية عند تسعير المقايسات')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(0)
                            ->suffix('%'),
                        Forms\Components\Textarea::make('specification')
                            ->label('المواصفات')
                            ->rows(2)
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('is_active')
                            ->label('نشطة')
                            ->default(true),
                    ])->columns(3),

                Forms\Components\Section::make('السعر')
                    ->schema([
                        Forms\Components\TextInput::make('current_price')
                            ->label('السعر الحالي للوحدة')
                            ->helperText('يُسجل كأول سعر في سجل أسعار الخامة')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('ج.م'),
                    ])
                    ->visibleOn('create'),

                Forms\Components\Section::make('مقارنة الأسعار')
                    ->description('السعر الحالي مقارنة بفواتير المشاريع السابقة')
                    ->schema([
                        Forms\Components\Placeholder::make('price_stats')
                            ->hiddenLabel()
                            ->content(fn (?Material $record) => $record ? static::statsHtml($record) : null),
                    ])
                    ->visibleOn('edit'),

                Forms\Components\Textarea::make('notes')
                    ->label('ملاحظات')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $canManage = fn (): bool => (bool) auth()->user()?->can('manage_materials');

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الخامة')
                    ->description(fn (Material $record) => collect([$record->code, $record->brand])->filter()->join(' · '))
                    ->searchable(['name', 'code', 'brand'])
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('category.name')
                    ->label('التصنيف')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('unit')
                    ->label('الوحدة')
                    ->formatStateUsing(fn (MaterialUnit $state) => $state->shortLabel()),
                Tables\Columns\TextColumn::make('current_price')
                    ->label('السعر الحالي')
                    ->money('EGP')
                    ->sortable()
                    ->hidden($canManage),
                Tables\Columns\TextInputColumn::make('current_price')
                    ->label('السعر الحالي (اكتب للتحديث)')
                    ->type('number')
                    ->rules(['required', 'numeric', 'gt:0'])
                    ->visible($canManage)
                    ->updateStateUsing(function (Material $record, $state) {
                        abort_unless(auth()->user()?->can('manage_materials'), 403);

                        if ((float) $state !== (float) $record->current_price) {
                            app(MaterialPriceBook::class)->record($record, (float) $state, MaterialPriceSource::Manual);

                            Notification::make()
                                ->title("تم تحديث سعر {$record->name}")
                                ->success()
                                ->send();
                        }

                        return $record->fresh()->current_price;
                    }),
                Tables\Columns\TextColumn::make('current_price_at')
                    ->label('آخر تحديث')
                    ->since()
                    ->placeholder('بدون سعر')
                    ->badge()
                    ->color(fn (Material $record) => $record->isPriceStale() ? 'danger' : 'success')
                    ->description(fn (Material $record) => $record->current_price_source?->getLabel())
                    ->sortable(),
                Tables\Columns\TextColumn::make('price_risk_percent')
                    ->label('مخاطرة')
                    ->suffix('%')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('نشطة')
                    ->boolean()
                    ->toggleable(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('expense_category_id')
                    ->label('التصنيف')
                    ->relationship('category', 'name'),
                Tables\Filters\Filter::make('stale_price')
                    ->label('أسعار قديمة تحتاج تحديث')
                    ->query(fn (Builder $query) => $query->stalePrice()),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('نشطة'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                static::recordPriceAction(Tables\Actions\Action::make('record_price')),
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
     * "Record price" action with source, supplier and date, shared by the table and the
     * edit page.
     *
     * @template T of \Filament\Actions\Action|\Filament\Tables\Actions\Action
     *
     * @param  T  $action
     * @return T
     */
    public static function recordPriceAction($action)
    {
        return $action
            ->label('تسجيل سعر')
            ->icon('heroicon-o-currency-dollar')
            ->color('success')
            ->modalHeading(fn (Material $record) => "تسجيل سعر جديد: {$record->name}")
            ->authorize(fn (): bool => (bool) auth()->user()?->can('manage_materials'))
            ->form(static::priceFormSchema())
            ->action(function (Material $record, array $data) {
                app(MaterialPriceBook::class)->record(
                    $record,
                    (float) $data['unit_price'],
                    MaterialPriceSource::from($data['source']),
                    $data,
                );

                Notification::make()->title('تم تسجيل السعر')->success()->send();
            });
    }

    /**
     * @return array<Forms\Components\Component>
     */
    public static function priceFormSchema(): array
    {
        return [
            Forms\Components\TextInput::make('unit_price')
                ->label('سعر الوحدة')
                ->numeric()
                ->required()
                ->gt(0)
                ->suffix('ج.م'),
            Forms\Components\Select::make('source')
                ->label('مصدر السعر')
                ->options(MaterialPriceSource::manualOptions())
                ->default(MaterialPriceSource::SupplierQuote->value)
                ->required()
                ->native(false),
            Forms\Components\Select::make('supplier_id')
                ->label('المورد')
                ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->preload(),
            Forms\Components\TextInput::make('supplier_name')
                ->label('اسم المورد / المحل (لو مش مسجل)')
                ->maxLength(255),
            Forms\Components\DateTimePicker::make('recorded_at')
                ->label('تاريخ السعر')
                ->default(now())
                ->maxDate(now()->endOfDay())
                ->required(),
            Forms\Components\Textarea::make('notes')
                ->label('ملاحظات')
                ->rows(2),
        ];
    }

    public static function statsHtml(Material $material): HtmlString
    {
        $stats = app(MaterialPriceBook::class)->stats($material);

        $money = fn (?float $value) => $value === null ? '—' : number_format($value, 2).' ج.م';
        $percent = function (?float $value): string {
            if ($value === null) {
                return '—';
            }

            $color = $value > 0 ? '#dc2626' : ($value < 0 ? '#16a34a' : '#6b7280');

            return sprintf('<span style="color:%s;font-weight:700" dir="ltr">%s%s%%</span>', $color, $value > 0 ? '+' : '', $value);
        };

        $currentNote = $stats['current_at']
            ? e($stats['current_at']->diffForHumans()).' · '.e($stats['current_source']?->getLabel())
            : 'لم يسجل سعر بعد';

        if ($stats['is_stale']) {
            $currentNote .= ' · <span style="color:#dc2626;font-weight:700">يحتاج تحديث</span>';
        }

        $cells = [
            ['السعر الحالي', $money($stats['current_price']), $currentNote],
            ['آخر سعر فاتورة', $money($stats['last_invoice_price']), $stats['last_invoice_at'] ? e($stats['last_invoice_at']->format('Y-m-d')) : 'لا توجد فواتير'],
            ['الحالي مقابل آخر فاتورة', $percent($stats['current_vs_last_invoice_percent']), 'موجب = السعر زاد'],
            ['متوسط الفواتير ('.MaterialPriceBook::INVOICE_AVERAGE_DAYS.' يوم)', $money($stats['avg_invoice_price']), $stats['invoice_samples'].' فاتورة'],
            ['أقل / أعلى سعر ('.MaterialPriceBook::TREND_DAYS.' يوم)', $money($stats['min_price']).' / '.$money($stats['max_price']), $stats['trend_samples'].' سعر مسجل'],
            ['اتجاه السعر ('.MaterialPriceBook::TREND_DAYS.' يوم)', $percent($stats['trend_percent']), 'من أول سعر لآخر سعر في الفترة'],
        ];

        $html = '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">';

        foreach ($cells as [$label, $value, $note]) {
            $html .= '<div style="border:1px solid rgba(127,127,127,.25);border-radius:10px;padding:10px 12px">'
                .'<div style="font-size:12px;opacity:.7">'.e($label).'</div>'
                .'<div style="font-size:18px;font-weight:700;margin:4px 0">'.$value.'</div>'
                .'<div style="font-size:12px;opacity:.7">'.$note.'</div>'
                .'</div>';
        }

        return new HtmlString($html.'</div>');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PricesRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('category')
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaterials::route('/'),
            'create' => Pages\CreateMaterial::route('/create'),
            'edit' => Pages\EditMaterial::route('/{record}/edit'),
        ];
    }
}
