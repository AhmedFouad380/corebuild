<?php

namespace App\Filament\Client\Resources\ProjectResource\RelationManagers;

use App\Models\ClientPayment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'clientPayments';

    protected static ?string $title = 'الدفعات المسددة';

    protected static ?string $modelLabel = 'دفعة';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('payment_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('payment_date')->label('التاريخ')->date('Y-m-d')->sortable(),
                Tables\Columns\TextColumn::make('payment_reference')->label('رقم السند'),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->badge()
                    ->formatStateUsing(fn ($state) => [
                        'cash' => 'نقدي',
                        'bank_transfer' => 'تحويل بنكي',
                        'cheque' => 'شيك',
                        'online' => 'دفع إلكتروني',
                    ][$state] ?? $state),
                Tables\Columns\TextColumn::make('amount')->label('المبلغ')->money('EGP')->weight('bold')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('receipt_attachment')
                    ->label('الإيصال')
                    ->formatStateUsing(fn ($state) => $state ? 'عرض' : null)
                    ->url(fn (ClientPayment $record) => $record->receipt_attachment
                        ? Storage::disk('public')->url($record->receipt_attachment)
                        : null, shouldOpenInNewTab: true)
                    ->color('primary')
                    ->placeholder('—'),
            ])
            ->emptyStateHeading('لا توجد دفعات مسجلة بعد');
    }
}
