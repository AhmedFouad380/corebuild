<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $modelLabel = 'دور وصلاحية';
    protected static ?string $pluralModelLabel = 'الأدوار والصلاحيات';
    protected static ?string $navigationGroup = 'الإعدادات والقوالب';
    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        $groupedPermissions = RolesAndPermissionsSeeder::getPermissionsGrouped();
        $permissionSections = [];

        foreach ($groupedPermissions as $groupName => $perms) {
            $options = [];
            foreach ($perms as $permName => $permLabel) {
                $options[$permName] = $permLabel;
            }

            $groupKey = "permissions_group_" . md5($groupName);

            $permissionSections[] = Forms\Components\Section::make($groupName)
                ->schema([
                    Forms\Components\CheckboxList::make($groupKey)
                        ->label('')
                        ->options($options)
                        ->columns(2)
                        ->bulkToggleable()
                        ->afterStateHydrated(function (Forms\Components\CheckboxList $component, ?Role $record) use ($perms) {
                            if (!$record) {
                                return;
                            }
                            $rolePerms = $record->permissions->pluck('name')->toArray();
                            $selected = array_intersect(array_keys($perms), $rolePerms);
                            $component->state($selected);
                        })
                        ->dehydrated(false),
                ])
                ->headerActions([
                    Forms\Components\Actions\Action::make("select_all_{$groupKey}")
                        ->label('تحديد كل المجموعة')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->action(function (Forms\Set $set) use ($groupKey, $perms) {
                            $set($groupKey, array_keys($perms));
                        }),
                    Forms\Components\Actions\Action::make("deselect_all_{$groupKey}")
                        ->label('إلغاء تحديد المجموعة')
                        ->icon('heroicon-m-x-circle')
                        ->color('gray')
                        ->action(function (Forms\Set $set) use ($groupKey) {
                            $set($groupKey, []);
                        }),
                ])
                ->collapsible()
                ->compact();
        }

        return $form
            ->schema([
                Forms\Components\Section::make('معلومات الدور / الوظيفة')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('كود / اسم الدور (باللغة الإنجليزية أو العربية)')
                            ->placeholder('مثال: site_engineer أو محاسب_مشاريع')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('guard_name')
                            ->label('نوع الحماية (Guard)')
                            ->default('web')
                            ->required()
                            ->disabled(),
                    ])->columns(2),

                Forms\Components\Section::make('توزيع الصلاحيات الممنوحة لهذا الدور')
                    ->description('يمكنك استخدام أزرار التحديد السريع للتحكم في كافة الصلاحيات أو لكل مجموعة منفصلة.')
                    ->headerActions([
                        Forms\Components\Actions\Action::make('select_all_system_perms')
                            ->label('⚡ تحديد كافة صلاحيات النظام بالكامل')
                            ->icon('heroicon-m-check-badge')
                            ->color('success')
                            ->action(function (Forms\Set $set) use ($groupedPermissions) {
                                foreach ($groupedPermissions as $groupName => $perms) {
                                    $set("permissions_group_" . md5($groupName), array_keys($perms));
                                }
                            }),
                        Forms\Components\Actions\Action::make('deselect_all_system_perms')
                            ->label('🚫 إلغاء تحديد كافة الصلاحيات')
                            ->icon('heroicon-m-x-circle')
                            ->color('danger')
                            ->action(function (Forms\Set $set) use ($groupedPermissions) {
                                foreach ($groupedPermissions as $groupName => $perms) {
                                    $set("permissions_group_" . md5($groupName), []);
                                }
                            }),
                    ])
                    ->schema([
                        Forms\Components\Grid::make(1)->schema($permissionSections),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم الدور / الوظيفة')
                    ->weight('bold')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'admin' => 'مدير عام للنظام (Admin)',
                        'project_manager' => 'مدير مشروعات (Project Manager)',
                        'supervisor' => 'مهندس موقع ومراقب تنفيذ (Supervisor)',
                        'worker' => 'فني تنفيذ ميداني (Worker)',
                        'client' => 'عميل ومتابع للمشروع (Client)',
                        default => $state,
                    })
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('users_count')
                    ->label('عدد الموظفين')
                    ->counts('users')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                Tables\Columns\TextColumn::make('permissions_count')
                    ->label('عدد الصلاحيات الممنوحة')
                    ->counts('permissions')
                    ->badge()
                    ->color('success')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Tables\Actions\DeleteAction $action, Role $record) {
                        if ($record->name === 'admin') {
                            Notification::make()
                                ->title('غير مسموح بحذف دور المدير العام الرئيسي (Admin)')
                                ->danger()
                                ->send();
                            $action->halt();
                        }
                    }),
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
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
