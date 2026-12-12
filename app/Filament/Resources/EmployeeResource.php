<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmployeeResource\Pages;
use App\Filament\Resources\EmployeeResource\RelationManagers;
use App\Models\Employee;
use App\Models\User;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $modelLabel = 'موظف';

    protected static ?string $pluralModelLabel = 'الموظفين';

    protected static ?string $navigationGroup = 'شؤون الموظفين والرواتب';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        $money = fn (string $name, string $label) => Forms\Components\TextInput::make($name)
            ->label($label)->numeric()->minValue(0)->default(0)->prefix('ج.م')->live(onBlur: true);

        return $form->schema([
            Forms\Components\Section::make('بيانات الموظف')
                ->schema([
                    Forms\Components\TextInput::make('name')->label('الاسم')->required()->maxLength(255),
                    Forms\Components\TextInput::make('code')->label('الكود')->disabled()->dehydrated(false)->placeholder('بيتعمل لوحده (EMP-0001)'),
                    Forms\Components\TextInput::make('job_title')->label('الوظيفة')->placeholder('مهندس موقع، محاسب، سواق…'),
                    Forms\Components\TextInput::make('department')->label('القسم'),
                    Forms\Components\TextInput::make('phone')->label('الموبايل')->tel(),
                    Forms\Components\TextInput::make('national_id')->label('الرقم القومي')->maxLength(20),
                    Forms\Components\DatePicker::make('hire_date')->label('تاريخ التعيين'),
                    Forms\Components\DatePicker::make('end_date')->label('تاريخ ترك الشغل')->helperText('من الشهر اللي بعده مش هيدخل في المسير.'),
                    Forms\Components\Toggle::make('is_active')->label('بيتصرفله مرتب')->default(true)->inline(false),
                ])->columns(3),

            Forms\Components\Section::make('المرتب الشهري')
                ->description('المسير بيحسب كل موظف من الأرقام دي، وبيخصم أقساط السلف المستحقة لوحده.')
                ->schema([
                    $money('basic_salary', 'المرتب الأساسي')->required(),
                    $money('allowances', 'البدلات (انتقال، سكن، …)'),
                    $money('fixed_deductions', 'استقطاعات ثابتة (تأمينات، ضرايب)'),
                    Forms\Components\Placeholder::make('net_preview')
                        ->label('صافي الشهر قبل السلف')
                        ->content(fn (Get $get) => number_format(max(0, (float) $get('basic_salary') + (float) $get('allowances') - (float) $get('fixed_deductions')), 2).' ج.م'),
                ])->columns(4),

            Forms\Components\Section::make('طريقة القبض')
                ->schema([
                    Forms\Components\Select::make('payment_method')->label('بيقبض إزاي')->options(Employee::PAYMENT_METHODS)->default('cash')->required()->live(),
                    Forms\Components\TextInput::make('bank_name')->label('البنك / المحفظة')->visible(fn (Get $get) => $get('payment_method') !== 'cash'),
                    Forms\Components\TextInput::make('account_number')->label('رقم الحساب / المحفظة')->visible(fn (Get $get) => $get('payment_method') !== 'cash'),
                ])->columns(3),

            Forms\Components\Section::make('ربط بحساب على السيستم (اختياري)')
                ->description('لو الموظف ده بيدخل السيستم كمان، اربطه بحسابه. أغلب الموظفين مش محتاجين حساب.')
                ->schema([
                    Forms\Components\Select::make('user_id')
                        ->label('الحساب')
                        ->options(fn (?Employee $record) => User::query()
                            ->whereDoesntHave('roles', fn (Builder $q) => $q->where('name', 'client'))
                            ->where(fn (Builder $q) => $q->whereDoesntHave('employee')->when($record?->user_id, fn ($q, $id) => $q->orWhere('id', $id)))
                            ->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->unique(ignoreRecord: true),
                    Forms\Components\Textarea::make('notes')->label('ملاحظات')->rows(2),
                ])->columns(2)->collapsible()->collapsed(fn (?Employee $record) => ! $record?->user_id && ! $record?->notes),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum(['advances as advances_balance' => fn (Builder $q) => $q->where('status', 'disbursed')], 'remaining_amount'))
            ->headerActions([
                ExportExcelAction::make()->filename('الموظفين')->columns([
                    'الكود' => 'code',
                    'الاسم' => 'name',
                    'الوظيفة' => 'job_title',
                    'القسم' => 'department',
                    'الموبايل' => 'phone',
                    'تاريخ التعيين' => 'hire_date',
                    'المرتب الأساسي' => fn (Employee $e) => (float) $e->basic_salary,
                    'البدلات' => fn (Employee $e) => (float) $e->allowances,
                    'استقطاعات ثابتة' => fn (Employee $e) => (float) $e->fixed_deductions,
                    'صافي الشهر' => fn (Employee $e) => $e->fixedNetSalary(),
                    'باقي السلف' => fn (Employee $e) => (float) $e->advances_balance,
                    'طريقة القبض' => fn (Employee $e) => Employee::PAYMENT_METHODS[$e->payment_method] ?? $e->payment_method,
                    'الحالة' => fn (Employee $e) => $e->is_active ? 'شغال' : 'موقوف',
                ])->totals(['المرتب الأساسي', 'البدلات', 'استقطاعات ثابتة', 'صافي الشهر', 'باقي السلف']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('الكود')->badge()->color('gray')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->label('الاسم')->weight('bold')->searchable()->sortable()
                    ->description(fn (Employee $e) => collect([$e->job_title, $e->department])->filter()->join(' · ') ?: null),
                Tables\Columns\TextColumn::make('basic_salary')->label('الأساسي')->money('EGP')->sortable(),
                Tables\Columns\TextColumn::make('allowances')->label('البدلات')->money('EGP')->toggleable(),
                Tables\Columns\TextColumn::make('net_monthly')->label('صافي الشهر')
                    ->state(fn (Employee $e) => $e->fixedNetSalary())->money('EGP')->weight('bold')->color('success'),
                Tables\Columns\TextColumn::make('advances_balance')->label('باقي السلف')
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? number_format((float) $state, 2).' ج.م' : '—')
                    ->color(fn ($state) => (float) $state > 0 ? 'warning' : 'gray'),
                Tables\Columns\TextColumn::make('payment_method')->label('القبض')
                    ->formatStateUsing(fn ($state) => Employee::PAYMENT_METHODS[$state] ?? $state)->badge()->color('gray')->toggleable(),
                Tables\Columns\IconColumn::make('is_active')->label('شغال')->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('الحالة')->trueLabel('شغالين')->falseLabel('موقوفين')->default(true),
                Tables\Filters\SelectFilter::make('department')->label('القسم')
                    ->options(fn () => Employee::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department', 'department')->all()),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->hidden(fn (Employee $e) => $e->advances()->exists() || $e->payrollItems()->exists())
                    ->modalDescription('لو الموظف ساب الشغل، الأفضل تحدد "تاريخ ترك الشغل" عشان سجله يفضل موجود.'),
                Tables\Actions\RestoreAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\AdvancesRelationManager::class,
            RelationManagers\PayrollItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
