<?php

namespace App\Filament\Forms;

use App\Enums\MaterialUnit;
use App\Models\Craftsman;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectExpenseItem;
use App\Models\Supplier;
use App\Services\MaterialPriceBook;
use App\Services\ProjectBudgetService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Supplier / craftsman pickers and the invoice lines repeater, shared by the expense
 * resource and the project's expenses relation manager.
 *
 * When lines exist, the expense amount is their sum: the form keeps it in step while typing,
 * and the page calls ProjectExpense::syncAmountFromItems() after saving.
 */
class ExpenseItemsSection
{
    public static function make(): Forms\Components\Section
    {
        return Forms\Components\Section::make('المورد وسطور الفاتورة')
            ->description('سجّل الخامات بالكمية والسعر عشان أسعارها تدخل في سجل الأسعار وتتقارن بالفواتير القديمة. السطور اختيارية.')
            ->schema([
                Forms\Components\Select::make('supplier_id')
                    ->label('المورد')
                    ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        if ($state && blank($get('vendor_name'))) {
                            $set('vendor_name', Supplier::find($state)?->name);
                        }
                    }),
                Forms\Components\Select::make('craftsman_id')
                    ->label('الصنايعي (لمصروفات المصنعية)')
                    ->options(fn () => Craftsman::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        if ($state && blank($get('vendor_name')) && blank($get('supplier_id'))) {
                            $set('vendor_name', Craftsman::find($state)?->name);
                        }
                    }),

                Forms\Components\Select::make('budget_line_id')
                    ->label('بند الميزانية')
                    ->helperText('الفاتورة دي اتصرفت على أنهي بند من ميزانية المشروع؟ تقدر تختار بند مختلف لكل سطر تحت.')
                    ->placeholder('مصروف عام على المشروع (مش مربوط ببند)')
                    ->options(fn (Get $get, $livewire) => static::budgetLineOptions(static::projectId($get, $livewire)))
                    ->searchable()
                    ->visible(fn (Get $get, $livewire) => static::projectHasBudget(static::projectId($get, $livewire)))
                    ->columnSpanFull(),

                Forms\Components\Repeater::make('items')
                    ->label('سطور الفاتورة')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->defaultItems(0)
                    ->addActionLabel('إضافة سطر')
                    ->columns(12)
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => static::syncAmount($get, $set))
                    ->itemLabel(fn (array $state): ?string => filled($state['description'] ?? null)
                        ? $state['description'].' — '.number_format(ProjectExpenseItem::lineTotal($state['quantity'] ?? 0, $state['unit_price'] ?? 0), 2).' ج.م'
                        : null)
                    ->collapsible()
                    ->schema([
                        Forms\Components\Select::make('material_id')
                            ->label('الخامة')
                            ->relationship('material', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->searchable(['name', 'code', 'brand'])
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set, $livewire) {
                                $material = $state ? Material::find($state) : null;

                                if (! $material) {
                                    return;
                                }

                                $set('description', $material->name);
                                $set('unit', $material->unit?->value);

                                if (blank($get('budget_line_id')) && blank($get('../../budget_line_id'))) {
                                    $set('budget_line_id', app(ProjectBudgetService::class)
                                        ->suggestLineForMaterial(static::projectId($get, $livewire, '../../'), $material->id));
                                }

                                if (blank($get('unit_price')) && $material->current_price !== null) {
                                    $set('unit_price', (float) $material->current_price);
                                    static::syncAmount($get, $set, '../../');
                                }
                            })
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')->label('اسم الخامة')->required(),
                                Forms\Components\Select::make('unit')->label('الوحدة')->options(MaterialUnit::class)->required(),
                            ])
                            ->createOptionAction(fn (Forms\Components\Actions\Action $action) => $action
                                ->visible(fn (): bool => (bool) auth()->user()?->can('manage_materials')))
                            ->columnSpan(4),
                        Forms\Components\TextInput::make('description')
                            ->label('البيان')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(fn (Get $get, $livewire) => static::projectHasBudget(static::projectId($get, $livewire, '../../')) ? 4 : 8),
                        Forms\Components\Select::make('budget_line_id')
                            ->label('بند الميزانية')
                            ->placeholder('زي بند الفاتورة')
                            ->options(fn (Get $get, $livewire) => static::budgetLineOptions(static::projectId($get, $livewire, '../../')))
                            ->searchable()
                            ->visible(fn (Get $get, $livewire) => static::projectHasBudget(static::projectId($get, $livewire, '../../')))
                            ->columnSpan(4),
                        Forms\Components\TextInput::make('quantity')
                            ->label('الكمية')
                            ->numeric()
                            ->required()
                            ->gt(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => static::syncAmount($get, $set, '../../'))
                            ->columnSpan(2),
                        Forms\Components\Select::make('unit')
                            ->label('الوحدة')
                            ->options(MaterialUnit::class)
                            ->columnSpan(2),
                        Forms\Components\TextInput::make('unit_price')
                            ->label('سعر الوحدة')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->suffix('ج.م')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => static::syncAmount($get, $set, '../../'))
                            ->columnSpan(3),
                        Forms\Components\Placeholder::make('line_total')
                            ->label('الإجمالي')
                            ->content(fn (Get $get) => number_format(ProjectExpenseItem::lineTotal($get('quantity'), $get('unit_price')), 2).' ج.م')
                            ->columnSpan(2),
                        Forms\Components\Placeholder::make('price_check')
                            ->label('مقارنة السعر')
                            ->content(fn (Get $get) => static::priceCheck($get('material_id'), $get('unit_price')))
                            ->visible(fn (Get $get): bool => filled($get('material_id')) && (bool) auth()->user()?->can('view_materials'))
                            ->columnSpan(3),
                    ])
                    ->columnSpanFull(),
            ])
            ->columns(2)
            ->collapsible();
    }

    /**
     * The expense's project: the owner record inside the project's expenses tab, otherwise
     * the form's project field. $prefix reaches the form root from a repeater item.
     */
    public static function projectId(Get $get, mixed $livewire, string $prefix = ''): ?int
    {
        if ($livewire instanceof RelationManager && $livewire->getOwnerRecord() instanceof Project) {
            return $livewire->getOwnerRecord()->getKey();
        }

        $id = $get($prefix.'project_id');

        return filled($id) ? (int) $id : null;
    }

    private static function projectHasBudget(?int $projectId): bool
    {
        return $projectId && Project::whereKey($projectId)->whereNotNull('budget_locked_at')->exists();
    }

    private static function budgetLineOptions(?int $projectId): array
    {
        $withMoney = (bool) auth()->user()?->canSeeProjectFinancials();

        return app(ProjectBudgetService::class)->lineOptions($projectId, $withMoney);
    }

    /**
     * Sets amount (and the fee preview) to the sum of the lines. $prefix reaches the root of
     * the form from inside a repeater item ('../../').
     */
    public static function syncAmount(Get $get, Set $set, string $prefix = ''): void
    {
        $items = $get($prefix.'items') ?? [];

        if ($items === []) {
            return;
        }

        $cents = 0;
        foreach ($items as $item) {
            $cents += (int) round(ProjectExpenseItem::lineTotal($item['quantity'] ?? 0, $item['unit_price'] ?? 0) * 100);
        }

        $amount = $cents / 100;
        $fee = round($amount * ((float) $get($prefix.'management_fee_rate') / 100), 2);

        $set($prefix.'amount', $amount);
        $set($prefix.'management_fee_amount', $fee);
        $set($prefix.'total_amount_billed', round($amount + $fee, 2));
    }

    /**
     * "Current 250 | last invoice 240 | this price +4.2%".
     */
    public static function priceCheck(mixed $materialId, mixed $unitPrice): ?HtmlString
    {
        $material = $materialId ? Material::find($materialId) : null;

        if (! $material) {
            return null;
        }

        $book = app(MaterialPriceBook::class);
        $stats = $book->stats($material);
        $reference = $stats['last_invoice_price'] ?? $stats['current_price'];

        $parts = [
            'الحالي: '.($stats['current_price'] !== null ? number_format($stats['current_price'], 2) : '—'),
            'آخر فاتورة: '.($stats['last_invoice_price'] !== null ? number_format($stats['last_invoice_price'], 2) : '—'),
        ];

        $html = e(implode(' | ', $parts));

        if ($reference !== null && filled($unitPrice) && (float) $unitPrice > 0) {
            $diff = $book->percentChange($reference, (float) $unitPrice);
            $color = $diff > 0 ? '#dc2626' : ($diff < 0 ? '#16a34a' : '#6b7280');
            $html .= sprintf(' | <span style="color:%s;font-weight:700" dir="ltr">%s%s%%</span>', $color, $diff > 0 ? '+' : '', $diff);
        }

        return new HtmlString($html);
    }
}
