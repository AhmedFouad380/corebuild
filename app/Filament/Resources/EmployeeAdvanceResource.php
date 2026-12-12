<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmployeeAdvanceResource\Pages;
use App\Filament\Resources\EmployeeAdvanceResource\RelationManagers\InstallmentsRelationManager;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Treasury;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class EmployeeAdvanceResource extends Resource
{
    protected static ?string $model = EmployeeAdvance::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $modelLabel = 'سلفة موظف';

    protected static ?string $pluralModelLabel = 'سلف وأقساط الموظفين';

    protected static ?string $navigationGroup = 'شؤون الموظفين والرواتب';

    protected static ?int $navigationSort = 2;

    public const STATUSES = [
        'pending' => 'بانتظار الموافقة',
        'approved' => 'معتمدة',
        'disbursed' => 'جاري السداد',
        'completed' => 'اتسددت بالكامل',
        'rejected' => 'مرفوضة',
        'cancelled' => 'ملغاة',
    ];

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات السلفة والموظف')
                    ->schema([
                        Forms\Components\TextInput::make('advance_number')
                            ->label('رقم طلب السلفة')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('تلقائي عند الحفظ (ADV-...)'),

                        Forms\Components\Select::make('employee_id')
                            ->label('الموظف')
                            ->relationship('employee', 'name', fn ($query) => $query->where('is_active', true))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText(function (Forms\Get $get) {
                                $employee = Employee::find($get('employee_id'));

                                return $employee
                                    ? 'صافي مرتبه في الشهر '.number_format($employee->fixedNetSalary(), 0).' ج.م'
                                        .($employee->advancesBalance() > 0 ? ' · عليه سلف باقي منها '.number_format($employee->advancesBalance(), 0).' ج.م' : '')
                                    : null;
                            }),

                        Forms\Components\DatePicker::make('request_date')
                            ->label('تاريخ الطلب')
                            ->default(now())
                            ->required(),

                        Forms\Components\TextInput::make('amount')
                            ->label('مبلغ السلفة المطلوب')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                $count = max(1, (int) $get('installments_count'));
                                if ($state) {
                                    $set('monthly_installment', round((float) $state / $count, 2));
                                }
                            }),

                        Forms\Components\Select::make('repayment_type')
                            ->label('طريقة السداد')
                            ->options([
                                'monthly_installments' => 'أقساط شهرية مجدولة',
                                'single_payment' => 'خصم كامل من أول راتب قادم',
                            ])
                            ->default('monthly_installments')
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                if ($state === 'single_payment') {
                                    $set('installments_count', 1);
                                    $set('monthly_installment', (float) $get('amount'));
                                }
                            }),

                        Forms\Components\TextInput::make('installments_count')
                            ->label('عدد أشهر الأقساط')
                            ->numeric()
                            ->default(1)
                            ->minValue(1)
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                $amount = (float) $get('amount');
                                $count = max(1, (int) $state);
                                if ($amount) {
                                    $set('monthly_installment', round($amount / $count, 2));
                                }
                            }),

                        Forms\Components\TextInput::make('monthly_installment')
                            ->label('قيمة القسط الشهري التقريبي')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly()
                            ->helperText('يتم حسابه تلقائياً بناءً على المبلغ وعدد الأقساط'),

                        Forms\Components\DatePicker::make('first_deduction_date')
                            ->label('تاريخ بدء الخصم (أول قسط)')
                            ->default(now()->startOfMonth()->addMonth())
                            ->required(),

                        Forms\Components\Textarea::make('reason')
                            ->label('سبب طلب السلفة')
                            ->placeholder('اكتب سبب طلب الموظف للسلفة...')
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('حالة السلفة والاعتماد')
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->label('حالة الطلب')
                            ->options([
                                'pending' => 'معلقة (بانتظار الموافقة)',
                                'approved' => 'معتمدة (جاهزة للصرف)',
                                'disbursed' => 'مصروفة وجاري السداد',
                                'completed' => 'تم السداد بالكامل',
                                'rejected' => 'مرفوضة',
                                'cancelled' => 'ملغاة',
                            ])
                            ->default('pending')
                            // Approving / disbursing needs approve_advances (also enforced in the model).
                            ->disableOptionWhen(fn (string $value, ?EmployeeAdvance $record) => $value !== $record?->status
                                && ! EmployeeAdvance::userCanSetStatus($value))
                            ->required(),

                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة المنصرف منها السلفة')
                            ->relationship('treasury', 'name')
                            ->default(fn () => Treasury::getCompanyMainTreasury()?->id)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('يتم الخصم من خزينة الشركة ورأس المال'),

                        Forms\Components\DatePicker::make('disbursement_date')
                            ->label('تاريخ صرف وتسليم السلفة للموظف'),

                        Forms\Components\TextInput::make('paid_amount')
                            ->label('المبلغ المسدد حتى الآن')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->readOnly(),

                        Forms\Components\TextInput::make('remaining_amount')
                            ->label('المتبقي للسداد')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('سبب الرفض (في حال الرفض)')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('advance_number')
                    ->label('رقم السلفة')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('employee.name')
                    ->label('الموظف')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('amount')
                    ->label('قيمة السلفة')
                    ->money('EGP')
                    ->sortable()
                    ->weight('bold')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي السلف')->money('EGP')),

                Tables\Columns\TextColumn::make('installments_count')
                    ->label('الأقساط')
                    ->formatStateUsing(fn ($record) => "{$record->installments_count} قسط ({$record->monthly_installment} ج.م)")
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('paid_amount')
                    ->label('المسدد')
                    ->money('EGP')
                    ->color('success')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي المسدد')->money('EGP')),

                Tables\Columns\TextColumn::make('remaining_amount')
                    ->label('المتبقي')
                    ->money('EGP')
                    ->weight('bold')
                    ->color('danger')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي المتبقي')->money('EGP')),

                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'بانتظار الموافقة',
                        'approved' => 'معتمدة',
                        'disbursed' => 'جاري السداد',
                        'completed' => 'تم السداد بالكامل',
                        'rejected' => 'مرفوضة',
                        'cancelled' => 'ملغاة',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'info',
                        'disbursed' => 'primary',
                        'completed' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('request_date')
                    ->label('تاريخ الطلب')
                    ->date('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('employee_id')
                    ->label('الموظف')
                    ->relationship('employee', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options([
                        'pending' => 'بانتظار الموافقة',
                        'approved' => 'معتمدة',
                        'disbursed' => 'جاري السداد',
                        'completed' => 'تم السداد بالكامل',
                        'rejected' => 'مرفوضة',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('approve_and_disburse')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('approve_advances'))
                    ->label('اعتماد وصرف')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (EmployeeAdvance $record) => in_array($record->status, ['pending', 'approved']))
                    ->requiresConfirmation()
                    ->modalHeading('اعتماد السلفة وتوليد جدول الأقساط')
                    ->modalDescription('سيتم تحويل حالة السلفة إلى "مصروفة" وتوليد جدول الأقساط تلقائياً للخصم من الرواتب.')
                    ->action(function (EmployeeAdvance $record) {
                        $treasury = $record->treasury ?? Treasury::getCompanyMainTreasury();

                        $record->update([
                            'status' => 'disbursed',
                            'treasury_id' => $treasury?->id,
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                            'disbursement_date' => now(),
                            'remaining_amount' => $record->amount - $record->paid_amount,
                        ]);

                        // Posting the disbursement to the treasury happens in EmployeeAdvance (PostsToTreasury).
                        $record->generateInstallments();

                        Notification::make()
                            ->title('تم اعتماد وصرف السلفة وتوليد جدول الأقساط وقيدها بالخزينة')
                            ->success()
                            ->send();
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
        return [
            InstallmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployeeAdvances::route('/'),
            'create' => Pages\CreateEmployeeAdvance::route('/create'),
            'edit' => Pages\EditEmployeeAdvance::route('/{record}/edit'),
        ];
    }
}
