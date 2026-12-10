<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $modelLabel = 'مورد';
    protected static ?string $pluralModelLabel = 'الموردين';
    protected static ?string $navigationGroup = 'الخامات والتوريد';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات المورد')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم المورد / المحل')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('contact_person')
                            ->label('المسؤول')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->label('الموبايل')
                            ->tel()
                            ->maxLength(30),
                        Forms\Components\TextInput::make('tax_number')
                            ->label('الرقم الضريبي')
                            ->maxLength(50),
                        Forms\Components\Select::make('rating')
                            ->label('التقييم')
                            ->options(static::ratingOptions()),
                        Forms\Components\Toggle::make('is_active')
                            ->label('نشط')
                            ->default(true)
                            ->inline(false),
                        Forms\Components\Textarea::make('address')
                            ->label('العنوان')
                            ->rows(2)
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('المورد')
                    ->description(fn (Supplier $record) => $record->contact_person)
                    ->searchable(['name', 'contact_person', 'phone'])
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('phone')
                    ->label('الموبايل')
                    ->copyable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('material_prices_count')
                    ->label('أسعار مسجلة')
                    ->counts('materialPrices')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('rating')
                    ->label('التقييم')
                    ->formatStateUsing(fn (?int $state) => $state ? str_repeat('★', $state) : null)
                    ->color('warning')
                    ->placeholder('—'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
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

    /**
     * @return array<int, string>
     */
    public static function ratingOptions(): array
    {
        return [
            5 => '★★★★★ ممتاز',
            4 => '★★★★ جيد جداً',
            3 => '★★★ جيد',
            2 => '★★ مقبول',
            1 => '★ ضعيف',
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
