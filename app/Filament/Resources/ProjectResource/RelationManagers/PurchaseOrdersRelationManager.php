<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\MaterialUnit;
use App\Enums\PurchaseOrderStatus;
use App\Models\Material;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\Supplier;
use App\Services\MaterialSupplyService;
use App\Services\ProjectBudgetService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "أوامر الشراء": orders to suppliers (from approved requests, or by hand). A draft is edited
 * and sent; the site records deliveries with photos; the supplier's invoice is recorded from
 * the order so its lines point at the order lines. Prices only for users who see money.
 */
class PurchaseOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseOrders';

    protected static ?string $title = 'أوامر الشراء';

    protected static ?string $modelLabel = 'أمر شراء';

    protected static ?string $pluralModelLabel = 'أوامر الشراء';

    protected static ?string $icon = 'heroicon-o-shopping-cart';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function service(): MaterialSupplyService
    {
        return app(MaterialSupplyService::class);
    }

    private function money(): bool
    {
        return (bool) auth()->user()?->canSeeProjectFinancials();
    }

    private function orderForm(): array
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();

        return [
            Forms\Components\Grid::make(3)->schema([
                Forms\Components\Select::make('supplier_id')
                    ->label('المورد')
                    ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->required(),
                Forms\Components\DatePicker::make('expected_delivery_date')->label('التوريد المتوقع'),
                Forms\Components\Textarea::make('notes')->label('ملاحظات للمورد')->rows(1),
            ]),
            Forms\Components\Repeater::make('items')
                ->label('السطور')
                ->addActionLabel('إضافة سطر')
                ->minItems(1)
                ->defaultItems(1)
                ->columns(12)
                ->schema([
                    Forms\Components\Hidden::make('material_request_item_id'),
                    Forms\Components\Select::make('material_id')
                        ->label('الخامة')
                        ->options(fn () => Material::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->live()
                        ->disabled(fn (Forms\Get $get) => filled($get('material_request_item_id')))
                        ->dehydrated()
                        ->afterStateUpdated(function (?string $state, Forms\Get $get, Forms\Set $set) {
                            $material = $state ? Material::find($state) : null;

                            if ($material) {
                                $set('description', $material->name);
                                $set('unit', $material->unit?->value);

                                if (blank($get('unit_price')) && $material->current_price !== null) {
                                    $set('unit_price', (float) $material->current_price);
                                }

                                if (blank($get('budget_line_id'))) {
                                    $set('budget_line_id', app(ProjectBudgetService::class)->suggestLineForMaterial($this->getOwnerRecord()->getKey(), $material->id));
                                }
                            }
                        })
                        ->columnSpan(3),
                    Forms\Components\TextInput::make('description')->label('البيان')->required()->maxLength(255)->columnSpan(3),
                    Forms\Components\Select::make('budget_line_id')
                        ->label('بند الميزانية')
                        ->options(fn () => app(ProjectBudgetService::class)->lineOptions($this->getOwnerRecord()->getKey(), $this->money()))
                        ->visible(fn () => $project->hasBudget())
                        ->disabled(fn (Forms\Get $get) => filled($get('material_request_item_id')))
                        ->dehydrated()
                        ->searchable()
                        ->columnSpan(2),
                    Forms\Components\TextInput::make('quantity')->label('الكمية')->numeric()->required()->gt(0)->columnSpan(1),
                    Forms\Components\Select::make('unit')->label('الوحدة')->options(MaterialUnit::class)->columnSpan(1),
                    Forms\Components\TextInput::make('unit_price')->label('سعر الوحدة')->numeric()->required()->minValue(0)->columnSpan(2),
                ])
                ->columnSpanFull(),
        ];
    }

    public function table(Table $table): Table
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $user = auth()->user();
        $manage = fn () => (bool) $user?->can('manage_purchase_orders') && $user->canAccessProject($project);

        return $table
            ->recordTitleAttribute('number')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier:id,name', 'items']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('رقم الأمر')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (PurchaseOrder $record) => $record->created_at?->format('d/m/Y')),
                Tables\Columns\TextColumn::make('supplier.name')->label('المورد')->searchable(),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge(),
                Tables\Columns\TextColumn::make('items_summary')
                    ->label('الخامات')
                    ->state(fn (PurchaseOrder $record) => $record->items->take(3)->pluck('description')->join('، ')
                        .($record->items->count() > 3 ? ' +'.($record->items->count() - 3) : ''))
                    ->wrap(),
                Tables\Columns\TextColumn::make('received')
                    ->label('وصل')
                    ->state(fn (PurchaseOrder $record) => $record->receivedPercent().'%')
                    ->color(fn (PurchaseOrder $record) => $record->receivedPercent() >= 100 ? 'success' : null),
                Tables\Columns\TextColumn::make('expected_delivery_date')
                    ->label('التوريد المتوقع')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (PurchaseOrder $record) => $record->expected_delivery_date?->isPast() && $record->status->isOpen() ? 'danger' : null),
                Tables\Columns\TextColumn::make('total')
                    ->label('الإجمالي')
                    ->money('EGP')
                    ->visible(fn () => $this->money()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('الحالة')->options(PurchaseOrderStatus::class),
                Tables\Filters\SelectFilter::make('supplier_id')->label('المورد')->relationship('supplier', 'name'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('new_order')
                    ->label('أمر شراء جديد')
                    ->icon('heroicon-o-plus')
                    ->visible($manage)
                    ->modalWidth('6xl')
                    ->form(fn () => $this->orderForm())
                    ->action(function (array $data) use ($project) {
                        $order = $this->service()->createOrder($project, (int) $data['supplier_id'], $data, array_values($data['items'] ?? []), auth()->user());
                        Notification::make()->success()->title("اتعمل أمر الشراء {$order->number} (مسودة)")->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('details')
                    ->label('التفاصيل')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (PurchaseOrder $record) => 'أمر شراء '.$record->number)
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (PurchaseOrder $record) => view('filament.supply.purchase-order', [
                        'order' => $record->load(['supplier', 'approver', 'canceller', 'receipts.items.orderItem', 'receipts.receiver', 'expenses']),
                        'rows' => $this->service()->reconciliation($record)->each(fn (array $row) => $row['line']->loadMissing('budgetLine')),
                        'money' => $this->money(),
                    ])),
                Tables\Actions\Action::make('edit_order')
                    ->label('تعديل')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Draft && $manage())
                    ->modalWidth('6xl')
                    ->fillForm(fn (PurchaseOrder $record) => [
                        'supplier_id' => $record->supplier_id,
                        'expected_delivery_date' => $record->expected_delivery_date?->toDateString(),
                        'notes' => $record->notes,
                        'items' => $record->items->map(fn (PurchaseOrderItem $item) => [
                            'material_request_item_id' => $item->material_request_item_id,
                            'material_id' => $item->material_id,
                            'description' => $item->description,
                            'budget_line_id' => $item->budget_line_id,
                            'quantity' => (float) $item->quantity,
                            'unit' => $item->unit?->value,
                            'unit_price' => (float) $item->unit_price,
                        ])->all(),
                    ])
                    ->form(fn () => $this->orderForm())
                    ->action(function (PurchaseOrder $record, array $data) {
                        $record->update([
                            'supplier_id' => $data['supplier_id'],
                            'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                            'notes' => $data['notes'] ?? null,
                        ]);
                        $this->service()->replaceOrderItems($record, array_values($data['items'] ?? []));
                    }),
                Tables\Actions\Action::make('send')
                    ->label('ابعت للمورد')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Draft && $manage())
                    ->requiresConfirmation()
                    ->modalDescription('بعد الإرسال السطور والأسعار بتتقفل، وقيمة الأمر بتتحجز في ميزانية البنود لحد ما فاتورة المورد تتعتمد.')
                    ->action(fn (PurchaseOrder $record) => $this->service()->send($record, auth()->user())),
                Tables\Actions\Action::make('receive')
                    ->label('تسجيل استلام')
                    ->icon('heroicon-o-truck')
                    ->color('success')
                    ->visible(fn (PurchaseOrder $record) => $record->status->isOpen() && $user && $this->service()->canReceive($user))
                    ->modalWidth('4xl')
                    ->fillForm(fn (PurchaseOrder $record) => [
                        'lines' => $record->items->filter(fn (PurchaseOrderItem $item) => $item->remainingToReceive() > 0)
                            ->map(fn (PurchaseOrderItem $item) => [
                                'id' => $item->id,
                                'label' => $item->description.' — فاضل '.rtrim(rtrim(number_format($item->remainingToReceive(), 3, '.', ''), '0'), '.').' '.($item->unit?->getLabel() ?? ''),
                                'quantity' => $item->remainingToReceive(),
                            ])->values()->all(),
                        'received_at' => now()->format('Y-m-d H:i'),
                    ])
                    ->form([
                        Forms\Components\Repeater::make('lines')
                            ->label('اللي وصل')
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->columns(3)
                            ->schema([
                                Forms\Components\Hidden::make('id'),
                                Forms\Components\Placeholder::make('label_view')->label('')->content(fn (Forms\Get $get) => $get('label'))->columnSpan(2),
                                Forms\Components\Hidden::make('label'),
                                Forms\Components\TextInput::make('quantity')->label('الكمية اللي وصلت')->numeric()->minValue(0),
                            ]),
                        Forms\Components\FileUpload::make('photos')
                            ->label('صور الاستلام')
                            ->helperText('صوّر الخامات وهي واصلة والبون بتاع المورد.')
                            ->disk(PurchaseOrderReceipt::DISK)
                            ->directory('purchase-receipts')
                            ->image()
                            ->multiple()
                            ->required(),
                        Forms\Components\DateTimePicker::make('received_at')->label('وقت الاستلام')->required()->maxDate(now()->addDay()),
                        Forms\Components\Textarea::make('notes')->label('ملاحظات (عيوب، نواقص…)')->rows(2),
                    ])
                    ->action(function (PurchaseOrder $record, array $data) {
                        $quantities = collect($data['lines'] ?? [])->mapWithKeys(fn ($row) => [(int) $row['id'] => $row['quantity'] ?? 0])->all();
                        $this->service()->receive($record, $quantities, array_values((array) ($data['photos'] ?? [])), auth()->user(), $data['notes'] ?? null, $data['received_at'] ?? null);
                        Notification::make()->success()->title('اتسجل الاستلام')->send();
                    }),
                Tables\Actions\Action::make('invoice')
                    ->label('فاتورة المورد')
                    ->icon('heroicon-o-document-text')
                    ->color('warning')
                    ->visible(fn (PurchaseOrder $record) => $record->status !== PurchaseOrderStatus::Draft
                        && $this->money()
                        && $user?->can('create_expenses'))
                    ->modalWidth('4xl')
                    ->modalDescription('السطور متملية باللي وصل ولسه ماتعملهوش فاتورة، بسعر الأمر. عدّل الكمية والسعر زي فاتورة المورد بالظبط، والفرق هيبان في تفاصيل الأمر.')
                    ->fillForm(fn (PurchaseOrder $record) => [
                        'expense_date' => now()->toDateString(),
                        'payment_source' => 'company_fund',
                        'lines' => $this->service()->invoiceDefaults($record),
                    ])
                    ->form([
                        Forms\Components\Grid::make(3)->schema([
                            Forms\Components\TextInput::make('invoice_number')->label('رقم فاتورة المورد'),
                            Forms\Components\DatePicker::make('expense_date')->label('تاريخ الفاتورة')->required(),
                            Forms\Components\Select::make('payment_source')
                                ->label('اتدفعت من')
                                ->options([
                                    'client_custody' => 'من عهدة العميل مباشرة',
                                    'company_fund' => 'دفعتها الشركة (مطالبة لاحقة)',
                                    'supervisor_pocket' => 'من عهدة المشرف الشخصية',
                                ])
                                ->required(),
                        ]),
                        Forms\Components\Repeater::make('lines')
                            ->label('سطور الفاتورة')
                            ->addable(false)
                            ->reorderable(false)
                            ->columns(4)
                            ->schema([
                                Forms\Components\Hidden::make('purchase_order_item_id'),
                                Forms\Components\TextInput::make('description')->label('الخامة')->disabled()->dehydrated(false)->columnSpan(2),
                                Forms\Components\TextInput::make('quantity')->label('الكمية')->numeric()->required()->gt(0),
                                Forms\Components\TextInput::make('unit_price')->label('السعر')->numeric()->required()->minValue(0),
                            ]),
                        Forms\Components\FileUpload::make('invoice_receipt_file')->label('صورة الفاتورة')->directory('expenses')->image(),
                    ])
                    ->action(function (PurchaseOrder $record, array $data) {
                        $expense = $this->service()->recordInvoice($record, $data, array_values($data['lines'] ?? []), auth()->user());
                        Notification::make()->success()
                            ->title('اتسجلت فاتورة المورد')
                            ->body($expense->status === 'approved' ? 'معتمدة ومحسوبة على الميزانية.' : 'مستنية المراجعة من تاب الفواتير.')
                            ->send();
                    }),
                Tables\Actions\Action::make('cancel')
                    ->label('إلغاء')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (PurchaseOrder $record) => in_array($record->status, [PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived], true) && $manage())
                    ->form([Forms\Components\Textarea::make('reason')->label('سبب الإلغاء')->required()->rows(2)])
                    ->modalDescription('اللي وصل فعلاً بيفضل محسوب، والباقي بيرجع لطلبات التوريد عشان يتطلب من مورد تاني.')
                    ->action(fn (PurchaseOrder $record, array $data) => $this->service()->cancelOrder($record, auth()->user(), $data['reason'])),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Draft),
            ])
            ->emptyStateHeading('مفيش أوامر شراء')
            ->emptyStateDescription('اعمل أمر شراء من طلب توريد معتمد (تاب "طلبات التوريد") أو من الزرار فوق.')
            ->emptyStateIcon('heroicon-o-shopping-cart');
    }
}
