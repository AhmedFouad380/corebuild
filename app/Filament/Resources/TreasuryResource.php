<?php

namespace App\Filament\Resources;

use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryType;
use App\Filament\Resources\TreasuryResource\Pages;
use App\Filament\Resources\TreasuryResource\RelationManagers\TransactionsRelationManager;
use App\Models\Project;
use App\Models\Treasury;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class TreasuryResource extends Resource
{
    protected static ?string $model = Treasury::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $modelLabel = 'خزينة / حساب بنكي';
    protected static ?string $pluralModelLabel = 'الخزائن ورأس المال والسيولة';
    protected static ?string $navigationGroup = 'مالية الشركة والمصروفات العامة';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات الخزينة والحساب المالي')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم الخزينة / الحساب')
                            ->placeholder('مثال: خزينة الشركة ورأس المال، خزينة عهد المشاريع، حساب بنك CIB')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('code')
                            ->label('كود الخزينة المختصر')
                            ->placeholder('TR-MAIN / TR-CUSTODY')
                            ->maxLength(50),

                        Forms\Components\Select::make('purpose')
                            ->label('غرض ونطاق الخزينة')
                            ->options(TreasuryPurpose::class)
                            ->default(TreasuryPurpose::CompanyMain)
                            ->required()
                            ->helperText('خزينة عهد المشاريع تستقبل دفعات العملاء وفواتيرهم، وخزينة الشركة لأرباحك ورأس مالك ومصروفاتك.'),

                        Forms\Components\Select::make('type')
                            ->label('نوع الحساب')
                            ->options(TreasuryType::class)
                            ->default(TreasuryType::CashSafe)
                            ->required(),

                        Forms\Components\TextInput::make('currency')
                            ->label('العملة')
                            ->default('EGP')
                            ->required(),

                        Forms\Components\Toggle::make('is_primary')
                            ->label('الخزينة الرئيسية الافتراضية')
                            ->default(false),

                        Forms\Components\Toggle::make('is_active')
                            ->label('الخزينة نشطة ومفعلة')
                            ->default(true),
                    ])->columns(3),

                Forms\Components\Section::make('الأرصدة ورأس المال المبدئي')
                    ->schema([
                        Forms\Components\TextInput::make('opening_balance')
                            ->label('الرصيد الافتتاحي / رأس المال التأسيسي')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->minValue(0)
                            // Posted once at creation; after that the balance only moves through transactions.
                            ->disabled(fn (string $operation) => $operation === 'edit')
                            ->required(),

                        Forms\Components\TextInput::make('current_balance')
                            ->label('الرصيد الحالي المتاح اللحظي')
                            ->numeric()
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(false)
                            ->extraInputAttributes(['style' => 'font-size: 1.25rem; font-weight: bold; color: #16a34a;']),
                    ])->columns(2),

                Forms\Components\Section::make('بيانات الحساب البنكي / المحفظة (اختياري)')
                    ->schema([
                        Forms\Components\TextInput::make('bank_name')->label('اسم البنك'),
                        Forms\Components\TextInput::make('account_number')->label('رقم الحساب البنكي'),
                        Forms\Components\TextInput::make('iban')->label('رقم الآيبان IBAN'),
                        Forms\Components\Textarea::make('notes')->label('ملاحظات إضافية')->columnSpanFull(),
                    ])->columns(3)
                    ->collapsible()
                    ->collapsed(fn ($record) => $record?->type === TreasuryType::CashSafe),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم الخزينة / الحساب')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('purpose')
                    ->label('الغرض والنطاق')
                    ->badge(),

                Tables\Columns\TextColumn::make('type')
                    ->label('النوع')
                    ->badge(),

                Tables\Columns\TextColumn::make('current_balance')
                    ->label('الرصيد المتاح اللحظي')
                    ->money('EGP')
                    ->sortable()
                    ->weight('bold')
                    ->color(fn ($state) => $state >= 0 ? 'success' : 'danger')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي السيولة النقدية')->money('EGP')),

                Tables\Columns\IconColumn::make('is_primary')
                    ->label('الرئيسية')
                    ->boolean(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('نشطة')
                    ->boolean(),
            ])
            ->actions([
                // 1. إيداع رأس مال / تمويل
                Tables\Actions\Action::make('deposit_capital')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('deposit_capital'))
                    ->label('إيداع رأس مال')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->form([
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ المراد إيداعه')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required(),
                        Forms\Components\TextInput::make('title')
                            ->label('بيان الإيداع')
                            ->default('إيداع رأس مال / تمويل من المالك')
                            ->required(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات / مصدر التمويل'),
                        Forms\Components\FileUpload::make('receipt')
                            ->label('مرفق إيصال الإيداع / التحويل')
                            ->directory('treasury_receipts'),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        $record->depositCapital(
                            amount: (float) $data['amount'],
                            title: $data['title'],
                            notes: $data['notes'] ?? null,
                            receipt: $data['receipt'] ?? null
                        );

                        Notification::make()
                            ->title('تم تسجيل إيداع رأس المال بنجاح وتحديث رصيد الخزينة')
                            ->success()
                            ->send();
                    }),

                // 2. تحويل أرباح من عهدة مشروع إلى خزينة الشركة
                Tables\Actions\Action::make('transfer_project_profit')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('transfer_treasury'))
                    ->label('تحويل أرباح مشروع')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (Treasury $record) => $record->purpose === TreasuryPurpose::ClientCustody)
                    ->form([
                        Forms\Components\Select::make('project_id')
                            ->label('اختر المشروع')
                            ->options(fn () => Project::all()->mapWithKeys(function ($p) {
                                return [$p->id => "{$p->name} (أرباح قابلة للتحويل: " . number_format($p->transferable_management_fees, 2) . " ج.م)"];
                            }))
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                if ($project = Project::find($state)) {
                                    $set('amount', $project->transferable_management_fees);
                                }
                            }),

                        Forms\Components\TextInput::make('amount')
                            ->label('مبلغ الأرباح المراد تحويله')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required()
                            ->helperText('يتم تحويل الأرباح المستحقة من خزينة عهدة المشروع إلى خزينة الشركة بدون المساس بأموال خامات العميل'),

                        Forms\Components\Select::make('destination_treasury_id')
                            ->label('خزينة الشركة المستلمة للأرباح')
                            ->options(fn () => Treasury::where('purpose', TreasuryPurpose::CompanyMain)->pluck('name', 'id'))
                            ->default(fn () => Treasury::getCompanyMainTreasury()?->id)
                            ->required(),

                        Forms\Components\Textarea::make('reason')
                            ->label('ملاحظات التحويل')
                            ->default('تحويل نسبة أتعاب الإشراف وأرباح المشروع إلى خزينة الشركة'),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        $project = Project::findOrFail($data['project_id']);
                        $destTreasury = Treasury::findOrFail($data['destination_treasury_id']);
                        $amount = (float) $data['amount'];

                        if ($amount > (float) $record->current_balance) {
                            Notification::make()
                                ->title('فشل التحويل: رصيد خزينة العهد غير كافٍ')
                                ->danger()
                                ->send();
                            return;
                        }

                        $record->transferProjectProfits(
                            companyTreasury: $destTreasury,
                            project: $project,
                            amount: $amount,
                            reason: $data['reason']
                        );

                        Notification::make()
                            ->title('تم تحويل أرباح الإشراف إلى خزينة الشركة بنجاح')
                            ->success()
                            ->send();
                    }),

                // 3. مسحوبات المالك من الأرباح
                Tables\Actions\Action::make('withdraw_owner')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('withdraw_capital'))
                    ->label('سحب أرباح للمالك')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('danger')
                    ->visible(fn (Treasury $record) => $record->purpose === TreasuryPurpose::CompanyMain)
                    ->form([
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ المراد سحبه')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required(),
                        Forms\Components\TextInput::make('title')
                            ->label('بيان المسحوبات')
                            ->default('مسحوبات أرباح شخصية للمالك')
                            ->required(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات'),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        $amount = (float) $data['amount'];
                        if ($amount > (float) $record->current_balance) {
                            Notification::make()
                                ->title('تنبيه: الرصيد غير كافٍ في الخزينة')
                                ->danger()
                                ->send();
                            return;
                        }

                        $record->withdrawOwner(
                            amount: $amount,
                            title: $data['title'],
                            notes: $data['notes'] ?? null
                        );

                        Notification::make()
                            ->title('تم تسجيل سحب الأرباح وخصمها من رصيد الخزينة بنجاح')
                            ->success()
                            ->send();
                    }),

                // 4. تحويل بين الخزائن
                Tables\Actions\Action::make('transfer_funds')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('transfer_treasury'))
                    ->label('تحويل إلى خزنة أخرى')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('primary')
                    ->form([
                        Forms\Components\Select::make('destination_treasury_id')
                            ->label('الخزينة المحول إليها')
                            ->options(fn (Treasury $record) => Treasury::where('id', '!=', $record->id)->pluck('name', 'id'))
                            ->required(),
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ المراد تحويله')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required(),
                        Forms\Components\Textarea::make('reason')
                            ->label('سبب التحويل')
                            ->default('تحويل سيولة نقدية بين الحسابات'),
                    ])
                    ->action(function (Treasury $record, array $data) {
                        $amount = (float) $data['amount'];
                        if ($amount > (float) $record->current_balance) {
                            Notification::make()
                                ->title('فشل التحويل: رصيد الخزينة المصدر غير كافٍ')
                                ->danger()
                                ->send();
                            return;
                        }

                        $dest = Treasury::findOrFail($data['destination_treasury_id']);
                        $record->transferTo($dest, $amount, $data['reason']);

                        Notification::make()
                            ->title("تم تحويل المبلغ بنجاح إلى [{$dest->name}]")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTreasuries::route('/'),
            'create' => Pages\CreateTreasury::route('/create'),
            'edit' => Pages\EditTreasury::route('/{record}/edit'),
        ];
    }
}
