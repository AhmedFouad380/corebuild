<?php

namespace App\Filament\Resources;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Filament\Resources\TreasuryTransactionResource\Pages;
use App\Models\TreasuryTransaction;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class TreasuryTransactionResource extends Resource
{
    protected static ?string $model = TreasuryTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $modelLabel = 'حركة نقدية / قيد خزينة';

    protected static ?string $pluralModelLabel = 'سجل حركات الخزائن وكشف الحساب';

    protected static ?string $navigationGroup = 'مالية الشركة والمصروفات العامة';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('تفاصيل حركة الخزينة')
                    ->schema([
                        Forms\Components\TextInput::make('transaction_number')
                            ->label('رقم المعاملة')
                            ->disabled(),

                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة')
                            ->relationship('treasury', 'name')
                            ->disabled(),

                        Forms\Components\Select::make('transaction_type')
                            ->label('نوع المعاملة')
                            ->options(TreasuryTransactionType::class)
                            ->disabled(),

                        Forms\Components\Select::make('type')
                            ->label('الاتجاه (وارد / منصرف)')
                            ->options(TransactionDirection::class)
                            ->disabled(),

                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ')
                            ->numeric()
                            ->prefix('ج.م')
                            ->disabled(),

                        Forms\Components\DatePicker::make('transaction_date')
                            ->label('تاريخ العملية')
                            ->disabled(),

                        Forms\Components\TextInput::make('title')
                            ->label('البيان')
                            ->disabled()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('project_id')
                            ->label('المشروع المرتبط')
                            ->relationship('project', 'name')
                            ->disabled(),

                        Forms\Components\TextInput::make('balance_before')
                            ->label('الرصيد قبل العملية')
                            ->numeric()
                            ->prefix('ج.م')
                            ->disabled(),

                        Forms\Components\TextInput::make('balance_after')
                            ->label('الرصيد بعد العملية')
                            ->numeric()
                            ->prefix('ج.م')
                            ->disabled(),

                        Forms\Components\TextInput::make('payment_reference')
                            ->label('رقم الإيصال / السند')
                            ->disabled(),

                        Forms\Components\FileUpload::make('receipt_file')
                            ->label('المستند المرفق')
                            ->disabled()
                            ->openable()
                            ->downloadable()
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('description')
                            ->label('تفاصيل وملاحظات إضافية')
                            ->disabled()
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportExcelAction::make()->filename('حركات الخزائن')->columns(fn () => ExportColumns::treasuryTransactions())->totals([]),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('transaction_number')
                    ->label('رقم المعاملة')
                    ->searchable()
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('transaction_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),

                Tables\Columns\TextColumn::make('treasury.name')
                    ->label('الخزينة')
                    ->badge()
                    ->color('primary')
                    ->searchable(),

                Tables\Columns\TextColumn::make('title')
                    ->label('البيان')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع المرتبط')
                    ->badge()
                    ->color('info')
                    ->placeholder('عام للشركة')
                    ->searchable(),

                Tables\Columns\TextColumn::make('transaction_type')
                    ->label('نوع الحركة')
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
                    ->weight('bold')
                    ->toggleable(),

                Tables\Columns\IconColumn::make('receipt_file')
                    ->label('مرفق')
                    ->icon(fn ($state) => $state ? 'heroicon-o-paper-clip' : 'heroicon-o-minus')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('treasury_id')
                    ->label('تصفية حسب الخزينة')
                    ->relationship('treasury', 'name'),

                Tables\Filters\SelectFilter::make('project_id')
                    ->label('تصفية حسب المشروع')
                    ->relationship('project', 'name'),

                Tables\Filters\SelectFilter::make('transaction_type')
                    ->label('نوع العملية')
                    ->options(TreasuryTransactionType::class),

                Tables\Filters\SelectFilter::make('type')
                    ->label('وارد / منصرف')
                    ->options(TransactionDirection::class),

                Tables\Filters\Filter::make('transaction_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('transaction_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('transaction_date', '<=', $date));
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTreasuryTransactions::route('/'),
            'view' => Pages\ViewTreasuryTransaction::route('/{record}'),
        ];
    }
}
