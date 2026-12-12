<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\Project;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectSubPhase;
use App\Models\Treasury;
use App\Services\PaymentPlanService;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * "دفعات المراحل": the design fee split over the stages (the site visit fee first, deducted
 * from the fee). A stage with an unpaid payment cannot start. Collected payments post to a
 * company treasury as design fee receipts, not to the client's custody balance.
 */
class PaymentMilestonesRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentMilestones';

    protected static ?string $title = 'دفعات المراحل';

    protected static ?string $modelLabel = 'دفعة';

    protected static ?string $pluralModelLabel = 'دفعات المراحل';

    public function isReadOnly(): bool
    {
        return false;
    }

    /** @return array<int, string> sub-phases of the project, labelled with their phase */
    protected function stageOptions(): array
    {
        return ProjectSubPhase::query()
            ->with('phase:id,name')
            ->whereIn('project_phase_id', $this->getOwnerRecord()->phases()->select('id'))
            ->get()
            ->sortBy(fn (ProjectSubPhase $s) => [$s->phase?->order_index, $s->project_phase_id, $s->order_index, $s->id])
            ->mapWithKeys(fn (ProjectSubPhase $s) => [$s->id => "{$s->phase?->name} ← {$s->name}"])
            ->all();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')->label('اسم الدفعة')->required()->maxLength(255),
            Forms\Components\TextInput::make('amount')->label('المبلغ')->numeric()->minValue(0.01)->prefix('ج.م')->required(),
            Forms\Components\Select::make('project_sub_phase_id')
                ->label('المرحلة اللي مستنياها')
                ->helperText('المرحلة دي مش هتبدأ غير لما الدفعة تتحصّل')
                ->options(fn () => $this->stageOptions())
                ->searchable(),
            Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(fn (): Htmlable => $this->summary())
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('sort_order')->label('#'),
                Tables\Columns\TextColumn::make('title')
                    ->label('الدفعة')
                    ->weight('bold')
                    ->description(fn (ProjectPaymentMilestone $record) => $record->is_site_visit ? 'مخصومة من رسوم التصميم' : null),
                Tables\Columns\TextColumn::make('subPhase.name')->label('قبل مرحلة')->placeholder('—')->wrap(),
                Tables\Columns\TextColumn::make('amount')->label('المبلغ')->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->getStateUsing(fn (ProjectPaymentMilestone $record) => $record->statusBadge()[0])
                    ->color(fn (ProjectPaymentMilestone $record) => $record->statusBadge()[1])
                    ->description(fn (ProjectPaymentMilestone $record) => $record->isOverridden()
                        ? "فتحها {$record->overrider?->name}: {$record->override_reason}"
                        : null),
                Tables\Columns\TextColumn::make('paid_at')->label('اتحصّلت يوم')->date('d/m/Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('treasury.name')->label('الخزينة')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->formatStateUsing(fn (?string $state) => ProjectPaymentMilestone::PAYMENT_METHODS[$state] ?? $state)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'دفعات التصميم '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::milestones())->totals(['المبلغ']),
                Tables\Actions\Action::make('payment_plan')
                    ->label('خطة دفعات التصميم')
                    ->icon('heroicon-o-calculator')
                    ->authorize(fn () => auth()->user()?->can('create', ProjectPaymentMilestone::class))
                    ->visible(fn () => $this->getOwnerRecord()->paymentMilestones()->whereNotNull('paid_at')->doesntExist())
                    ->modalHeading('خطة دفعات التصميم')
                    ->modalDescription('رسوم المعاينة جزء من رسوم التصميم ومخصومة منها، ومجموع الدفعات لازم يساوي الرسوم. كل دفعة بتقفل المرحلة اللي قبلها لحد ما تتحصّل.')
                    ->modalWidth('4xl')
                    ->fillForm(fn () => $this->planDefaults())
                    ->form([
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\TextInput::make('design_fee')
                                ->label('رسوم التصميم الكلية')
                                ->numeric()->minValue(1)->prefix('ج.م')->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set) => $this->resuggest($get, $set)),
                            Forms\Components\TextInput::make('visit_fee')
                                ->label('رسوم المعاينة (منها)')
                                ->numeric()->minValue(0)->prefix('ج.م')
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set) => $this->resuggest($get, $set)),
                        ]),
                        Forms\Components\Repeater::make('rows')
                            ->label('الدفعات')
                            ->schema([
                                Forms\Components\TextInput::make('title')->label('الدفعة')->required()->columnSpan(2),
                                Forms\Components\Select::make('project_sub_phase_id')->label('قبل مرحلة')->options(fn () => $this->stageOptions())->columnSpan(2),
                                Forms\Components\TextInput::make('amount')->label('المبلغ')->numeric()->minValue(0)->required()->live(onBlur: true),
                                Forms\Components\Hidden::make('is_site_visit'),
                            ])
                            ->columns(5)
                            ->reorderable()
                            ->defaultItems(0),
                        Forms\Components\Placeholder::make('check')
                            ->label('')
                            ->content(function (Forms\Get $get) {
                                $sum = collect($get('rows') ?? [])->sum(fn ($row) => (float) ($row['amount'] ?? 0));
                                $fee = (float) $get('design_fee');
                                $ok = abs($sum - $fee) < 0.01;

                                return new HtmlString(sprintf(
                                    '<span style="font-weight:700;color:%s">مجموع الدفعات %s ج.م من %s ج.م%s</span>',
                                    $ok ? '#059669' : '#dc2626',
                                    number_format($sum, 2),
                                    number_format($fee, 2),
                                    $ok ? ' ✓' : ' (لازم يتساووا)',
                                ));
                            }),
                    ])
                    ->action(function (array $data) {
                        app(PaymentPlanService::class)->apply($this->getOwnerRecord(), (float) $data['design_fee'], $data['rows'] ?? []);
                        Notification::make()->title('اتحفظت خطة الدفعات')->success()->send();
                    }),
                Tables\Actions\CreateAction::make()
                    ->label('إضافة دفعة')
                    ->mutateFormDataUsing(function (array $data) {
                        $data['sort_order'] = (int) $this->getOwnerRecord()->paymentMilestones()->max('sort_order') + 1;

                        return $data;
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('collect')
                    ->label('تسجيل التحصيل')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->authorize(fn (ProjectPaymentMilestone $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (ProjectPaymentMilestone $record) => ! $record->isPaid())
                    ->modalHeading(fn (ProjectPaymentMilestone $record) => "تحصيل: {$record->title} (".number_format((float) $record->amount, 2).' ج.م)')
                    ->form([
                        Forms\Components\DatePicker::make('paid_at')->label('تاريخ التحصيل')->default(today())->required(),
                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة')
                            ->helperText('رسوم التصميم إيراد للشركة، مش عهدة للعميل')
                            ->options(fn () => Treasury::where('is_active', true)->pluck('name', 'id'))
                            ->default(fn () => Treasury::getCompanyMainTreasury()?->id)
                            ->required(),
                        Forms\Components\Select::make('payment_method')->label('طريقة الدفع')->options(ProjectPaymentMilestone::PAYMENT_METHODS)->default('cash')->required(),
                        Forms\Components\TextInput::make('payment_reference')->label('رقم الإيصال / التحويل'),
                        Forms\Components\FileUpload::make('receipt_attachment')->label('صورة الإيصال')->disk('public')->directory('payments'),
                        Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2),
                    ])
                    ->action(function (ProjectPaymentMilestone $record, array $data) {
                        $record->update($data + ['received_by' => auth()->id()]);
                        Notification::make()->title('اتسجل التحصيل')->body($record->subPhase ? "المرحلة [{$record->subPhase->name}] اتفتحت." : null)->success()->send();
                    }),
                Tables\Actions\Action::make('override')
                    ->label('فتح المرحلة قبل الدفع')
                    ->icon('heroicon-o-lock-open')
                    ->color('warning')
                    ->authorize(fn () => (bool) auth()->user()?->can('override_stage_payment'))
                    ->visible(fn (ProjectPaymentMilestone $record) => ! $record->isPaid() && ! $record->isOverridden() && $record->project_sub_phase_id)
                    ->modalDescription('الدفعة هتفضل مستحقة، بس المرحلة هتقدر تبدأ. السبب بيتسجل باسمك.')
                    ->form([
                        Forms\Components\Textarea::make('override_reason')->label('السبب')->required()->rows(2),
                    ])
                    ->action(function (ProjectPaymentMilestone $record, array $data) {
                        $record->update([
                            'override_reason' => $data['override_reason'],
                            'override_by' => auth()->id(),
                            'override_at' => now(),
                        ]);
                        Notification::make()->title('المرحلة اتفتحت باستثناء')->warning()->send();
                    }),
                Tables\Actions\Action::make('cancel_collection')
                    ->label('إلغاء التحصيل')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('الحركة اللي اتسجلت في الخزينة هتتعكس.')
                    ->authorize(fn (ProjectPaymentMilestone $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (ProjectPaymentMilestone $record) => $record->isPaid())
                    ->action(fn (ProjectPaymentMilestone $record) => $record->update([
                        'paid_at' => null,
                        'treasury_id' => null,
                        'payment_method' => null,
                        'payment_reference' => null,
                        'receipt_attachment' => null,
                        'received_by' => null,
                    ])),
                Tables\Actions\EditAction::make()->visible(fn (ProjectPaymentMilestone $record) => ! $record->isPaid()),
                Tables\Actions\DeleteAction::make()->visible(fn (ProjectPaymentMilestone $record) => ! $record->isPaid()),
            ])
            ->emptyStateHeading('مفيش دفعات لسه')
            ->emptyStateDescription('اعمل "خطة دفعات التصميم": المعاينة أول دفعة ومخصومة من الرسوم، والباقي على المراحل.');
    }

    protected function summary(): Htmlable
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $milestones = $project->paymentMilestones()->get();
        $paid = (float) $milestones->filter->isPaid()->sum('amount');
        $total = (float) $milestones->sum('amount');
        $fee = (float) $project->design_fee;

        return new HtmlString(sprintf(
            'رسوم التصميم: <b>%s</b> ج.م · المتحصّل: <b style="color:#059669">%s</b> ج.م · الباقي: <b style="color:#dc2626">%s</b> ج.م'
            .'<br><span style="font-size:12px;opacity:.75">دي أتعاب الشركة (إيراد) ومش بتدخل في عهدة العميل. فلوس الشغل والخامات بتتسجل في «سندات قبض ودفعات عهدة العميل».</span>',
            number_format($fee ?: $total, 2),
            number_format($paid, 2),
            number_format(max(0, $total - $paid), 2),
        ));
    }

    /** @return array<string, mixed> */
    protected function planDefaults(): array
    {
        $project = $this->getOwnerRecord();
        $existing = $project->paymentMilestones()->get();

        if ($existing->isNotEmpty()) {
            return [
                'design_fee' => (float) ($project->design_fee ?: $existing->sum('amount')),
                'visit_fee' => (float) $existing->where('is_site_visit', true)->sum('amount'),
                'rows' => $existing->map(fn (ProjectPaymentMilestone $m) => $m->only(['title', 'project_sub_phase_id', 'amount', 'is_site_visit']))->all(),
            ];
        }

        return ['design_fee' => $project->design_fee, 'visit_fee' => null, 'rows' => []];
    }

    protected function resuggest(Forms\Get $get, Forms\Set $set): void
    {
        $fee = (float) $get('design_fee');
        if ($fee > 0) {
            $set('rows', app(PaymentPlanService::class)->suggest($this->getOwnerRecord(), $fee, (float) $get('visit_fee')));
        }
    }
}
