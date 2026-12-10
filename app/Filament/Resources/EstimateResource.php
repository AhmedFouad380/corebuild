<?php

namespace App\Filament\Resources;

use App\Enums\EstimateStatus;
use App\Filament\Resources\EstimateResource\Pages;
use App\Filament\Resources\EstimateResource\RelationManagers\ItemsRelationManager;
use App\Models\Estimate;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Issued estimates across projects. They are created from a project's "المقايسات" tab and are
 * never edited: risk overrides before sending, then send and the client's decision.
 */
class EstimateResource extends Resource
{
    protected static ?string $model = Estimate::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $modelLabel = 'مقايسة';

    protected static ?string $pluralModelLabel = 'المقايسات';

    protected static ?string $navigationGroup = 'إدارة المشاريع والتنفيذ';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationBadge(): ?string
    {
        $waiting = static::getEloquentQuery()->where('status', EstimateStatus::Sent)->count();

        return $waiting ? (string) $waiting : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'بانتظار موافقة العميل';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['project:id,name,project_code', 'client:id,name']))
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('رقم المقايسة')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (Estimate $record) => 'نسخة '.$record->version),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->searchable()
                    ->description(fn (Estimate $record) => $record->client?->name),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
                Tables\Columns\TextColumn::make('pricing_model')
                    ->label('التسعير')
                    ->formatStateUsing(fn (Estimate $record) => $record->pricingModelLabel())
                    ->toggleable(),
                Tables\Columns\TextColumn::make('cost_total')
                    ->label('التكلفة')
                    ->money('EGP')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('risk_total')
                    ->label('الاحتياطي')
                    ->money('EGP')
                    ->color('warning')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('grand_total')
                    ->label('الإجمالي المتوقع')
                    ->money('EGP')
                    ->weight('bold')
                    ->sortable(),
                Tables\Columns\TextColumn::make('issued_at')
                    ->label('صدرت')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('decided_at')
                    ->label('قرار العميل')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('issued_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(EstimateStatus::class),
                Tables\Filters\SelectFilter::make('project_id')
                    ->label('المشروع')
                    ->relationship('project', 'name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('print')
                    ->label('طباعة')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (Estimate $record) => route('estimates.print', $record), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('مفيش مقايسات لسه')
            ->emptyStateDescription('المقايسة بتتصدر من تاب "المقايسات" جوه المشروع بعد ما تضيف البنود وكمياتها.');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('الملخص')
                    ->icon('heroicon-o-calculator')
                    ->schema([
                        Infolists\Components\TextEntry::make('status')
                            ->label('الحالة')
                            ->badge(),
                        Infolists\Components\TextEntry::make('project.name')
                            ->label('المشروع')
                            ->url(fn (Estimate $record) => ProjectResource::getUrl('view', ['record' => $record->project_id])),
                        Infolists\Components\TextEntry::make('pricing_model')
                            ->label('طريقة التسعير')
                            ->formatStateUsing(fn (Estimate $record) => $record->pricingModelLabel()),
                        Infolists\Components\TextEntry::make('valid_until')
                            ->label('سارية حتى')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('materials_total')
                            ->label('الخامات')
                            ->money('EGP'),
                        Infolists\Components\TextEntry::make('labor_total')
                            ->label('المصنعيات')
                            ->money('EGP'),
                        Infolists\Components\TextEntry::make('cost_total')
                            ->label('إجمالي التكلفة')
                            ->money('EGP')
                            ->weight('bold'),
                        Infolists\Components\TextEntry::make('risk_total')
                            ->label('احتياطي تقلب الأسعار')
                            ->money('EGP')
                            ->color('warning')
                            ->helperText(fn (Estimate $record) => (float) $record->cost_total > 0
                                ? number_format((float) $record->risk_total / (float) $record->cost_total * 100, 1).'% من التكلفة'
                                : null),
                        Infolists\Components\TextEntry::make('fee_total')
                            ->label(fn (Estimate $record) => 'الأتعاب ('.rtrim(rtrim(number_format((float) $record->fee_percent, 2), '0'), '.').'% على التكلفة)')
                            ->money('EGP'),
                        Infolists\Components\TextEntry::make('grand_total')
                            ->label('الإجمالي المتوقع')
                            ->money('EGP')
                            ->weight('bold')
                            ->size(Infolists\Components\TextEntry\TextEntrySize::Large)
                            ->color('success'),
                        Infolists\Components\TextEntry::make('stale_prices_count')
                            ->label('أسعار قديمة وقت الإصدار')
                            ->badge()
                            ->color('warning')
                            ->visible(fn (Estimate $record) => $record->stale_prices_count > 0),
                    ])
                    ->columns(4),

                Infolists\Components\Section::make('إعدادات المخاطرة')
                    ->icon('heroicon-o-shield-exclamation')
                    ->schema([
                        Infolists\Components\TextEntry::make('expected_start_date')->label('البداية المتوقعة')->date('d/m/Y'),
                        Infolists\Components\TextEntry::make('duration_months')->label('المدة')->suffix(' شهر'),
                        Infolists\Components\TextEntry::make('material_risk_percent')->label('مخاطرة الخامات الأساسية')->suffix('%'),
                        Infolists\Components\TextEntry::make('monthly_escalation_percent')->label('زيادة شهرية متوقعة')->suffix('%'),
                        Infolists\Components\TextEntry::make('labor_risk_percent')->label('مخاطرة المصنعية')->suffix('%'),
                        Infolists\Components\TextEntry::make('issuer.name')->label('أصدرها')->placeholder('—'),
                        Infolists\Components\TextEntry::make('issued_at')->label('تاريخ الإصدار')->dateTime('d/m/Y H:i'),
                        Infolists\Components\TextEntry::make('sent_at')->label('اتبعتت للعميل')->dateTime('d/m/Y H:i')->placeholder('لسه'),
                    ])
                    ->columns(4)
                    ->collapsible()
                    ->collapsed(),

                Infolists\Components\Section::make('قرار العميل')
                    ->icon('heroicon-o-hand-raised')
                    ->schema([
                        Infolists\Components\TextEntry::make('decided_at')->label('التاريخ')->dateTime('d/m/Y H:i'),
                        Infolists\Components\TextEntry::make('decider.name')->label('بواسطة')->placeholder('—'),
                        Infolists\Components\TextEntry::make('decision_ip')->label('IP')->placeholder('—'),
                        Infolists\Components\TextEntry::make('decision_note')->label('ملاحظة العميل')->placeholder('—')->columnSpanFull(),
                    ])
                    ->columns(3)
                    ->visible(fn (Estimate $record) => $record->decided_at !== null),

                Infolists\Components\Section::make('معاينة زي ما العميل هيشوفها')
                    ->icon('heroicon-o-eye')
                    ->schema([
                        Infolists\Components\ViewEntry::make('preview')
                            ->hiddenLabel()
                            ->view('filament.estimates.preview-entry'),
                    ])
                    ->collapsible()
                    ->collapsed(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function canCreate(): bool
    {
        return false; // issued from the project page
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEstimates::route('/'),
            'view' => Pages\ViewEstimate::route('/{record}'),
        ];
    }
}
