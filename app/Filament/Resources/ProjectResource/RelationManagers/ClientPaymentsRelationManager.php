<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class ClientPaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'clientPayments';

    protected static ?string $title = 'سندات قبض ودفعات عهدة العميل';

    protected static ?string $modelLabel = 'سند قبض / دفعة';

    protected static ?string $pluralModelLabel = 'دفعات وعهد العميل';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('تفاصيل سند القبض')
                    ->schema([
                        Forms\Components\TextInput::make('payment_reference')
                            ->label('رقم السند المرجعي')
                            ->default(fn () => 'RCP-'.date('Y').'-'.rand(100, 999))
                            ->required(),
                        Forms\Components\TextInput::make('amount')
                            ->label('المبلغ المستلم')
                            ->numeric()
                            ->prefix('ج.م')
                            ->required(),
                        Forms\Components\DatePicker::make('payment_date')
                            ->label('تاريخ الاستلام')
                            ->default(now())
                            ->required(),
                        Forms\Components\Select::make('payment_method')
                            ->label('طريقة الدفع')
                            ->options([
                                'bank_transfer' => 'تحويل بنكي',
                                'cash' => 'نقدي / كاش',
                                'cheque' => 'شيك مصرفي',
                                'online' => 'دفع إلكتروني',
                            ])
                            ->default('bank_transfer')
                            ->required(),
                        Forms\Components\TextInput::make('bank_reference')
                            ->label('الرقم المرجعي للتحويل / رقم الشيك'),
                        Forms\Components\FileUpload::make('receipt_attachment')
                            ->label('صورة إيصال التحويل / السند المالي')
                            ->directory('payments')
                            ->image(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات وسند الصرف')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('payment_reference')
            ->columns([
                Tables\Columns\TextColumn::make('payment_reference')
                    ->label('رقم السند')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('payment_date')
                    ->label('تاريخ الاستلام')
                    ->date('Y-m-d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('المبلغ المستلم')
                    ->money('EGP')
                    ->badge()
                    ->color('success')
                    ->sortable(),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'bank_transfer' => 'تحويل بنكي',
                        'cash' => 'كاش',
                        'cheque' => 'شيك',
                        default => $state,
                    }),
                Tables\Columns\TextColumn::make('bank_reference')
                    ->label('رقم التحويل')
                    ->searchable(),
                Tables\Columns\ImageColumn::make('receipt_attachment')
                    ->label('الإيصال')
                    ->circular(),
            ])
            ->defaultSort('payment_date', 'desc')
            ->headerActions([
                ExportExcelAction::make()->filename(fn () => 'سندات قبض '.$this->getOwnerRecord()->name)->columns(fn () => ExportColumns::clientPayments(false))->totals(['المبلغ']),
                Tables\Actions\CreateAction::make()
                    ->mutateFormDataUsing(function (array $data, RelationManager $livewire): array {
                        $project = $livewire->getOwnerRecord();
                        $data['client_id'] = $project->client_id;
                        $data['contract_id'] = $project->contract_id;
                        $data['received_by'] = auth()->id() ?? 1;

                        return $data;
                    }),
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
}
