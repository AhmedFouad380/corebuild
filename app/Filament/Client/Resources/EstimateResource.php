<?php

namespace App\Filament\Client\Resources;

use App\Enums\EstimateStatus;
use App\Filament\Client\Resources\EstimateResource\Pages;
use App\Models\Estimate;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Estimates sent to the client: read them, print them, approve or ask for changes.
 */
class EstimateResource extends Resource
{
    protected static ?string $model = Estimate::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $modelLabel = 'مقايسة';

    protected static ?string $pluralModelLabel = 'المقايسات';

    protected static ?string $navigationLabel = 'المقايسات';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    /**
     * Only the client's own projects, and only versions that were sent to them.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('status', EstimateStatus::clientVisible())
            ->whereHas('project.client', fn (Builder $client) => $client->where('user_id', auth()->id()));
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = static::getEloquentQuery()->where('status', EstimateStatus::Sent)->count();

        return $waiting ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'مستنية موافقتك';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('project:id,name'))
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('رقم المقايسة')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع'),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (EstimateStatus $state) => $state === EstimateStatus::Sent ? 'مستنية موافقتك' : $state->getLabel()),
                Tables\Columns\TextColumn::make('grand_total')
                    ->label('الإجمالي المتوقع')
                    ->money('EGP')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('sent_at')
                    ->label('وصلتك')
                    ->date('Y-m-d'),
                Tables\Columns\TextColumn::make('valid_until')
                    ->label('سارية حتى')
                    ->date('Y-m-d')
                    ->placeholder('—'),
            ])
            ->defaultSort('sent_at', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make()->label('عرض'),
            ])
            ->emptyStateHeading('مفيش مقايسات لسه');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                ViewEntry::make('document')
                    ->hiddenLabel()
                    ->view('filament.estimates.preview-entry')
                    ->columnSpanFull(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEstimates::route('/'),
            'view' => Pages\ViewEstimate::route('/{record}'),
        ];
    }
}
