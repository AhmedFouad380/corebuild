<?php

namespace App\Filament\Resources\MaterialResource\RelationManagers;

use App\Enums\MaterialPriceSource;
use App\Filament\Resources\MaterialResource;
use App\Models\MaterialPrice;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Price history of a material. Append-only: prices are recorded or (manual ones) deleted,
 * never edited.
 */
class PricesRelationManager extends RelationManager
{
    protected static string $relationship = 'prices';

    protected static ?string $title = 'سجل الأسعار';

    protected static ?string $modelLabel = 'سعر';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('recorded_at')
                    ->label('التاريخ')
                    ->dateTime('Y-m-d')
                    ->description(fn (MaterialPrice $record) => $record->recorded_at->diffForHumans())
                    ->sortable(),
                Tables\Columns\TextColumn::make('unit_price')
                    ->label('سعر الوحدة')
                    ->money('EGP')
                    ->weight('bold')
                    ->sortable(),
                Tables\Columns\TextColumn::make('source')
                    ->label('المصدر')
                    ->badge(),
                Tables\Columns\TextColumn::make('supplier_name')
                    ->label('المورد')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('recorder.name')
                    ->label('سجّله')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('recorded_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('source')
                    ->label('المصدر')
                    ->options(MaterialPriceSource::class),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('تسجيل سعر')
                    ->form(MaterialResource::priceFormSchema()),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
