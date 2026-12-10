<?php

namespace App\Filament\Resources\EstimateResource\RelationManagers;

use App\Enums\WorkSection;
use App\Filament\Resources\WorkItemResource;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Services\EstimateService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The estimate lines with their risk. Only the risk % can change, and only before sending.
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'البنود والمخاطرة';

    protected static ?string $icon = 'heroicon-o-list-bullet';

    // Risk overrides happen on the view page (the policy and isEditable() still decide).
    public function isReadOnly(): bool
    {
        return false;
    }

    private function estimate(): Estimate
    {
        return $this->getOwnerRecord();
    }

    public function table(Table $table): Table
    {
        $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3), '0'), '.');

        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('materials'))
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('البند')
                    ->weight('bold')
                    ->wrap()
                    ->description(fn (EstimateItem $record) => $record->craftsman_name ? 'الصنايعي: '.$record->craftsman_name : null),
                Tables\Columns\TextColumn::make('quantity')
                    ->label('الكمية')
                    ->formatStateUsing(fn (EstimateItem $record) => $qty($record->quantity).' '.$record->unit?->shortLabel()),
                Tables\Columns\TextColumn::make('cost_total')
                    ->label('التكلفة')
                    ->money('EGP')
                    ->description(fn (EstimateItem $record) => 'خامات '.number_format((float) $record->materials_total, 0).' · مصنعية '.number_format((float) $record->labor_total, 0))
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('')),
                Tables\Columns\TextColumn::make('months_until_start')
                    ->label('يبدأ بعد')
                    ->formatStateUsing(fn ($state) => $qty($state).' شهر')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('risk_percent')
                    ->label('المخاطرة')
                    ->formatStateUsing(fn (EstimateItem $record) => $qty($record->risk_percent).'%')
                    ->badge()
                    ->color(fn (EstimateItem $record) => $record->risk_overridden ? 'info' : 'warning')
                    ->description(fn (EstimateItem $record) => $record->risk_overridden
                        ? 'يدوي (المقترح '.$qty($record->suggested_risk_percent).'%)'
                        : null)
                    ->tooltip(fn (EstimateItem $record) => $record->risk_override_reason),
                Tables\Columns\TextColumn::make('risk_amount')
                    ->label('قيمة الاحتياطي')
                    ->money('EGP')
                    ->color('warning')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('')),
                Tables\Columns\TextColumn::make('fee_amount')
                    ->label('الأتعاب')
                    ->money('EGP')
                    ->toggleable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('')),
                Tables\Columns\TextColumn::make('client_total')
                    ->label(fn () => $this->estimate()->isTransparent() ? 'سعر العميل (التكلفة)' : 'سعر العميل')
                    ->money('EGP')
                    ->weight('bold')
                    ->description(fn (EstimateItem $record) => number_format($record->clientUnitPrice(), 2).' للوحدة')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('')),
            ])
            ->defaultGroup(
                Tables\Grouping\Group::make('section')
                    ->label('الباب')
                    ->getTitleFromRecordUsing(fn (EstimateItem $record) => $record->section?->getLabel() ?? 'بنود أخرى')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw(WorkItemResource::sectionOrderSql().' '.$direction))
                    ->collapsible()
            )
            ->actions([
                Tables\Actions\Action::make('materials')
                    ->label('الخامات')
                    ->icon('heroicon-o-cube')
                    ->color('gray')
                    ->modalHeading(fn (EstimateItem $record) => 'خامات: '.$record->name)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalWidth('5xl')
                    ->modalContent(fn (EstimateItem $record) => view('filament.estimates.item-materials', [
                        'item' => $record->load('materials'),
                    ])),
                Tables\Actions\Action::make('override_risk')
                    ->label('تعديل المخاطرة')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->color('warning')
                    ->visible(fn (EstimateItem $record) => $this->estimate()->isEditable() && auth()->user()?->can('update', $record))
                    ->fillForm(fn (EstimateItem $record) => [
                        'risk_percent' => $record->risk_percent,
                        'reason' => $record->risk_override_reason,
                    ])
                    ->form(fn (EstimateItem $record) => [
                        Forms\Components\TextInput::make('risk_percent')
                            ->label('نسبة المخاطرة على البند')
                            ->helperText('المقترح من السيستم: '.$qty($record->suggested_risk_percent).'% (حسب ميعاد البند وتذبذب أسعار خاماته)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->required(),
                        Forms\Components\TextInput::make('reason')
                            ->label('السبب')
                            ->placeholder('مثال: الخامة متوفرة عندنا في المخزن بسعر ثابت')
                            ->maxLength(255),
                    ])
                    ->action(function (EstimateItem $record, array $data) {
                        app(EstimateService::class)->overrideRisk($record, (float) $data['risk_percent'], $data['reason'] ?? null);

                        Notification::make()->title('اتعدلت المخاطرة واتحسبت الإجماليات')->success()->send();
                    }),
                Tables\Actions\Action::make('reset_risk')
                    ->label('رجوع للمقترح')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (EstimateItem $record) => $record->risk_overridden
                        && $this->estimate()->isEditable()
                        && auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->action(fn (EstimateItem $record) => app(EstimateService::class)->overrideRisk($record, null)),
            ]);
    }
}
