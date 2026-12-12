<?php

namespace App\Filament\Resources\CraftsmanResource\RelationManagers;

use App\Models\CraftsmanAssignment;
use App\Models\CraftsmanPayment;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The craftsman's statement on every project: agreed, paid, and what is still owed to him. */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'كشف حسابه';

    protected static ?string $icon = 'heroicon-o-wallet';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return (bool) $user?->can('view_craftsman_assignments') && $user->canSeeProjectFinancials();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user())->with(['project', 'assignment']))
            ->heading(fn () => $this->summary())
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'كشف حساب '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::craftsmanPayments(true, false))->totals(['المستحق', 'اتصرف فعلاً']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->weight('bold')
                    ->description(fn (CraftsmanPayment $record) => $record->assignment?->scope),
                Tables\Columns\TextColumn::make('title')->label('الدفعة'),
                Tables\Columns\TextColumn::make('due_date')->label('الميعاد')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('due_amount')->label('المستحق')->money('EGP'),
                Tables\Columns\TextColumn::make('paid_amount')->label('اتصرف')->money('EGP')->placeholder('—')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('EGP')->label('اتصرف')),
                Tables\Columns\TextColumn::make('paid_at')->label('يوم')->date('d/m/Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => CraftsmanPayment::STATUSES[$state][0] ?? $state)
                    ->color(fn (string $state) => CraftsmanPayment::STATUSES[$state][1] ?? 'gray'),
            ])
            ->defaultSort('due_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('project_id')->label('المشروع')->relationship('project', 'name'),
                Tables\Filters\SelectFilter::make('status')->label('الحالة')
                    ->options(collect(CraftsmanPayment::STATUSES)->map(fn ($s) => $s[0])->all()),
            ])
            ->emptyStateHeading('مفيش دفعات للصنايعي ده لسه');
    }

    /** Agreed on all his bookings, paid, and what is left to him. */
    private function summary(): string
    {
        $assignments = CraftsmanAssignment::query()
            ->visibleTo(auth()->user())
            ->where('craftsman_id', $this->getOwnerRecord()->getKey())
            ->where('status', '!=', 'cancelled')
            ->where('agreed_amount', '>', 0)
            ->get();

        $agreed = $assignments->sum(fn (CraftsmanAssignment $a) => $a->contractTotal());
        $paid = (float) $this->getOwnerRecord()->payments()->visibleTo(auth()->user())->where('status', CraftsmanPayment::PAID)->sum('paid_amount');

        return 'المتفق عليه '.number_format($agreed, 0).' · اتصرف '.number_format($paid, 0).' · الباقي له '.number_format($agreed - $paid, 0).' ج.م';
    }
}
