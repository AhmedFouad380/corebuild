<?php

namespace App\Filament\Resources\TreasuryResource\RelationManagers;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'سجل الحركات والمعاملات النقدية';

    protected static ?string $modelLabel = 'حركة نقدية';

    protected static ?string $pluralModelLabel = 'حركات الخزينة';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('transaction_number')->label('رقم الحركة')->disabled(),
                Forms\Components\Select::make('transaction_type')->label('نوع الحركة')->options(TreasuryTransactionType::class)->disabled(),
                Forms\Components\TextInput::make('amount')->label('المبلغ')->disabled(),
                Forms\Components\DatePicker::make('transaction_date')->label('التاريخ')->disabled(),
                Forms\Components\TextInput::make('title')->label('البيان')->disabled()->columnSpanFull(),
                Forms\Components\Textarea::make('description')->label('التفاصيل')->disabled()->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'حركات '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::treasuryTransactions(false))->totals([]),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('transaction_number')
                    ->label('رقم الحركة')
                    ->searchable()
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('transaction_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),

                Tables\Columns\TextColumn::make('title')
                    ->label('البيان')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع المرتبط')
                    ->badge()
                    ->color('info')
                    ->placeholder('حركة عامة للشركة')
                    ->searchable(),

                Tables\Columns\TextColumn::make('transaction_type')
                    ->label('نوع العملية')
                    ->badge(),

                Tables\Columns\TextColumn::make('type')
                    ->label('الاتجاه')
                    ->badge(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('المبلغ')
                    ->money('EGP')
                    ->weight('bold')
                    ->color(fn ($record) => $record->type === TransactionDirection::Inflow ? 'success' : 'danger'),

                Tables\Columns\TextColumn::make('balance_after')
                    ->label('الرصيد بعدها')
                    ->money('EGP')
                    ->weight('bold'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('transaction_type')
                    ->label('نوع العملية')
                    ->options(TreasuryTransactionType::class),
                Tables\Filters\SelectFilter::make('type')
                    ->label('الاتجاه')
                    ->options(TransactionDirection::class),
            ]);
    }
}
