<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PayrollResource\Pages;
use App\Filament\Resources\PayrollResource\RelationManagers\ItemsRelationManager;
use App\Models\Payroll;
use App\Models\Treasury;
use App\Services\PayrollService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

class PayrollResource extends Resource
{
    protected static ?string $model = Payroll::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $modelLabel = 'مسير رواتب شهر';

    protected static ?string $pluralModelLabel = 'مسيرات الرواتب الشهرية';

    protected static ?string $navigationGroup = 'شؤون الموظفين والرواتب';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        $months = [
            1 => 'يناير (01)',
            2 => 'فبراير (02)',
            3 => 'مارس (03)',
            4 => 'أبريل (04)',
            5 => 'مايو (05)',
            6 => 'يونيو (06)',
            7 => 'يوليو (07)',
            8 => 'أغسطس (08)',
            9 => 'سبتمبر (09)',
            10 => 'أكتوبر (10)',
            11 => 'نوفمبر (11)',
            12 => 'ديسمبر (12)',
        ];

        return $form
            ->schema([
                Forms\Components\Section::make('بيانات فترة مسير الرواتب')
                    ->schema([
                        Forms\Components\TextInput::make('reference_number')
                            ->label('الرقم المرجعي للمسير')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('تلقائي عند الإنشاء (PAY-YYYYMM)'),

                        Forms\Components\Select::make('month')
                            ->label('الشهر')
                            ->options($months)
                            ->default((int) now()->format('m'))
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) use ($months) {
                                $year = $get('year') ?? now()->year;
                                $monthName = $months[$state] ?? $state;
                                $set('title', "كشف رواتب شهر {$monthName} لسنة {$year}");
                            }),

                        Forms\Components\TextInput::make('year')
                            ->label('السنة')
                            ->numeric()
                            ->rule(fn (Forms\Get $get, ?Payroll $record) => Rule::unique('payrolls', 'year')
                                ->where('month', (int) $get('month'))
                                ->whereNull('deleted_at')
                                ->ignore($record?->id))
                            ->validationMessages(['unique' => 'فيه مسير متعمل للشهر ده قبل كده.'])
                            ->default((int) now()->year)
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) use ($months) {
                                $month = $get('month') ?? (int) now()->format('m');
                                $monthName = $months[$month] ?? $month;
                                $set('title', "كشف رواتب شهر {$monthName} لسنة {$state}");
                            }),

                        Forms\Components\TextInput::make('title')
                            ->label('عنوان كشف الرواتب')
                            ->default('كشف رواتب شهر '.($months[(int) now()->format('m')] ?? '').' لسنة '.now()->year)
                            ->required()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة / الحساب المسدد منه')
                            ->relationship('treasury', 'name')
                            ->default(fn () => Treasury::getCompanyMainTreasury()?->id)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('يتم الخصم من خزينة الشركة ورأس المال'),

                        Forms\Components\Select::make('status')
                            ->hiddenOn('create')
                            ->label('حالة المسير')
                            ->options([
                                'draft' => 'مسودة (قيد الإعداد)',
                                'approved' => 'معتمد ومغلق',
                                'paid' => 'تم الصرف لكافة الموظفين',
                                'cancelled' => 'ملغي',
                            ])
                            ->default('draft')
                            // "Paid" is only reachable through the "اعتماد وصرف" action, which settles
                            // installments and posts the payment. Approving needs approve_payroll.
                            ->disableOptionWhen(fn (string $value, ?Payroll $record) => $value !== $record?->status
                                && ($value === 'paid' || ! Payroll::userCanSetStatus($value)))
                            ->required(),

                        Forms\Components\DatePicker::make('payment_date')
                            ->hiddenOn('create')
                            ->label('تاريخ الصرف الفعلي')
                            ->default(now()),
                    ])->columns(3),

                Forms\Components\Section::make('الموظفين ومرتباتهم في الشهر ده')
                    ->description('ده اللي هيتصرف لكل موظف حسب مرتبه، وأقساط السلف المستحقة بتتخصم لوحدها. بعد الإنشاء تقدر تضيف مكافآت أو جزاءات لأي موظف.')
                    ->visibleOn('create')
                    ->schema([
                        Forms\Components\Placeholder::make('preview')
                            ->hiddenLabel()
                            ->content(fn (Forms\Get $get) => view('filament.payroll.preview', [
                                'rows' => app(PayrollService::class)->preview((int) $get('month') ?: (int) now()->month, (int) $get('year') >= 2000 ? (int) $get('year') : (int) now()->year),
                            ])),
                    ]),

                Forms\Components\Section::make('الإجماليات والملخص المالي للمسير')
                    ->hiddenOn('create')
                    ->schema([
                        Forms\Components\TextInput::make('total_basic_salaries')
                            ->label('إجمالي الرواتب الأساسية')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\TextInput::make('total_allowances')
                            ->label('إجمالي البدلات')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\TextInput::make('total_bonuses')
                            ->label('إجمالي الحوافز والمكافآت (+)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\TextInput::make('total_deductions')
                            ->label('إجمالي الاستقطاعات والجزاءات (-)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\TextInput::make('total_advance_deductions')
                            ->label('إجمالي أقساط السلف المخصومة (-)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),

                        Forms\Components\TextInput::make('net_total')
                            ->label('صافي المستحق الإجمالي للشركة (=)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly()
                            ->extraInputAttributes(['style' => 'font-size: 1.25rem; font-weight: bold; color: #16a34a;']),

                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات المسير')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('reference_number')
                    ->label('الرقم المرجعي')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('title')
                    ->label('عنوان المسير')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('عدد الموظفين')
                    ->counts('items')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('total_basic_salaries')
                    ->label('إجمالي الأساسي')
                    ->money('EGP')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('total_allowances')
                    ->label('إجمالي البدلات')
                    ->money('EGP')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('total_advance_deductions')
                    ->label('أقساط السلف')
                    ->money('EGP')
                    ->color('warning')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('net_total')
                    ->label('صافي المسير الإجمالي')
                    ->money('EGP')
                    ->weight('bold')
                    ->color('success')
                    ->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي الرواتب')->money('EGP')),

                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'draft' => 'مسودة',
                        'approved' => 'معتمد',
                        'paid' => 'تم الصرف',
                        'cancelled' => 'ملغي',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'warning',
                        'approved' => 'info',
                        'paid' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('payment_date')
                    ->label('تاريخ الصرف')
                    ->date('Y-m-d')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options([
                        'draft' => 'مسودة',
                        'approved' => 'معتمد',
                        'paid' => 'تم الصرف',
                    ]),
                Tables\Filters\SelectFilter::make('year')
                    ->label('السنة')
                    ->options(fn () => Payroll::distinct()->pluck('year', 'year')->toArray()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                static::printAction(),
                static::recalculateAction(Tables\Actions\Action::class),
                Tables\Actions\Action::make('mark_paid')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('pay_payroll'))
                    ->label('اعتماد وصرف')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (Payroll $record) => $record->status !== 'paid' && $record->items()->count() > 0)
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد صرف رواتب الشهر')
                    ->modalDescription(fn (Payroll $record) => 'هيتصرف '.number_format((float) $record->net_total, 2).' ج.م لعدد '.$record->items()->count().' موظف من الخزينة، وأقساط السلف المخصومة هتتسجل إنها اتسددت.')
                    ->action(function (Payroll $record) {
                        $record->markAsPaid();
                        Notification::make()
                            ->title('تم صرف مسير الرواتب وتسوية أقساط السلف للموظفين بنجاح')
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

    /** Opens the printable payroll sheet (with pay slips and Excel from there). */
    public static function printAction(string $class = Tables\Actions\Action::class)
    {
        return $class::make('print')
            ->label('طباعة الكشف')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->url(fn (Payroll $record) => route('payrolls.print', $record))
            ->openUrlInNewTab();
    }

    /** Adds new employees and recomputes every line from the salaries and due installments. */
    public static function recalculateAction(string $class)
    {
        return $class::make('recalculate')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('generate_payroll'))
            ->label('احسب المرتبات')
            ->icon('heroicon-o-calculator')
            ->color('info')
            ->visible(fn (Payroll $record) => $record->status !== 'paid')
            ->requiresConfirmation()
            ->modalHeading('حساب مرتبات الشهر')
            ->modalDescription('هيضيف أي موظف جديد، ويحسب مرتب كل موظف من المرتب المتحدد له، ويخصم أقساط السلف المستحقة لحد آخر الشهر. المكافآت والجزاءات اللي اتكتبت بتفضل زي ما هي.')
            ->action(function (Payroll $record, $livewire) {
                $record->generateForEmployees();
                $record->refresh();
                if (method_exists($livewire, 'refreshFormData')) {
                    $livewire->refreshFormData(['total_basic_salaries', 'total_allowances', 'total_bonuses', 'total_deductions', 'total_advance_deductions', 'net_total']);
                }
                Notification::make()
                    ->title('اتحسبت المرتبات: '.$record->items()->count().' موظف، الإجمالي '.number_format((float) $record->net_total, 2).' ج.م')
                    ->success()
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrolls::route('/'),
            'create' => Pages\CreatePayroll::route('/create'),
            'edit' => Pages\EditPayroll::route('/{record}/edit'),
        ];
    }
}
