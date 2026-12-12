<?php

namespace App\Filament\Pages\Auth;

use App\Models\Project;
use App\Models\User;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Pages\Auth\EditProfile as BaseEditProfile;

/**
 * The user's own profile: a summary card (photo, roles, what they can reach), then their
 * details and password. The photo shows in the user menu and on the profile card.
 */
class EditProfile extends BaseEditProfile
{
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static string $view = 'filament.pages.auth.edit-profile';

    public const ROLE_LABELS = [
        'admin' => ['مدير عام', 'danger'],
        'project_manager' => ['مدير مشاريع', 'warning'],
        'supervisor' => ['مهندس موقع', 'info'],
        'worker' => ['فني تنفيذ', 'success'],
        'client' => ['عميل', 'gray'],
    ];

    public static function getLabel(): string
    {
        return 'الملف الشخصي';
    }

    public function getHeading(): string
    {
        return 'الملف الشخصي';
    }

    public function getSubheading(): ?string
    {
        return 'بياناتك وصورتك وكلمة المرور.';
    }

    /** @return array{roles: list<array{0: string, 1: string}>, projects: int, unread: int, since: string} */
    public function summary(): array
    {
        /** @var User $user */
        $user = $this->getUser();

        return [
            'roles' => $user->getRoleNames()
                ->map(fn (string $role): array => self::ROLE_LABELS[$role] ?? [$role, 'primary'])
                ->values()
                ->all(),
            'projects' => Project::query()->visibleTo($user)->count(),
            'unread' => $user->unreadNotifications()->count(),
            'since' => $user->created_at?->translatedFormat('F Y') ?? '—',
        ];
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('البيانات الأساسية')
                    ->description('اسمك ووظيفتك وطرق التواصل معاك')
                    ->icon('heroicon-o-user')
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 4])->schema([
                            FileUpload::make('avatar_path')
                                ->label('الصورة الشخصية')
                                ->image()
                                ->avatar()
                                ->imageEditor()
                                ->circleCropper()
                                ->disk('public')
                                ->directory('avatars')
                                ->visibility('public')
                                ->maxSize(2048)
                                ->alignCenter()
                                ->columnSpan(['md' => 1]),
                            Grid::make(['default' => 1, 'md' => 2])->schema([
                                $this->getNameFormComponent(),
                                TextInput::make('job_title')
                                    ->label('المسمى الوظيفي')
                                    ->placeholder('مثلاً: مهندس موقع')
                                    ->maxLength(255),
                                $this->getEmailFormComponent(),
                                TextInput::make('phone')
                                    ->label('رقم الموبايل')
                                    ->tel()
                                    ->placeholder('01xxxxxxxxx')
                                    ->maxLength(30),
                            ])->columnSpan(['md' => 3]),
                        ]),
                    ]),

                Section::make('تغيير كلمة المرور')
                    ->description('سيب الحقول فاضية لو مش عايز تغيّرها')
                    ->icon('heroicon-o-key')
                    ->schema([
                        TextInput::make('currentPassword')
                            ->label('كلمة المرور الحالية')
                            ->password()
                            ->revealable()
                            ->currentPassword()
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false)
                            ->columnSpanFull(),
                        $this->getPasswordFormComponent()
                            ->label('كلمة المرور الجديدة'),
                        $this->getPasswordConfirmationFormComponent()
                            ->label('تأكيد كلمة المرور الجديدة'),
                    ])
                    ->columns(2)
                    ->collapsible(),
            ]);
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')
            ->label('الاسم الكامل')
            ->required()
            ->maxLength(255);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('البريد الإلكتروني')
            ->email()
            ->required()
            ->maxLength(255)
            ->unique(ignoreRecord: true);
    }
}
