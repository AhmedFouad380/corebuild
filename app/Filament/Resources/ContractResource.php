<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContractResource\Pages;
use App\Models\Contract;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $modelLabel = 'عقد';
    protected static ?string $pluralModelLabel = 'العقود';
    protected static ?string $navigationGroup = 'العملاء والعقود';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('معلومات العقد والطرفين')
                    ->schema([
                        Forms\Components\Select::make('client_id')
                            ->label('العميل')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\TextInput::make('contract_number')
                            ->label('رقم العقد')
                            ->default(fn () => 'CNT-' . date('Y') . '-' . rand(100, 999))
                            ->required()
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('title')
                            ->label('مسمى / عنوان العقد')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('النموذج المالي والتسعير')
                    ->schema([
                        Forms\Components\Select::make('pricing_model')
                            ->label('نموذج التعاقد والتسعير')
                            ->options([
                                'cost_plus_percent' => 'نسبة إشراف على المصروفات (% Cost-Plus)',
                                'fixed_price' => 'سعر مقطوع / قيمة ثابتة (Fixed Price)',
                                'hybrid' => 'هجين (مصنعية مقطوعة + نسبة على الخامات)',
                            ])
                            ->default('cost_plus_percent')
                            ->required()
                            ->reactive(),
                        Forms\Components\TextInput::make('management_fee_percentage')
                            ->label('نسبة أتعاب الإشراف (%)')
                            ->numeric()
                            ->suffix('%')
                            ->default(15.00)
                            ->visible(fn (Forms\Get $get) => in_array($get('pricing_model'), ['cost_plus_percent', 'hybrid'])),
                        Forms\Components\TextInput::make('total_amount')
                            ->label('إجمالي القيمة المقدرة / المقطوعة')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00),
                        Forms\Components\TextInput::make('initial_deposit')
                            ->label('الدفعة المقدمة / العهدة الافتتاحية')
                            ->numeric()
                            ->prefix('ج.م')
                            ->default(0.00),
                    ])->columns(2),

                Forms\Components\Section::make('المدد الزمنية والاعتماد')
                    ->schema([
                        Forms\Components\DatePicker::make('start_date')
                            ->label('تاريخ بداية العقد'),
                        Forms\Components\DatePicker::make('end_date')
                            ->label('تاريخ نهاية العقد المتوقع'),
                        Forms\Components\Select::make('status')
                            ->label('حالة العقد')
                            ->options([
                                'draft' => 'مسودة',
                                'active' => 'ساري / نشط',
                                'completed' => 'مكتمل',
                                'suspended' => 'معلق',
                                'cancelled' => 'ملغي',
                            ])
                            ->default('active')
                            ->required(),
                        Forms\Components\FileUpload::make('contract_file_path')
                            ->label('نسخة العقد الموقعة (PDF / صورة)')
                            ->directory('contracts')
                            ->acceptedFileTypes(['application/pdf', 'image/*']),
                        Forms\Components\Textarea::make('terms_and_conditions')
                            ->label('الشروط والبنود الخاصة')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('contract_number')
                    ->label('رقم العقد')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('title')
                    ->label('عنوان العقد')
                    ->searchable()
                    ->limit(30),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('العميل')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('pricing_model')
                    ->label('نوع التسعير')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cost_plus_percent' => 'نسبة إشراف',
                        'fixed_price' => 'سعر مقطوع',
                        'hybrid' => 'هجين',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'cost_plus_percent' => 'warning',
                        'fixed_price' => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('management_fee_percentage')
                    ->label('نسبة الإشراف')
                    ->suffix('%')
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('القيمة')
                    ->money('EGP')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'draft' => 'مسودة',
                        'active' => 'نشط',
                        'completed' => 'مكتمل',
                        'suspended' => 'معلق',
                        'cancelled' => 'ملغي',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'gray',
                        'active' => 'success',
                        'completed' => 'info',
                        'suspended' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('العميل')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('pricing_model')
                    ->label('نوع التسعير')
                    ->options([
                        'cost_plus_percent' => 'نسبة إشراف',
                        'fixed_price' => 'سعر مقطوع',
                        'hybrid' => 'هجين',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة العقد')
                    ->options([
                        'draft' => 'مسودة',
                        'active' => 'ساري / نشط',
                        'completed' => 'مكتمل',
                        'suspended' => 'معلق',
                        'cancelled' => 'ملغي',
                    ]),
                Tables\Filters\Filter::make('start_date')
                    ->label('تاريخ بدء العقد')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('start_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('start_date', '<=', $date));
                    }),
                Tables\Filters\Filter::make('end_date')
                    ->label('تاريخ نهاية العقد')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('end_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('end_date', '<=', $date));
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

    // Without view_all_projects, only contracts linked to the user's projects are listed.
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->when(
            $user && ! $user->can('view_all_projects'),
            fn (Builder $query) => $query->whereHas('projects', fn (Builder $projects) => $projects->visibleTo($user)),
        );
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContracts::route('/'),
            'create' => Pages\CreateContract::route('/create'),
            'edit' => Pages\EditContract::route('/{record}/edit'),
        ];
    }
}
