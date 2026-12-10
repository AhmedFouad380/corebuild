<?php

namespace App\Filament\Resources\PayrollResource\RelationManagers;

use App\Models\PayrollItem;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';
    protected static ?string $title = 'كشف مفردات رواتب الموظفين';
    protected static ?string $modelLabel = 'مفردات راتب موظف';
    protected static ?string $pluralModelLabel = 'مفردات رواتب الموظفين';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('الموظف والاستحقاقات الأساسية')
                    ->schema([
                        Forms\Components\Select::make('user_id')
                            ->label('الموظف')
                            ->relationship('user', 'name')
                            ->disabled()
                            ->required(),

                        Forms\Components\TextInput::make('basic_salary')
                            ->label('الراتب الأساسي')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('housing_allowance')
                            ->label('بدل سكن')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('transportation_allowance')
                            ->label('بدل انتقال')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('other_allowances')
                            ->label('بدلات أخرى')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('total_gross_salary')
                            ->label('إجمالي الراتب والبدلات')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly(),
                    ])->columns(3),

                Forms\Components\Section::make('المكافآت والخصومات وقسط السلفة')
                    ->schema([
                        Forms\Components\TextInput::make('bonus_amount')
                            ->label('مكافآت وحوافز إضافية (+)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('bonus_reason')
                            ->label('سبب المكافأة / ساعات إضافية')
                            ->placeholder('مكافأة إنجاز مشروع / ساعات عمل إضافية'),

                        Forms\Components\TextInput::make('fixed_deductions')
                            ->label('استقطاعات ثابتة وتأمينات (-)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('penalties_amount')
                            ->label('غياب وجزاءات (-)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('penalties_reason')
                            ->label('سبب الخصم / أيام الغياب')
                            ->placeholder('خصم يومين غياب بدون إذن'),

                        Forms\Components\TextInput::make('advance_deduction')
                            ->label('قسط السلفة المخصوم (-)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00)
                            ->helperText('يتم سحبه تلقائياً من قسط السلفة المستحق لهذا الشهر')
                            ->reactive()
                            ->afterStateUpdated(fn ($state, Forms\Get $get, Forms\Set $set) => static::calculateNet($get, $set)),

                        Forms\Components\TextInput::make('net_salary')
                            ->label('صافي الراتب المستحق للصرف (=)')
                            ->numeric()
                            ->prefix('ج.م')
                            ->readOnly()
                            ->columnSpanFull()
                            ->extraInputAttributes(['style' => 'font-size: 1.25rem; font-weight: bold; color: #16a34a;']),
                    ])->columns(3),
            ]);
    }

    public static function calculateNet(Forms\Get $get, Forms\Set $set): void
    {
        $basic = (float) $get('basic_salary');
        $housing = (float) $get('housing_allowance');
        $transport = (float) $get('transportation_allowance');
        $other = (float) $get('other_allowances');
        $gross = $basic + $housing + $transport + $other;
        $set('total_gross_salary', $gross);

        $bonus = (float) $get('bonus_amount');
        $fixedDed = (float) $get('fixed_deductions');
        $penalties = (float) $get('penalties_amount');
        $advDed = (float) $get('advance_deduction');

        $net = max(0, ($gross + $bonus) - ($fixedDed + $penalties + $advDed));
        $set('net_salary', $net);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('الموظف')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.salaryProfile.job_title')
                    ->label('المسمى الوظيفي')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('basic_salary')
                    ->label('الأساسي')
                    ->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي الأساسي')->money('EGP')),

                Tables\Columns\TextColumn::make('total_gross_salary')
                    ->label('الراتب بالبدلات')
                    ->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي البدلات والأساسي')->money('EGP')),

                Tables\Columns\TextColumn::make('bonus_amount')
                    ->label('المكافآت (+)')
                    ->money('EGP')
                    ->color('success'),

                Tables\Columns\TextColumn::make('penalties_amount')
                    ->label('الخصومات (-)')
                    ->money('EGP')
                    ->color('danger'),

                Tables\Columns\TextColumn::make('advance_deduction')
                    ->label('قسط السلفة (-)')
                    ->money('EGP')
                    ->color('warning')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي أقساط السلف')->money('EGP')),

                Tables\Columns\TextColumn::make('net_salary')
                    ->label('صافي المستحق')
                    ->money('EGP')
                    ->weight('bold')
                    ->color('success')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('صافي كشف الرواتب')->money('EGP')),

                Tables\Columns\TextColumn::make('status')
                    ->label('حالة الصرف')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'paid' => 'تم الصرف',
                        default => 'بانتظار الصرف',
                    })
                    ->color(fn ($state) => match ($state) {
                        'paid' => 'success',
                        default => 'warning',
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->after(function () {
                        $this->getOwnerRecord()->recalculateTotals();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->after(function () {
                        $this->getOwnerRecord()->recalculateTotals();
                    }),
            ]);
    }
}
