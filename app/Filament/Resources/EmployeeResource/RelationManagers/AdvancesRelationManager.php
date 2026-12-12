<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\EmployeeAdvanceResource;
use App\Models\EmployeeAdvance;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AdvancesRelationManager extends RelationManager
{
    protected static string $relationship = 'advances';

    protected static ?string $title = 'السلف';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $balance = $ownerRecord->advancesBalance();

        return $balance > 0 ? number_format($balance, 0) : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'warning';
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('advance_number')->label('رقم السلفة')->badge()->color('primary'),
                Tables\Columns\TextColumn::make('request_date')->label('التاريخ')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('amount')->label('المبلغ')->money('EGP'),
                Tables\Columns\TextColumn::make('installments_count')->label('الأقساط')
                    ->formatStateUsing(fn (EmployeeAdvance $record) => "{$record->installments_count} × ".number_format((float) $record->monthly_installment, 0)),
                Tables\Columns\TextColumn::make('paid_amount')->label('اتسدد')->money('EGP')->color('success'),
                Tables\Columns\TextColumn::make('remaining_amount')->label('الباقي')->money('EGP')->weight('bold')->color('warning'),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn ($state) => EmployeeAdvanceResource::STATUSES[$state] ?? $state),
            ])
            ->defaultSort('request_date', 'desc')
            ->recordUrl(fn (EmployeeAdvance $record) => EmployeeAdvanceResource::getUrl('edit', ['record' => $record]));
    }
}
