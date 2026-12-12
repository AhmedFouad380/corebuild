<?php

namespace App\Filament\Resources;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ClientResource\Pages;
use App\Models\Client;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $modelLabel = 'عميل';

    protected static ?string $pluralModelLabel = 'العملاء';

    protected static ?string $navigationGroup = 'العملاء والعقود';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات العميل الأساسية')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم العميل')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->label('رقم الهاتف')
                            ->tel()
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->label('البريد الإلكتروني')
                            ->email()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('national_id_or_tax')
                            ->label('الرقم القومي / السجل الضريبي')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('city')
                            ->label('المدينة / المحافظة')
                            ->maxLength(255),
                        Forms\Components\Select::make('user_id')
                            ->label('ربط بحساب دخول (بوابة العميل)')
                            ->relationship('user', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Forms\Components\Textarea::make('address')
                            ->label('العنوان التفصيلي')
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات إضافية')
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم العميل')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('phone')
                    ->label('رقم الهاتف')
                    ->searchable()
                    ->icon('heroicon-m-phone'),
                Tables\Columns\TextColumn::make('city')
                    ->label('المدينة')
                    ->searchable(),
                Tables\Columns\TextColumn::make('projects_count')
                    ->label('عدد المشاريع')
                    ->counts('projects')
                    ->badge()
                    ->color('success'),
                Tables\Columns\TextColumn::make('contracts_count')
                    ->label('عدد العقود')
                    ->counts('contracts')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الإضافة')
                    ->dateTime('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('city')
                    ->label('المدينة / المحافظة')
                    ->options(fn () => Client::whereNotNull('city')->distinct()->pluck('city', 'city')),
                Tables\Filters\Filter::make('has_projects')
                    ->label('لديه مشاريع قيد التنفيذ')
                    ->query(fn ($query) => $query->whereHas('projects', fn ($q) => $q->where('status', 'in_progress'))),
                Tables\Filters\Filter::make('created_at')
                    ->label('تاريخ الإضافة')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ], layout: Tables\Enums\FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('statement')
                    ->label('كشف حساب')
                    ->icon('heroicon-o-document-chart-bar')
                    ->color('success')
                    ->visible(fn (): bool => Pages\ClientStatement::canViewStatements())
                    ->url(fn (Client $record) => static::getUrl('statement', ['record' => $record])),
                Tables\Actions\Action::make('portal_access')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('manage_clients'))
                    ->label(fn (Client $record) => $record->user_id ? 'حساب البوابة' : 'إنشاء حساب بوابة')
                    ->icon('heroicon-o-key')
                    ->color('info')
                    ->modalHeading(fn (Client $record) => "حساب دخول بوابة العملاء: {$record->name}")
                    ->modalDescription(fn () => 'يدخل العميل من: '.url('/client').' ويرى مشاريعه فقط بدون أي تعديل.')
                    ->fillForm(fn (Client $record) => ['email' => $record->user?->email ?? $record->email])
                    ->form([
                        Forms\Components\TextInput::make('email')
                            ->label('البريد الإلكتروني للدخول')
                            ->email()
                            ->required()
                            ->unique(table: 'users', column: 'email', ignorable: fn (Client $record) => $record->user),
                        Forms\Components\TextInput::make('password')
                            ->label('كلمة المرور')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (Client $record) => ! $record->user_id)
                            ->helperText(fn (Client $record) => $record->user_id ? 'اتركها فارغة للإبقاء على كلمة المرور الحالية.' : null),
                    ])
                    ->action(function (Client $record, array $data) {
                        $user = $record->user;

                        // A staff account must never be turned into a client login.
                        if ($user && $user->roles()->where('name', '!=', 'client')->exists()) {
                            throw new BusinessRuleException('هذا العميل مربوط بحساب موظف. اربطه بحساب آخر من شاشة تعديل العميل.');
                        }

                        $user ??= new User(['name' => $record->name]);
                        $user->email = $data['email'];
                        if (filled($data['password'] ?? null)) {
                            $user->password = $data['password']; // hashed by the model cast
                        }
                        $user->save();
                        $user->syncRoles(['client']);

                        $record->update(['user_id' => $user->id]);

                        Notification::make()
                            ->title('تم حفظ حساب البوابة')
                            ->body('رابط الدخول: '.url('/client'))
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    // Without view_all_projects, only clients linked to the user's projects are listed.
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->when(
            $user && ! $user->can('view_all_projects'),
            fn (Builder $query) => $query->whereHas('projects', fn (Builder $projects) => $projects->visibleTo($user)),
        );
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
            'statement' => Pages\ClientStatement::route('/{record}/statement'),
        ];
    }
}
