<?php

namespace App\Filament\Client\Resources\ProjectResource\RelationManagers;

use App\Models\ProjectPaymentMilestone;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** The client's view of the stage payments: what is due before which stage, and what is paid. */
class PaymentMilestonesRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentMilestones';

    protected static ?string $title = 'دفعات المراحل';

    protected static ?string $modelLabel = 'دفعة';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('الدفعة')
                    ->weight('bold')
                    ->description(fn (ProjectPaymentMilestone $record) => $record->is_site_visit ? 'مخصومة من رسوم التصميم' : null),
                Tables\Columns\TextColumn::make('subPhase.name')->label('قبل مرحلة')->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->label('المبلغ')->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->getStateUsing(fn (ProjectPaymentMilestone $record) => $record->isPaid() ? 'اتدفعت' : 'مستحقة')
                    ->color(fn (ProjectPaymentMilestone $record) => $record->isPaid() ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('paid_at')->label('تاريخ الدفع')->date('d/m/Y')->placeholder('—'),
            ])
            ->emptyStateHeading('مفيش دفعات مراحل');
    }
}
