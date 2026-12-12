<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\MaterialRequestStatus;
use App\Enums\MaterialUnit;
use App\Models\BudgetLine;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\MaterialSupplyService;
use App\Services\ProjectBudgetService;
use App\Services\SupplyPlanService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * "طلبات التوريد": the site asks for materials, usually for one budget line (its estimate
 * materials and what is left of them are filled in). The office approves (with a reason when
 * it goes over the estimate) and turns approved requests into purchase orders.
 */
class MaterialRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'materialRequests';

    protected static ?string $title = 'طلبات التوريد';

    protected static ?string $modelLabel = 'طلب توريد';

    protected static ?string $pluralModelLabel = 'طلبات التوريد';

    protected static ?string $icon = 'heroicon-o-clipboard-document-list';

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

    /** A draft is edited, sent or deleted by whoever wrote it, or by someone who approves requests. */
    private function canHandleDraft(MaterialRequest $record): bool
    {
        $user = auth()->user();

        return $record->status === MaterialRequestStatus::Draft
            && (bool) $user?->can('update', $record)
            && ((int) $record->requested_by === (int) $user->id || $user->can('approve_material_requests')
                // drafted from the schedule: any engineer of the project checks it
                || ($record->auto_generated && $user->can('create_material_requests')));
    }

    /** @return array<int, string> */
    private function lineOptions(): array
    {
        return app(ProjectBudgetService::class)->lineOptions($this->getOwnerRecord()->getKey(), $this->money());
    }

    private function requestForm(): array
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();

        return [
            Forms\Components\Grid::make(3)->schema([
                Forms\Components\Select::make('budget_line_id')
                    ->label('لبند')
                    ->helperText('اختار البند وخاماته من المقايسة هتتملا لوحدها بالكمية المتبقية.')
                    ->placeholder('طلب عام (مش لبند معيّن)')
                    ->options(fn () => $this->lineOptions())
                    ->visible(fn () => $project->hasBudget())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Forms\Get $get, Forms\Set $set) {
                        $line = $state ? BudgetLine::find($state) : null;

                        if ($line && collect($get('items') ?? [])->filter(fn ($row) => filled($row['description'] ?? null))->isEmpty()) {
                            $set('items', collect($this->service()->suggestItems($line))
                                ->mapWithKeys(fn (array $row) => [(string) str()->uuid() => [
                                    'material_id' => $row['material_id'],
                                    'description' => $row['description'],
                                    'quantity' => $row['quantity'],
                                    'unit' => $row['unit'],
                                    'budget_line_id' => null,
                                ]])
                                ->all());
                        }
                    })
                    ->columnSpan(2),
                Forms\Components\DatePicker::make('needed_by_date')
                    ->label('مطلوبة في الموقع قبل')
                    ->minDate(fn (?MaterialRequest $record) => $record ? null : today()),
            ]),
            Forms\Components\Repeater::make('items')
                ->label('الخامات المطلوبة')
                ->addActionLabel('إضافة خامة')
                ->minItems(1)
                ->defaultItems(0)
                ->columns(12)
                ->schema([
                    Forms\Components\Select::make('material_id')
                        ->label('الخامة')
                        ->options(fn () => Material::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Forms\Set $set) {
                            $material = $state ? Material::find($state) : null;

                            if ($material) {
                                $set('description', $material->name);
                                $set('unit', $material->unit?->value);
                            }
                        })
                        ->columnSpan(4),
                    Forms\Components\TextInput::make('description')->label('البيان')->required()->maxLength(255)->columnSpan(3),
                    Forms\Components\TextInput::make('quantity')->label('الكمية')->numeric()->required()->gt(0)->columnSpan(2),
                    Forms\Components\Select::make('unit')->label('الوحدة')->options(MaterialUnit::class)->columnSpan(1),
                    Forms\Components\Select::make('budget_line_id')
                        ->label('بند تاني؟')
                        ->placeholder('زي الطلب')
                        ->options(fn () => $this->lineOptions())
                        ->visible(fn () => $project->hasBudget())
                        ->searchable()
                        ->columnSpan(2),
                ])
                ->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
        ];
    }

    public function table(Table $table): Table
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $user = auth()->user();

        return $table
            ->recordTitleAttribute('number')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['items', 'requester:id,name', 'budgetLine:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('رقم الطلب')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (MaterialRequest $record) => $record->auto_generated && $record->status === MaterialRequestStatus::Draft
                        ? '🗓 من الجدول — مستني تأكيد المهندس'
                        : ($record->requester?->name ?? '—').' · '.$record->created_at?->format('d/m/Y')),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (MaterialRequest $record) => $record->over_budget ? '⚠️ فوق المقدّر' : null),
                Tables\Columns\TextColumn::make('budgetLine.name')
                    ->label('البند')
                    ->placeholder('طلب عام')
                    ->wrap(),
                Tables\Columns\TextColumn::make('items_summary')
                    ->label('الخامات')
                    ->state(fn (MaterialRequest $record) => $record->items->take(3)->pluck('description')->join('، ')
                        .($record->items->count() > 3 ? ' +'.($record->items->count() - 3) : ''))
                    ->wrap(),
                Tables\Columns\TextColumn::make('needed_by_date')
                    ->label('مطلوبة قبل')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (MaterialRequest $record) => $record->needed_by_date?->isPast() && ! in_array($record->status, [MaterialRequestStatus::Received, MaterialRequestStatus::Cancelled, MaterialRequestStatus::Rejected], true) ? 'danger' : null),
                Tables\Columns\TextColumn::make('estimated_total')
                    ->label('القيمة التقديرية')
                    ->state(fn (MaterialRequest $record) => $record->estimatedTotal())
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0).' ج.م')
                    ->visible(fn () => $this->money()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('الحالة')->options(MaterialRequestStatus::class),
                Tables\Filters\TernaryFilter::make('over_budget')->label('فوق المقدّر'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('generate_from_schedule')
                    ->label('طلبات من الجدول الزمني')
                    ->icon('heroicon-o-calendar-days')
                    ->color('gray')
                    ->authorize(fn () => $user?->can('create', MaterialRequest::class) && $user->canAccessProject($project))
                    ->requiresConfirmation()
                    ->modalHeading('طلبات التوريد من المقايسة والجدول')
                    ->modalDescription(fn () => app(SupplyPlanService::class)->blocker($project)
                        ?? 'لكل بند في المقايسة طلب مسودة بالخامات اللي لسه متطلبتش، ومطلوبة في الموقع يوم بداية البند في الجدول. المسودات الموجودة بتتحدث بالمواعيد والكميات الجديدة، واللي اتبعت أو اتلغى بيفضل زي ما هو. التنبيه بيوصل للمهندسين قبل الميعاد بـ '.SupplyPlanService::ENGINEER_DAYS.' أيام وللإدارة قبله بـ '.SupplyPlanService::ADMIN_DAYS.'.')
                    ->modalSubmitAction(fn ($action) => app(SupplyPlanService::class)->blocker($project) ? false : $action)
                    ->action(function () use ($project) {
                        $result = app(SupplyPlanService::class)->generate($project, auth()->user());
                        Notification::make()->success()
                            ->title("اتعمل {$result['created']} طلب جديد واتحدث {$result['updated']}")
                            ->body($result['removed'] ? "واتشال {$result['removed']} مسودة خاماتها اتطلبت خلاص." : null)
                            ->send();
                    }),
                Tables\Actions\Action::make('new_request')
                    ->label('طلب توريد جديد')
                    ->icon('heroicon-o-plus')
                    ->authorize(fn () => $user?->can('create', MaterialRequest::class) && $user->canAccessProject($project))
                    ->modalWidth('5xl')
                    ->form(fn () => [
                        ...$this->requestForm(),
                        Forms\Components\Toggle::make('submit_now')->label('ابعته للاعتماد على طول')->default(true),
                    ])
                    ->action(function (array $data) use ($project) {
                        $request = $this->service()->createRequest($project, $data, array_values($data['items'] ?? []), auth()->user());

                        if ($data['submit_now'] ?? false) {
                            $this->service()->submit($request, auth()->user());
                        }

                        Notification::make()->success()->title("اتسجل طلب التوريد {$request->number}")->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('details')
                    ->label('التفاصيل')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (MaterialRequest $record) => 'طلب توريد '.$record->number)
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (MaterialRequest $record) => view('filament.supply.material-request', [
                        'request' => $record->load(['items.budgetLine', 'requester', 'approver', 'rejecter', 'budgetLine']),
                        'money' => $this->money(),
                    ])),
                Tables\Actions\Action::make('edit_request')
                    ->label('تعديل')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (MaterialRequest $record) => $this->canHandleDraft($record))
                    ->modalWidth('5xl')
                    ->fillForm(fn (MaterialRequest $record) => [
                        'budget_line_id' => $record->budget_line_id,
                        'needed_by_date' => $record->needed_by_date?->toDateString(),
                        'notes' => $record->notes,
                        'items' => $record->items->map(fn ($item) => [
                            'material_id' => $item->material_id,
                            'description' => $item->description,
                            'quantity' => (float) $item->quantity,
                            'unit' => $item->unit?->value,
                            'budget_line_id' => $item->budget_line_id === $record->budget_line_id ? null : $item->budget_line_id,
                        ])->all(),
                    ])
                    ->form(fn () => $this->requestForm())
                    ->action(function (MaterialRequest $record, array $data) {
                        $record->update([
                            'budget_line_id' => $data['budget_line_id'] ?? null,
                            'needed_by_date' => $data['needed_by_date'] ?? null,
                            'notes' => $data['notes'] ?? null,
                        ]);
                        $this->service()->replaceItems($record, array_values($data['items'] ?? []));
                    }),
                Tables\Actions\Action::make('submit')
                    ->label(fn (MaterialRequest $record) => $record->auto_generated ? 'تأكيد وإرسال للاعتماد' : 'ابعت للاعتماد')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(fn (MaterialRequest $record) => $this->canHandleDraft($record))
                    ->requiresConfirmation()
                    ->action(fn (MaterialRequest $record) => $this->service()->submit($record, auth()->user())),
                Tables\Actions\Action::make('approve')
                    ->label('اعتماد')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (MaterialRequest $record) => $record->status === MaterialRequestStatus::Submitted && $user?->can('approve_material_requests'))
                    ->modalHeading(fn (MaterialRequest $record) => 'اعتماد طلب توريد '.$record->number)
                    ->modalDescription(fn (MaterialRequest $record) => $record->over_budget
                        ? '⚠️ الطلب فوق المقدّر في المقايسة: '.$record->over_budget_note
                        : 'الطلب جوه المقدّر في المقايسة.')
                    ->form(fn (MaterialRequest $record) => $record->over_budget ? [
                        Forms\Components\Textarea::make('reason')->label('سبب الاعتماد رغم التجاوز')->required()->rows(2),
                    ] : [])
                    ->action(fn (MaterialRequest $record, array $data) => $this->service()->approve($record, auth()->user(), $data['reason'] ?? null)),
                Tables\Actions\Action::make('reject')
                    ->label('رفض')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (MaterialRequest $record) => $record->status === MaterialRequestStatus::Submitted && $user?->can('approve_material_requests'))
                    ->form([Forms\Components\Textarea::make('reason')->label('سبب الرفض')->required()->rows(2)])
                    ->action(fn (MaterialRequest $record, array $data) => $this->service()->reject($record, auth()->user(), $data['reason'])),
                Tables\Actions\Action::make('order')
                    ->label('اعمل أمر شراء')
                    ->icon('heroicon-o-shopping-cart')
                    ->color('warning')
                    ->visible(fn (MaterialRequest $record) => $record->status->isApproved()
                        && $record->items->contains(fn ($item) => $item->remainingToOrder() > 0)
                        && $user?->can('manage_purchase_orders'))
                    ->form($this->orderForm())
                    ->action(function (MaterialRequest $record, array $data) use ($project) {
                        $order = $this->service()->orderFromRequests($project, [$record], (int) $data['supplier_id'], $data, auth()->user());
                        Notification::make()->success()->title("اتعمل أمر الشراء {$order->number} (مسودة)")->body('راجع الأسعار من تاب "أوامر الشراء" وابعته للمورد.')->send();
                    }),
                Tables\Actions\Action::make('cancel')
                    ->label('إلغاء')
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->visible(fn (MaterialRequest $record) => $record->status !== MaterialRequestStatus::Draft && $user && $this->service()->canCancel($record, $user))
                    ->requiresConfirmation()
                    ->action(fn (MaterialRequest $record) => $this->service()->cancel($record, auth()->user())),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (MaterialRequest $record) => $this->canHandleDraft($record)),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('order_selected')
                    ->label('أمر شراء واحد للطلبات المختارة')
                    ->icon('heroicon-o-shopping-cart')
                    ->visible(fn () => $user?->can('manage_purchase_orders'))
                    ->form($this->orderForm())
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data) use ($project) {
                        $approved = $records->filter(fn (MaterialRequest $request) => $request->status->isApproved());
                        $order = $this->service()->orderFromRequests($project, $approved, (int) $data['supplier_id'], $data, auth()->user());
                        Notification::make()->success()->title("اتعمل أمر الشراء {$order->number} (مسودة)")->send();
                    }),
            ])
            ->emptyStateHeading('مفيش طلبات توريد')
            ->emptyStateDescription('الموقع بيطلب الخامات من هنا، والمكتب بيعتمدها ويعمل بيها أوامر شراء.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list');
    }

    private function orderForm(): array
    {
        return [
            Forms\Components\Select::make('supplier_id')
                ->label('المورد')
                ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required(),
            Forms\Components\DatePicker::make('expected_delivery_date')->label('التوريد المتوقع'),
            Forms\Components\Textarea::make('notes')->label('ملاحظات للمورد')->rows(2),
        ];
    }
}
