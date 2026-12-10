<?php

namespace App\Filament\Client\Resources\ProjectResource\RelationManagers;

use App\Models\ProjectExpense;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Approved expenses billed to the client. Drafts, pending and rejected expenses are internal.
 */
class ExpensesRelationManager extends RelationManager
{
    protected static string $relationship = 'expenses';

    protected static ?string $title = 'المصروفات والفواتير';

    protected static ?string $modelLabel = 'مصروف';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')->with('category'))
            ->defaultSort('expense_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('expense_date')->label('التاريخ')->date('Y-m-d')->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('البيان')
                    ->description(fn (ProjectExpense $record) => $record->category?->name)
                    ->searchable()
                    ->wrap(),
                Tables\Columns\TextColumn::make('vendor_name')->label('المورد / الفني')->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->label('قيمة الفاتورة')->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('management_fee_amount')->label('أتعاب الإشراف')->money('EGP')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('total_amount_billed')->label('الإجمالي عليك')->money('EGP')->weight('bold')
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->money('EGP')),
                Tables\Columns\TextColumn::make('invoice_receipt_file')
                    ->label('الفاتورة')
                    ->formatStateUsing(fn ($state) => $state ? 'عرض' : null)
                    ->url(fn (ProjectExpense $record) => $record->invoice_receipt_file
                        ? Storage::disk('public')->url($record->invoice_receipt_file)
                        : null, shouldOpenInNewTab: true)
                    ->color('primary')
                    ->placeholder('—'),
            ])
            ->emptyStateHeading('لا توجد مصروفات معتمدة بعد');
    }
}
