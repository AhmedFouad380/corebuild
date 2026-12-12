<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\PayrollResource;
use App\Models\PayrollItem;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class PayrollItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'payrollItems';

    protected static ?string $title = 'المرتبات اللي اتصرفت';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('payroll')->join('payrolls', 'payrolls.id', '=', 'payroll_items.payroll_id')
                ->select('payroll_items.*')->orderByDesc('payrolls.year')->orderByDesc('payrolls.month'))
            ->columns([
                Tables\Columns\TextColumn::make('payroll.title')->label('المسير'),
                Tables\Columns\TextColumn::make('total_gross_salary')->label('المرتب والبدلات')->money('EGP'),
                Tables\Columns\TextColumn::make('bonus_amount')->label('مكافآت')->money('EGP')->color('success'),
                Tables\Columns\TextColumn::make('deductions')->label('خصومات')
                    ->state(fn (PayrollItem $record) => (float) $record->fixed_deductions + (float) $record->penalties_amount)->money('EGP')->color('danger'),
                Tables\Columns\TextColumn::make('advance_deduction')->label('قسط سلفة')->money('EGP')->color('warning'),
                Tables\Columns\TextColumn::make('net_salary')->label('الصافي')->money('EGP')->weight('bold'),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'paid' ? 'اتصرف' : 'لسه')
                    ->color(fn ($state) => $state === 'paid' ? 'success' : 'warning'),
            ])
            ->recordUrl(fn (PayrollItem $record) => PayrollResource::getUrl('edit', ['record' => $record->payroll_id]));
    }
}
