<?php

namespace App\Filament\Resources;

use App\Filament\Forms\ExpenseItemsSection;
use App\Filament\Resources\ProjectExpenseResource\Pages;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectPhase;
use App\Models\Treasury;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectExpenseResource extends Resource
{
    protected static ?string $model = ProjectExpense::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $modelLabel = 'فاتورة / مصروف';

    protected static ?string $pluralModelLabel = 'مصروفات وفواتير المشاريع';

    protected static ?string $navigationGroup = 'الإدارة المالية والمصروفات';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('المشروع وبيانات الفاتورة')
                    ->schema([
                        Forms\Components\Select::make('project_id')
                            ->label('المشروع')
                            ->relationship('project', 'name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                if ($project = Project::find($state)) {
                                    $set('management_fee_rate', $project->management_fee_percentage);
                                }
                            }),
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
                            ->label('المرحلة المرتبطة بالمصروف (اختياري)')
                            ->options(fn (Forms\Get $get) => ProjectPhase::where('project_id', $get('project_id'))->pluck('name', 'id'))
                            ->searchable()
                            ->nullable(),
                        Forms\Components\TextInput::make('title')
                            ->label('بيان المصروف')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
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

                Forms\Components\Section::make('المبالغ ونسبة أتعاب الإشراف')
                    ->schema([
                        Forms\Components\TextInput::make('amount')
                            ->label('قيمة المصروف الفعلي')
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
                            ->default(15.00)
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
                            ->label('الإجمالي المطلوب من العميل')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(),
                        Forms\Components\Select::make('payment_source')
                            ->label('طريقة الصرف')
                            ->options([
                                'client_custody' => 'من عهدة العميل مباشرة',
                                'company_fund' => 'دفعتها الشركة (مطالبة لاحقة)',
                                'supervisor_pocket' => 'من عهدة المشرف الشخصية',
                            ])
                            ->default('client_custody')
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(fn (?string $state, Forms\Set $set) => $set('treasury_id', ProjectExpense::defaultTreasuryIdFor($state))),
                        Forms\Components\Select::make('treasury_id')
                            ->visible(fn (Forms\Get $get) => $get('payment_source') !== 'supervisor_pocket')
                            ->label('الخزينة المنصرف منها المبلغ')
                            ->relationship('treasury', 'name')
                            ->default(fn () => Treasury::getClientCustodyTreasury()?->id)
                            ->searchable()
                            ->preload()
                            ->helperText(function (Forms\Get $get) {
                                if (($projectId = $get('project_id')) && auth()->user()?->canSeeProjectFinancials()) {
                                    $project = Project::find($projectId);
                                    if ($project) {
                                        return 'رصيد عهدة المشروع المتاح: '.number_format($project->client_balance, 2).' ج.م';
                                    }
                                }

                                return 'يتم الخصم من خزينة عهد ومشاريع العملاء';
                            }),
                        Forms\Components\Select::make('status')
                            ->label('حالة الاعتماد')
                            ->options([
                                'draft' => 'مسودة',
                                'pending_review' => 'بانتظار المراجعة',
                                'approved' => 'معتمد',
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

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportExcelAction::make()->filename('مصروفات المشاريع')->columns(fn () => ExportColumns::projectExpenses())->totals(ExportColumns::projectExpenseTotals()),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('expense_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('title')
                    ->label('بيان المصروف')
                    ->searchable()
                    ->limit(25),
                Tables\Columns\TextColumn::make('type.name')
                    ->label('نوع المصروف')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                Tables\Columns\TextColumn::make('category.name')
                    ->label('التصنيف')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('vendor_name')
                    ->label('المورد / الصنايعي')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('items_count')
                    ->label('سطور')
                    ->counts('items')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('amount')
                    ->label('المصروف')
                    ->money('EGP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('treasury.name')
                    ->label('الخزينة المنصرف منها')
                    ->badge()
                    ->color('primary')
                    ->toggleable(isToggledHiddenByDefault: true),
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
                    ->color('danger')
                    ->sortable(),
                Tables\Columns\ImageColumn::make('invoice_receipt_file')
                    ->label('الفاتورة')
                    ->circular(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('project_id')
                    ->label('المشروع')
                    ->relationship('project', 'name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                    ->searchable()
                    ->preload(),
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
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة الاعتماد')
                    ->options([
                        'approved' => 'معتمد',
                        'pending_review' => 'بانتظار المراجعة',
                        'draft' => 'مسودة',
                        'rejected' => 'مرفوض',
                    ]),
                Tables\Filters\SelectFilter::make('payment_source')
                    ->label('طريقة الصرف')
                    ->options([
                        'client_custody' => 'من عهدة العميل مباشرة',
                        'company_fund' => 'دفعتها الشركة (مطالبة لاحقة)',
                        'supervisor_pocket' => 'من عهدة المشرف الشخصية',
                    ]),
                Tables\Filters\Filter::make('expense_date')
                    ->label('تاريخ الصرف')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('expense_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('expense_date', '<=', $date));
                    }),
            ], layout: Tables\Enums\FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    // Supervisors and workers only see expenses of their own projects (Project::scopeVisibleTo).
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjectExpenses::route('/'),
            'create' => Pages\CreateProjectExpense::route('/create'),
            'edit' => Pages\EditProjectExpense::route('/{record}/edit'),
        ];
    }
}
