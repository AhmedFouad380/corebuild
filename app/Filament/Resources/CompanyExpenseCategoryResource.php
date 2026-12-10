<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CompanyExpenseCategoryResource\Pages;
use App\Models\CompanyExpenseCategory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CompanyExpenseCategoryResource extends Resource
{
    protected static ?string $model = CompanyExpenseCategory::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?string $modelLabel = 'تصنيف مصروف عام';
    protected static ?string $pluralModelLabel = 'تصنيفات المصروفات العامة';
    protected static ?string $navigationGroup = 'مالية الشركة والمصروفات العامة';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات تصنيف المصروف العام')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم التصنيف')
                            ->placeholder('مثال: إيجارات، فواتير كهرباء وإنترنت، تسويق، بوفيه')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('code')
                            ->label('كود التصنيف المختصر')
                            ->placeholder('RENT / UTIL / MKT')
                            ->maxLength(50),
                        Forms\Components\Toggle::make('is_active')
                            ->label('التصنيف مفعّل ونشط')
                            ->default(true),
                        Forms\Components\Textarea::make('description')
                            ->label('وصف التصنيف ونطاق استخدامه')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم التصنيف')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('code')
                    ->label('الكود')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('description')
                    ->label('الوصف')
                    ->limit(50),
                Tables\Columns\TextColumn::make('expenses_count')
                    ->label('عدد المصروفات')
                    ->counts('expenses')
                    ->badge()
                    ->color('info'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('مفعّل')
                    ->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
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
            'index' => Pages\ListCompanyExpenseCategories::route('/'),
            'create' => Pages\CreateCompanyExpenseCategory::route('/create'),
            'edit' => Pages\EditCompanyExpenseCategory::route('/{record}/edit'),
        ];
    }
}
