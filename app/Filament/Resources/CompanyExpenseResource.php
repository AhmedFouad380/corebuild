<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CompanyExpenseResource\Pages;
use App\Models\CompanyExpense;
use App\Models\Treasury;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CompanyExpenseResource extends Resource
{
    protected static ?string $model = CompanyExpense::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $modelLabel = 'مصروف عام للشركة';

    protected static ?string $pluralModelLabel = 'المصروفات العامة والتشغيلية';

    protected static ?string $navigationGroup = 'مالية الشركة والمصروفات العامة';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات المصروف العام والجهة')
                    ->schema([
                        Forms\Components\TextInput::make('expense_number')
                            ->label('رقم السند / القيد')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('تلقائي عند الحفظ (مثال: CEXP-202609-0001)'),
                        Forms\Components\Select::make('company_expense_category_id')
                            ->label('تصنيف المصروف العام')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('اسم التصنيف الجديد')
                                    ->required(),
                                Forms\Components\TextInput::make('code')
                                    ->label('الكود المختصر'),
                            ]),
                        Forms\Components\DatePicker::make('expense_date')
                            ->label('تاريخ الصرف')
                            ->default(now())
                            ->required(),
                        Forms\Components\TextInput::make('title')
                            ->label('بيان المصروف')
                            ->placeholder('مثال: سداد فاتورة كهرباء المقر، شراء مستلزمات بوفيه، إيجار المكتب')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('paid_to')
                            ->label('المستلم / الجهة المدفوع لها')
                            ->placeholder('مثال: شركة الكهرباء، مالك العقار، هايبر ماركت')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('invoice_number')
                            ->label('رقم الفاتورة / الإيصال المالي')
                            ->placeholder('INV-00123')
                            ->maxLength(100),
                    ])->columns(3),

                Forms\Components\Section::make('المبلغ وطريقة السداد والمرفقات')
                    ->schema([
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ الإجمالي')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required(),
                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة / الحساب المنصرف منه')
                            ->relationship('treasury', 'name')
                            ->default(fn () => Treasury::getCompanyMainTreasury()?->id)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('يتم الخصم من خزينة الشركة ورأس المال'),
                        Forms\Components\Select::make('payment_method')
                            ->label('طريقة الدفع')
                            ->options([
                                'cash' => 'نقدي (كاش)',
                                'bank_transfer' => 'تحويل بنكي',
                                'credit_card' => 'بطاقة ائتمان / فيزا الشركة',
                                'cheque' => 'شيك مصرفي',
                                'petty_cash' => 'عهدة مكتبية',
                            ])
                            ->default('cash')
                            ->required(),
                        Forms\Components\Select::make('status')
                            ->label('حالة الاعتماد')
                            ->options([
                                'approved' => 'معتمد ومسدد',
                                'pending_approval' => 'قيد المراجعة والاعتماد',
                                'draft' => 'مسودة',
                                'rejected' => 'مرفوض',
                            ])
                            // Approving needs approve_company_expenses (also enforced in the model).
                            ->default(fn () => CompanyExpense::userCanSetStatus('approved') ? 'approved' : 'pending_approval')
                            ->disableOptionWhen(fn (string $value, ?CompanyExpense $record) => $value === 'approved'
                                && $record?->status !== 'approved'
                                && ! CompanyExpense::userCanSetStatus('approved'))
                            ->required(),
                        Forms\Components\FileUpload::make('receipt_file')
                            ->label('صورة الإيصال / الفاتورة الضريبية')
                            ->directory('company_expenses_receipts')
                            ->image()
                            ->openable()
                            ->downloadable()
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('description')
                            ->label('تفاصيل إضافية / ملاحظات الصرف')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportExcelAction::make()->filename('مصروفات الشركة')->columns(fn () => ExportColumns::companyExpenses())->totals(['المبلغ']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('expense_number')
                    ->label('رقم السند')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('expense_date')
                    ->label('تاريخ الصرف')
                    ->date('Y-m-d')
                    ->sortable(),

                Tables\Columns\TextColumn::make('title')
                    ->label('بيان المصروف')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('category.name')
                    ->label('التصنيف')
                    ->badge()
                    ->color('info')
                    ->searchable(),

                Tables\Columns\TextColumn::make('paid_to')
                    ->label('الجهة / المستلم')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('amount')
                    ->label('المبلغ')
                    ->money('EGP')
                    ->sortable()
                    ->weight('bold')
                    ->color('danger')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cash' => 'نقدي',
                        'bank_transfer' => 'تحويل بنكي',
                        'credit_card' => 'فيزا الشركة',
                        'cheque' => 'شيك',
                        'petty_cash' => 'عهدة مكتبية',
                        default => $state,
                    })
                    ->color('gray'),

                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'approved' => 'معتمد',
                        'pending_approval' => 'قيد الاعتماد',
                        'draft' => 'مسودة',
                        'rejected' => 'مرفوض',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'approved' => 'success',
                        'pending_approval' => 'warning',
                        'draft' => 'gray',
                        'rejected' => 'danger',
                        default => 'secondary',
                    }),

                Tables\Columns\IconColumn::make('receipt_file')
                    ->label('مرفق')
                    ->icon(fn ($state) => $state ? 'heroicon-o-paper-clip' : 'heroicon-o-minus')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('expense_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('company_expense_category_id')
                    ->label('تصنيف المصروف')
                    ->relationship('category', 'name'),
                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options([
                        'cash' => 'نقدي (كاش)',
                        'bank_transfer' => 'تحويل بنكي',
                        'credit_card' => 'بطاقة ائتمان',
                        'cheque' => 'شيك',
                        'petty_cash' => 'عهدة مكتبية',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة الاعتماد')
                    ->options([
                        'approved' => 'معتمد',
                        'pending_approval' => 'قيد الاعتماد',
                        'draft' => 'مسودة',
                        'rejected' => 'مرفوض',
                    ]),
                Tables\Filters\Filter::make('expense_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('expense_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('expense_date', '<=', $date));
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('approve')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('approve_company_expenses'))
                    ->label('اعتماد')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (CompanyExpense $record) => $record->status !== 'approved')
                    ->requiresConfirmation()
                    ->action(function (CompanyExpense $record) {
                        $record->update([
                            'status' => 'approved',
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                        ]);
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanyExpenses::route('/'),
            'create' => Pages\CreateCompanyExpense::route('/create'),
            'edit' => Pages\EditCompanyExpense::route('/{record}/edit'),
        ];
    }
}
