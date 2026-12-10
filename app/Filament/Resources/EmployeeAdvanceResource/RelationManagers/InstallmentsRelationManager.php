<?php

namespace App\Filament\Resources\EmployeeAdvanceResource\RelationManagers;

use App\Models\AdvanceInstallment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class InstallmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'installments';
    protected static ?string $title = 'جدول أقساط السلفة والسداد';
    protected static ?string $modelLabel = 'قسط سلفة';
    protected static ?string $pluralModelLabel = 'أقساط السلفة';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('installment_number')
                    ->label('رقم القسط')
                    ->numeric()
                    ->required(),
                Forms\Components\DatePicker::make('due_date')
                    ->label('تاريخ الاستحقاق')
                    ->required(),
                Forms\Components\TextInput::make('amount')
                    ->label('مبلغ القسط')
                    ->numeric()
                    ->prefix('ج.م')
                    ->required(),
                Forms\Components\Select::make('status')
                    ->label('حالة القسط')
                    ->options([
                        'pending' => 'معلق (مستحق)',
                        'deducted_from_payroll' => 'تم الخصم من الراتب',
                        'paid_manually' => 'سداد يدوي / كاش',
                        'cancelled' => 'ملغي',
                    ])
                    ->default('pending')
                    ->required(),
                Forms\Components\DatePicker::make('paid_date')
                    ->label('تاريخ السداد الفعلي'),
                Forms\Components\Textarea::make('notes')
                    ->label('ملاحظات'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('installment_number')
                    ->label('القسط')
                    ->formatStateUsing(fn ($state) => "القسط رقم {$state}")
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('due_date')
                    ->label('تاريخ الاستحقاق')
                    ->date('Y-m-d')
                    ->sortable(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('المبلغ')
                    ->money('EGP')
                    ->weight('bold')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),

                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'مستحق الدفع',
                        'deducted_from_payroll' => 'مخصوم من الراتب',
                        'paid_manually' => 'مسدد كاش',
                        'cancelled' => 'ملغي',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'deducted_from_payroll' => 'success',
                        'paid_manually' => 'info',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('paid_date')
                    ->label('تاريخ السداد')
                    ->date('Y-m-d')
                    ->placeholder('لم يسدد بعد'),

                Tables\Columns\TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(30),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('إضافة قسط يدوياً'),
            ])
            ->actions([
                Tables\Actions\Action::make('pay_cash')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('manage_advances'))
                    ->label('سداد كاش')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (AdvanceInstallment $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد استلام وسداد القسط نقداً')
                    ->action(function (AdvanceInstallment $record) {
                        $mainTreasury = \App\Models\Treasury::getCompanyMainTreasury();

                        $record->update([
                            'status' => 'paid_manually',
                            'treasury_id' => $mainTreasury?->id,
                            'paid_date' => now(),
                        ]);
                        // The repayment is posted to the treasury by AdvanceInstallment (PostsToTreasury).
                        $record->advance->recalculateBalance();

                        Notification::make()
                            ->title('تم تسجيل سداد القسط وتوريده إلى الخزينة وتحديث رصيد السلفة')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make()
                    ->after(function (AdvanceInstallment $record) {
                        $record->advance->recalculateBalance();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->after(function () {
                        $this->getOwnerRecord()->recalculateBalance();
                    }),
            ]);
    }
}
