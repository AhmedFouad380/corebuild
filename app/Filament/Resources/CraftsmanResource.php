<?php

namespace App\Filament\Resources;

use App\Enums\CraftsmanRateType;
use App\Enums\CraftsmanTrade;
use App\Filament\Resources\CraftsmanResource\Pages;
use App\Filament\Resources\CraftsmanResource\RelationManagers;
use App\Models\Craftsman;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CraftsmanResource extends Resource
{
    protected static ?string $model = Craftsman::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $modelLabel = 'صنايعي';

    protected static ?string $pluralModelLabel = 'الصنايعية ومقاولي الباطن';

    protected static ?string $navigationGroup = 'الخامات والتوريد';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات الصنايعي')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('الاسم')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('trade')
                            ->label('الحرفة')
                            ->options(CraftsmanTrade::class)
                            ->required()
                            ->searchable()
                            ->native(false),
                        Forms\Components\TextInput::make('phone')
                            ->label('الموبايل')
                            ->tel()
                            ->maxLength(30),
                        Forms\Components\TextInput::make('national_id')
                            ->label('الرقم القومي')
                            ->maxLength(20),
                        Forms\Components\Select::make('rating')
                            ->label('التقييم')
                            ->options(SupplierResource::ratingOptions()),
                        Forms\Components\Toggle::make('is_active')
                            ->label('نشط')
                            ->default(true)
                            ->inline(false),
                    ])->columns(3),

                Forms\Components\Section::make('المصنعية')
                    ->description('السعر الافتراضي، ويمكن الاتفاق على سعر مختلف في كل بند')
                    ->schema([
                        Forms\Components\Select::make('rate_type')
                            ->label('طريقة الحساب')
                            ->options(CraftsmanRateType::class)
                            ->default(CraftsmanRateType::PerUnit)
                            ->required()
                            ->live()
                            ->native(false),
                        Forms\Components\TextInput::make('default_rate')
                            ->label('المصنعية الافتراضية')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix(function (Get $get): string {
                                $type = $get('rate_type');
                                $type = $type instanceof CraftsmanRateType ? $type : CraftsmanRateType::tryFrom((string) $type);

                                return $type?->rateSuffix() ?? 'ج.م';
                            }),
                    ])->columns(2),

                Forms\Components\Section::make('حساب على السيستم (اختياري)')
                    ->description('لو الصنايعي هيدخل السيستم يسجل إنجاز بنوده، اربطه بحسابه')
                    ->schema([
                        Forms\Components\Select::make('user_id')
                            ->label('حساب المستخدم')
                            ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->unique(ignoreRecord: true),
                    ])
                    ->collapsible(),

                Forms\Components\Textarea::make('notes')
                    ->label('ملاحظات')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable(['name', 'phone'])
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('trade')
                    ->label('الحرفة')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('phone')
                    ->label('الموبايل')
                    ->copyable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('default_rate')
                    ->label('المصنعية')
                    ->formatStateUsing(fn (Craftsman $record) => number_format((float) $record->default_rate, 2).' '.$record->rate_type?->rateSuffix())
                    ->sortable(),
                Tables\Columns\TextColumn::make('rating')
                    ->label('التقييم')
                    ->formatStateUsing(fn (?int $state) => $state ? str_repeat('★', $state) : null)
                    ->color('warning')
                    ->placeholder('—'),
                Tables\Columns\IconColumn::make('user_id')
                    ->label('له حساب')
                    ->boolean()
                    ->state(fn (Craftsman $record) => $record->user_id !== null)
                    ->toggleable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('trade')
                    ->label('الحرفة')
                    ->options(CraftsmanTrade::class),
                Tables\Filters\TernaryFilter::make('is_active')->label('نشط'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\AssignmentsRelationManager::class,
            RelationManagers\PaymentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCraftsmen::route('/'),
            'create' => Pages\CreateCraftsman::route('/create'),
            'edit' => Pages\EditCraftsman::route('/{record}/edit'),
        ];
    }
}
