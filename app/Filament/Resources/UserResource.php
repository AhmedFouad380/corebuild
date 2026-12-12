<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'مستخدم / عضو فريق';

    protected static ?string $pluralModelLabel = 'المستخدمين وفريق العمل';

    protected static ?string $navigationGroup = 'شؤون الموظفين والرواتب';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('بيانات المستخدم والدخول')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('الاسم بالكامل')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->label('البريد الإلكتروني / اسم الدخول')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('password')
                            ->label('كلمة المرور')
                            ->password()
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $context): bool => $context === 'create')
                            ->helperText(fn (string $context): string => $context === 'edit' ? 'اترك الحقل فارغاً إذا كنت لا ترغب في تغيير كلمة المرور' : ''),
                        Forms\Components\Select::make('roles')
                            // Assigning roles is a manage_roles right, otherwise anyone with
                            // manage_users could make themselves admin.
                            ->visible(fn (): bool => (bool) auth()->user()?->can('manage_roles'))
                            ->label('الأدوار الوظيفية الممنوحة (Roles)')
                            ->relationship('roles', 'name')
                            ->options(fn () => Role::pluck('name', 'id')->mapWithKeys(function ($name, $id) {
                                $arabicName = match ($name) {
                                    'admin' => 'مدير عام (Admin)',
                                    'project_manager' => 'مدير مشاريع (Project Manager)',
                                    'supervisor' => 'مهندس موقع / مشرف (Supervisor)',
                                    'worker' => 'فني تنفيذ / موظف (Worker)',
                                    'client' => 'عميل (Client)',
                                    default => "دور مخصص: {$name}",
                                };

                                return [$id => $arabicName];
                            }))
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->required()
                            ->helperText('يمكنك تعيين أكثر من دور للمستخدم، ويتم تجميع كافة الصلاحيات تلقائياً'),
                    ])->columns(2),

                Forms\Components\Section::make('صلاحيات مباشرة إضافية (اختياري)')
                    ->description('يمكنك منح المستخدم صلاحيات استثنائية مباشرة بالإضافة إلى صلاحيات أدواره.')
                    ->schema([
                        Forms\Components\Select::make('permissions')
                            ->visible(fn (): bool => (bool) auth()->user()?->can('manage_roles'))
                            ->label('الصلاحيات المباشرة')
                            ->relationship('permissions', 'name')
                            ->options(function () {
                                // Keys must be permission ids: the relationship syncs ids, not names.
                                $ids = Permission::pluck('id', 'name');
                                $groups = RolesAndPermissionsSeeder::getPermissionsGrouped();
                                $flat = [];
                                foreach ($groups as $groupName => $perms) {
                                    foreach ($perms as $code => $title) {
                                        if (isset($ids[$code])) {
                                            $flat[$ids[$code]] = "[$groupName] $title";
                                        }
                                    }
                                }

                                return $flat;
                            })
                            ->multiple()
                            ->preload()
                            ->searchable(),
                    ])
                    ->collapsible()
                    ->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable()
                    ->icon('heroicon-m-envelope'),

                Tables\Columns\TextColumn::make('roles.name')
                    ->label('الدور')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'admin' => 'مدير عام',
                        'project_manager' => 'مدير مشاريع',
                        'supervisor' => 'مهندس موقع',
                        'worker' => 'فني تنفيذ',
                        'client' => 'عميل',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'admin' => 'danger',
                        'project_manager' => 'warning',
                        'supervisor' => 'info',
                        'worker' => 'success',
                        'client' => 'gray',
                        default => 'primary',
                    }),

                Tables\Columns\TextColumn::make('permissions_count')
                    ->label('صلاحيات مباشرة')
                    ->counts('permissions')
                    ->badge()
                    ->color('warning')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')
                    ->label('تصفية حسب الدور')
                    ->relationship('roles', 'name')
                    ->options(fn () => Role::pluck('name', 'id')->mapWithKeys(function ($name, $id) {
                        $label = match ($name) {
                            'admin' => 'مدير عام',
                            'project_manager' => 'مدير مشاريع',
                            'supervisor' => 'مهندس موقع',
                            'worker' => 'فني تنفيذ',
                            'client' => 'عميل',
                            default => $name,
                        };

                        return [$id => $label];
                    })),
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

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
