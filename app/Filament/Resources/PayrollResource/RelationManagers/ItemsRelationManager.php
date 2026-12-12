<?php

namespace App\Filament\Resources\PayrollResource\RelationManagers;

use App\Models\Employee;
use App\Models\PayrollItem;
use App\Services\PayrollService;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'مرتبات الموظفين';

    protected static ?string $modelLabel = 'مرتب موظف';

    protected static ?string $pluralModelLabel = 'مرتبات الموظفين';

    public function form(Form $form): Form
    {
        $money = fn (string $name, string $label) => Forms\Components\TextInput::make($name)
            ->label($label)->numeric()->minValue(0)->default(0)->prefix('ج.م')->live(onBlur: true);

        return $form->schema([
            Forms\Components\Section::make('المرتب')
                ->schema([
                    Forms\Components\Placeholder::make('employee_name')->label('الموظف')
                        ->content(fn (?PayrollItem $record) => $record?->employee?->name),
                    $money('basic_salary', 'المرتب الأساسي')->required(),
                    $money('other_allowances', 'البدلات'),
                ])->columns(3),

            Forms\Components\Section::make('إضافات وخصومات الشهر')
                ->schema([
                    $money('bonus_amount', 'مكافأة / إضافي (+)'),
                    Forms\Components\TextInput::make('bonus_reason')->label('سبب المكافأة')->columnSpan(2),
                    $money('penalties_amount', 'غياب وجزاءات (-)'),
                    Forms\Components\TextInput::make('penalties_reason')->label('السبب')->placeholder('غياب يومين')->columnSpan(2),
                    $money('fixed_deductions', 'استقطاعات ثابتة (-)'),
                    Forms\Components\Placeholder::make('advance_info')->label('قسط السلفة (-)')
                        ->content(fn (?PayrollItem $record) => number_format((float) $record?->advance_deduction, 2).' ج.م — بيتحسب لوحده من الأقساط المستحقة')
                        ->columnSpan(2),
                    Forms\Components\Placeholder::make('net_preview')->label('الصافي التقريبي')
                        ->content(fn (Get $get, ?PayrollItem $record) => number_format(max(0,
                            (float) $get('basic_salary') + (float) $get('other_allowances')
                            + (float) $record?->housing_allowance + (float) $record?->transportation_allowance
                            + (float) $get('bonus_amount') - (float) $get('penalties_amount') - (float) $get('fixed_deductions')
                            - (float) $record?->advance_deduction), 2).' ج.م')
                        ->helperText('بعد الحفظ قسط السلفة بيتراجع: لو المرتب مبقاش يكفيه بيتأجل للشهر الجاي.')
                        ->columnSpanFull(),
                ])->columns(3),
        ]);
    }

    public function table(Table $table): Table
    {
        $postponed = fn (PayrollItem $record) => $record->status === 'pending' ? app(PayrollService::class)->postponed($record) : 0.0;

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'payroll']))
            ->headerActions([
                ExportExcelAction::make()
                    ->filename(fn () => $this->getOwnerRecord()->title)
                    ->columns([
                        'الكود' => 'employee.code',
                        'الموظف' => 'employee.name',
                        'الوظيفة' => 'employee.job_title',
                        'الأساسي' => fn (PayrollItem $i) => (float) $i->basic_salary,
                        'البدلات' => fn (PayrollItem $i) => $i->allowancesTotal(),
                        'مكافآت' => fn (PayrollItem $i) => (float) $i->bonus_amount,
                        'استقطاعات وجزاءات' => fn (PayrollItem $i) => (float) $i->fixed_deductions + (float) $i->penalties_amount,
                        'قسط سلفة' => fn (PayrollItem $i) => (float) $i->advance_deduction,
                        'الصافي' => fn (PayrollItem $i) => (float) $i->net_salary,
                        'طريقة القبض' => fn (PayrollItem $i) => Employee::PAYMENT_METHODS[$i->employee?->payment_method] ?? null,
                        'الحساب' => 'employee.account_number',
                    ])
                    ->totals(['الأساسي', 'البدلات', 'مكافآت', 'استقطاعات وجزاءات', 'قسط سلفة', 'الصافي']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')->label('الموظف')->weight('bold')->searchable()
                    ->description(fn (PayrollItem $record) => $record->employee?->job_title),
                Tables\Columns\TextColumn::make('basic_salary')->label('الأساسي')->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('')->money('EGP')),
                Tables\Columns\TextColumn::make('allowances')->label('البدلات')
                    ->state(fn (PayrollItem $record) => $record->allowancesTotal())->money('EGP'),
                Tables\Columns\TextColumn::make('bonus_amount')->label('مكافآت (+)')->money('EGP')->color('success')
                    ->tooltip(fn (PayrollItem $record) => $record->bonus_reason),
                Tables\Columns\TextColumn::make('deductions')->label('خصومات (-)')
                    ->state(fn (PayrollItem $record) => (float) $record->fixed_deductions + (float) $record->penalties_amount)->money('EGP')->color('danger')
                    ->tooltip(fn (PayrollItem $record) => $record->penalties_reason),
                Tables\Columns\TextColumn::make('advance_deduction')->label('قسط سلفة (-)')->money('EGP')->color('warning')
                    ->description(fn (PayrollItem $record) => ($p = $postponed($record)) > 0 ? 'اتأجل '.number_format($p, 0).' للشهر الجاي' : null)
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('')->money('EGP')),
                Tables\Columns\TextColumn::make('net_salary')->label('الصافي')->money('EGP')->weight('bold')->color('success')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('إجمالي اللي هيتصرف')->money('EGP')),
                Tables\Columns\TextColumn::make('employee.payment_method')->label('القبض')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => Employee::PAYMENT_METHODS[$state] ?? $state)->toggleable(),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'paid' ? 'اتصرف' : 'لسه')
                    ->color(fn ($state) => $state === 'paid' ? 'success' : 'warning'),
            ])
            ->defaultSort('id')
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('تعديل')
                    ->modalHeading(fn (PayrollItem $record) => 'مرتب '.$record->employee?->name)
                    ->after(function (PayrollItem $record) {
                        app(PayrollService::class)->syncItem($record->fresh());
                        $this->getOwnerRecord()->recalculateTotals();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('شيله من المسير')
                    ->after(fn () => $this->getOwnerRecord()->recalculateTotals()),
            ]);
    }
}
