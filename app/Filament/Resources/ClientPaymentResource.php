<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientPaymentResource\Pages;
use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\Treasury;
use App\Support\Excel\ExportColumns;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientPaymentResource extends Resource
{
    protected static ?string $model = ClientPayment::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $modelLabel = 'سند قبض / دفعة عهدة';

    protected static ?string $pluralModelLabel = 'سندات قبض ودفعات العملاء';

    protected static ?string $navigationGroup = 'الإدارة المالية والمصروفات';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('معلومات سند القبض')
                    ->schema([
                        Forms\Components\Select::make('project_id')
                            ->label('المشروع')
                            ->relationship('project', 'name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                if ($project = Project::find($state)) {
                                    $set('client_id', $project->client_id);
                                    $set('contract_id', $project->contract_id);
                                }
                            }),
                        Forms\Components\Select::make('client_id')
                            ->label('العميل')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\Select::make('treasury_id')
                            ->label('الخزينة المودع بها المبلغ')
                            ->relationship('treasury', 'name')
                            ->default(fn () => Treasury::getClientCustodyTreasury()?->id)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('يتم توجيه الدفعة لخزينة عهد المشاريع'),
                        Forms\Components\TextInput::make('payment_reference')
                            ->label('رقم السند المرجعي')
                            ->default(fn () => 'RCP-'.date('Y').'-'.rand(100, 999))
                            ->required()
                            ->unique(ignoreRecord: true),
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

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportExcelAction::make()->filename('سندات قبض العهدة')->columns(fn () => ExportColumns::clientPayments())->totals(['المبلغ']),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('payment_reference')
                    ->label('رقم السند')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('payment_date')
                    ->label('تاريخ الاستلام')
                    ->date('Y-m-d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('العميل')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('treasury.name')
                    ->label('الخزينة المودع بها')
                    ->badge()
                    ->color('primary')
                    ->toggleable(),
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
                Tables\Columns\ImageColumn::make('receipt_attachment')
                    ->label('الإيصال')
                    ->circular(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('project_id')
                    ->label('المشروع')
                    ->relationship('project', 'name', fn (Builder $query) => $query->visibleTo(auth()->user()))
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('العميل')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options([
                        'bank_transfer' => 'تحويل بنكي',
                        'cash' => 'نقدي / كاش',
                        'cheque' => 'شيك مصرفي',
                        'online' => 'دفع إلكتروني',
                    ]),
                Tables\Filters\Filter::make('payment_date')
                    ->label('تاريخ الاستلام')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('payment_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('payment_date', '<=', $date));
                    }),
            ], layout: Tables\Enums\FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    // Supervisors and workers only see payments of their own projects (Project::scopeVisibleTo).
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClientPayments::route('/'),
            'create' => Pages\CreateClientPayment::route('/create'),
            'edit' => Pages\EditClientPayment::route('/{record}/edit'),
        ];
    }
}
