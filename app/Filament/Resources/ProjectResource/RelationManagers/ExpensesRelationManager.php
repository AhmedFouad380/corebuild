<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Forms\ExpenseItemsSection;
use App\Models\ProjectExpense;
use App\Models\ProjectPhase;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class ExpensesRelationManager extends RelationManager
{
    protected static string $relationship = 'expenses';

    protected static ?string $title = 'فواتير ومصروفات المشروع ونسبة الإشراف';

    protected static ?string $modelLabel = 'مصروف / فاتورة';

    protected static ?string $pluralModelLabel = 'مصروفات وفواتير المشروع';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات الفاتورة والمصروف')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('بيان المصروف')
                            ->placeholder('مثال: شراء مواسير تغذية، مصنعية دهان..')
                            ->required()
                            ->columnSpanFull(),
                        Forms\Components\Select::make('expense_type_id')
                            ->label('نوع المصروف')
                            ->relationship('type', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('اسم نوع المصروف الجديد')
                                    ->required(),
                                Forms\Components\TextInput::make('code')
                                    ->label('كود النوع المختصر (اختياري)'),
                            ])
                            ->nullable(),
                        Forms\Components\Select::make('expense_category_id')
                            ->label('تصنيف المصروف')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('اسم تصنيف المصروف الجديد')
                                    ->required(),
                                Forms\Components\TextInput::make('code')
                                    ->label('كود التصنيف المختصر (اختياري)'),
                            ])
                            ->nullable(),
                        Forms\Components\Select::make('project_phase_id')
                            ->label('المرحلة المرتبطة')
                            ->options(fn (RelationManager $livewire) => ProjectPhase::where('project_id', $livewire->getOwnerRecord()->id)->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Forms\Components\TextInput::make('vendor_name')
                            ->label('اسم التاجر / المورد / الفني'),
                        Forms\Components\TextInput::make('invoice_number')
                            ->label('رقم الفاتورة / الإيصال'),
                        Forms\Components\DatePicker::make('expense_date')
                            ->label('تاريخ الصرف')
                            ->default(now())
                            ->required(),
                    ])->columns(3),

                ExpenseItemsSection::make(),

                Forms\Components\Section::make('المبالغ الحسابية ونسبة أتعاب الإشراف')
                    ->schema([
                        Forms\Components\TextInput::make('amount')
                            ->label('قيمة المصروف / الفاتورة')
                            ->disabled(fn (Forms\Get $get): bool => filled($get('items')))
                            ->dehydrated()
                            ->helperText(fn (Forms\Get $get): ?string => filled($get('items')) ? 'محسوبة من سطور الفاتورة' : null)
                            ->numeric()
                            ->prefix('ج.م')
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                $rate = (float) $get('management_fee_rate');
                                $amount = (float) $state;
                                $fee = round($amount * ($rate / 100), 2);
                                $set('management_fee_amount', $fee);
                                $set('total_amount_billed', round($amount + $fee, 2));
                            }),
                        Forms\Components\TextInput::make('management_fee_rate')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('نسبة الإشراف المطبقة (%)')
                            ->numeric()
                            ->suffix('%')
                            ->default(fn (RelationManager $livewire) => $livewire->getOwnerRecord()->management_fee_percentage ?? 15.00)
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                $rate = (float) $state;
                                $amount = (float) $get('amount');
                                $fee = round($amount * ($rate / 100), 2);
                                $set('management_fee_amount', $fee);
                                $set('total_amount_billed', round($amount + $fee, 2));
                            }),
                        Forms\Components\TextInput::make('management_fee_amount')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('أتعاب الإشراف المحسوبة')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(),
                        Forms\Components\TextInput::make('total_amount_billed')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('الإجمالي على العميل')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(),
                        Forms\Components\Select::make('payment_source')
                            ->label('طريقة ومصدر الصرف')
                            ->options([
                                'client_custody' => 'من عهدة العميل مباشرة',
                                'company_fund' => 'دفعتها الشركة (مطالبة لاحقة)',
                                'supervisor_pocket' => 'من عهدة المشرف الشخصية',
                            ])
                            ->default('client_custody')
                            ->required(),
                        Forms\Components\Select::make('status')
                            ->label('حالة الاعتماد')
                            ->options([
                                'draft' => 'مسودة',
                                'pending_review' => 'بانتظار المراجعة',
                                'approved' => 'معتمد ومحمل على المشروع',
                                'rejected' => 'مرفوض',
                            ])
                            // Approving needs approve_expenses (also enforced in the model).
                            ->default(fn () => ProjectExpense::userCanSetStatus('approved') ? 'approved' : 'pending_review')
                            ->disableOptionWhen(fn (string $value, ?ProjectExpense $record) => $value === 'approved'
                                && $record?->status !== 'approved'
                                && ! ProjectExpense::userCanSetStatus('approved'))
                            ->required(),
                        Forms\Components\FileUpload::make('invoice_receipt_file')
                            ->label('صورة الفاتورة / الإيصال المرفق')
                            ->directory('expenses')
                            ->image()
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                Tables\Columns\TextColumn::make('expense_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('بيان المصروف')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('type.name')
                    ->label('النوع')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                Tables\Columns\TextColumn::make('category.name')
                    ->label('التصنيف')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('vendor_name')
                    ->label('المورد/الفني')
                    ->searchable(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('المصروف الفعلي')
                    ->money('EGP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('management_fee_rate')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('نسبة الإشراف')
                    ->suffix('%'),
                Tables\Columns\TextColumn::make('management_fee_amount')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('أتعاب الإشراف')
                    ->money('EGP')
                    ->color('warning'),
                Tables\Columns\TextColumn::make('total_amount_billed')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('الإجمالي على العميل')
                    ->money('EGP')
                    ->weight('bold')
                    ->color('danger'),
                Tables\Columns\ImageColumn::make('invoice_receipt_file')
                    ->label('الفاتورة')
                    ->circular(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('expense_type_id')
                    ->label('نوع المصروف')
                    ->relationship('type', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('expense_category_id')
                    ->label('تصنيف المصروف')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('expense_date', 'desc')
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'مصروفات '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::projectExpenses(false))->totals(ExportColumns::projectExpenseTotals()),
                Tables\Actions\CreateAction::make()
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['created_by'] = auth()->id() ?? 1;

                        return $data;
                    })
                    ->after(fn (ProjectExpense $record) => $record->syncAmountFromItems()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->after(fn (ProjectExpense $record) => $record->syncAmountFromItems()),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }
}
