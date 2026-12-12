<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectExpenseResource;
use App\Models\CraftsmanPayment;
use App\Services\CraftsmanPaymentService;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The craftsmen's payments on the project: the advance, progress claims and the settlement
 * after handover. "صرف" records what he was actually handed and books it as an expense.
 */
class CraftsmanPaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'craftsmanPayments';

    protected static ?string $title = 'مستحقات الصنايعية';

    protected static ?string $modelLabel = 'دفعة صنايعي';

    protected static ?string $pluralModelLabel = 'مستحقات الصنايعية';

    protected static ?string $icon = 'heroicon-o-wallet';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return (bool) $user?->can('view_craftsman_assignments') && $user->canSeeProjectFinancials();
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $due = $ownerRecord->craftsmanPayments()->due()->whereDate('due_date', '<=', today()->addDays(CraftsmanPaymentService::REMIND_DAYS))->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'danger';
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['craftsman', 'assignment', 'expense']))
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'مستحقات الصنايعية - '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::craftsmanPayments(false))->totals(['المستحق', 'اتصرف فعلاً']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('craftsman.name')
                    ->label('الصنايعي')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (CraftsmanPayment $record) => $record->assignment?->scope),
                Tables\Columns\TextColumn::make('title')
                    ->label('الدفعة')
                    ->badge()
                    ->color(fn (CraftsmanPayment $record) => match ($record->kind) {
                        CraftsmanPayment::ADVANCE => 'info',
                        CraftsmanPayment::FINAL => 'success',
                        default => 'primary',
                    })
                    ->description(fn (CraftsmanPayment $record) => $record->earned_amount !== null
                        ? 'قيمة الشغل لحد دلوقتي '.number_format((float) $record->earned_amount, 0).' ج.م'
                        : null),
                Tables\Columns\TextColumn::make('due_amount')
                    ->label('المستحق')
                    ->money('EGP')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('due_date')
                    ->label('الميعاد')
                    ->date('d/m/Y')
                    ->sortable()
                    ->color(fn (CraftsmanPayment $record) => $record->isDue() && $record->due_date->lt(today()) ? 'danger'
                        : ($record->isDue() && $record->due_date->lte(today()->addDays(CraftsmanPaymentService::REMIND_DAYS)) ? 'warning' : null))
                    ->description(fn (CraftsmanPayment $record) => $record->isDue() ? $this->dueIn($record) : null),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => CraftsmanPayment::STATUSES[$state][0] ?? $state)
                    ->color(fn (string $state) => CraftsmanPayment::STATUSES[$state][1] ?? 'gray'),
                Tables\Columns\TextColumn::make('paid_amount')
                    ->label('اتصرف فعلاً')
                    ->money('EGP')
                    ->placeholder('—')
                    ->description(fn (CraftsmanPayment $record) => match (true) {
                        $record->difference() === null || abs($record->difference()) < 0.01 => $record->paid_at?->format('d/m/Y'),
                        $record->difference() > 0 => 'زيادة '.number_format($record->difference(), 0).' · '.$record->paid_at?->format('d/m/Y'),
                        default => 'أقل '.number_format(abs($record->difference()), 0).' · '.$record->paid_at?->format('d/m/Y'),
                    })
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('اتصرف')),
            ])
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("case when status = 'due' then 0 else 1 end")
                ->orderBy('due_date'))
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(collect(CraftsmanPayment::STATUSES)->map(fn ($s) => $s[0])->all()),
                Tables\Filters\SelectFilter::make('craftsman_id')
                    ->label('الصنايعي')
                    ->relationship('craftsman', 'name'),
            ])
            ->actions([
                Tables\Actions\Action::make('pay')
                    ->label('صرف')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->button()
                    ->visible(fn (CraftsmanPayment $record) => $record->isDue())
                    ->authorize(fn () => (bool) auth()->user()?->can('create_expenses'))
                    ->modalHeading(fn (CraftsmanPayment $record) => 'صرف '.$record->kindLabel().' لـ '.$record->craftsman?->name)
                    ->modalDescription(fn (CraftsmanPayment $record) => 'المستحق '.number_format((float) $record->due_amount, 2)
                        .' ج.م. اكتب اللي خده فعلاً: لو أكتر أو أقل، الفرق بيتخصم أو يتضاف في الدفعة الجاية لوحده.')
                    ->form(fn (CraftsmanPayment $record) => [
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ اللي اتصرف فعلاً')
                            ->numeric()
                            ->minValue(0.01)
                            ->default((float) $record->due_amount)
                            ->suffix('ج.م')
                            ->required(),
                        Forms\Components\DatePicker::make('date')
                            ->label('تاريخ الصرف')
                            ->default(today())
                            ->required(),
                        Forms\Components\Select::make('source')
                            ->label('اتصرف من')
                            ->options([
                                'client_custody' => 'من عهدة العميل مباشرة',
                                'company_fund' => 'دفعتها الشركة (مطالبة لاحقة)',
                                'supervisor_pocket' => 'من عهدة المشرف الشخصية',
                            ])
                            ->default('client_custody')
                            ->required(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات')
                            ->placeholder('مثلاً: خد 500 زيادة سلفة على الدفعة الجاية')
                            ->rows(2),
                    ])
                    ->action(function (CraftsmanPayment $record, array $data) {
                        $expense = app(CraftsmanPaymentService::class)->pay(
                            $record, (float) $data['amount'], CarbonImmutable::parse($data['date']), $data['source'], auth()->user(), $data['notes'] ?? null,
                        );

                        Notification::make()
                            ->title('اتصرف '.number_format((float) $data['amount'], 0).' ج.م')
                            ->body($expense->status === 'approved' ? 'اتسجل مصروف على المشروع.' : 'اتسجل مصروف مستني المراجعة.')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('reschedule')
                        ->label('تغيير الميعاد')
                        ->icon('heroicon-o-calendar')
                        ->visible(fn (CraftsmanPayment $record) => $record->isDue())
                        ->authorize(fn () => (bool) auth()->user()?->can('manage_craftsman_assignments'))
                        ->fillForm(fn (CraftsmanPayment $record) => ['due_date' => $record->due_date])
                        ->form([Forms\Components\DatePicker::make('due_date')->label('الميعاد الجديد')->required()])
                        ->action(fn (CraftsmanPayment $record, array $data) => $record->update(['due_date' => $data['due_date']])),
                    Tables\Actions\Action::make('expense')
                        ->label('المصروف')
                        ->icon('heroicon-o-receipt-percent')
                        ->visible(fn (CraftsmanPayment $record) => $record->project_expense_id !== null)
                        ->url(fn (CraftsmanPayment $record) => ProjectExpenseResource::getUrl('edit', ['record' => $record->project_expense_id])),
                    Tables\Actions\Action::make('cancel')
                        ->label('إلغاء الدفعة')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (CraftsmanPayment $record) => $record->isDue())
                        ->authorize(fn () => (bool) auth()->user()?->can('manage_craftsman_assignments'))
                        ->action(fn (CraftsmanPayment $record) => app(CraftsmanPaymentService::class)->cancel($record)),
                ]),
            ])
            ->emptyStateHeading('مفيش مستحقات للصنايعية لسه')
            ->emptyStateDescription('حدد المبلغ المتفق عليه والمقدم في تاب الصنايعية، والدفعات بالإنجاز والتسوية بتتعمل من هناك.')
            ->emptyStateIcon('heroicon-o-wallet');
    }

    private function dueIn(CraftsmanPayment $record): string
    {
        $days = (int) today()->diffInDays($record->due_date, false);

        return match (true) {
            $days < 0 => 'متأخرة '.abs($days).' يوم',
            $days === 0 => 'النهارده',
            $days === 1 => 'بكرة',
            default => "بعد {$days} أيام",
        };
    }
}
