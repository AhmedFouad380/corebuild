<?php

namespace App\Filament\Pages\Auth;

use Filament\Forms\Components\Component;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Pages\Auth\EditProfile as BaseEditProfile;

class EditProfile extends BaseEditProfile
{
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    public static function getLabel(): string
    {
        return 'الملف الشخصي';
    }

    public function getHeading(): string
    {
        return 'تعديل الملف الشخصي والبيانات';
    }

    public function getSubheading(): ?string
    {
        return 'يمكنك تحديث بيانات حسابك وتغيير كلمة المرور الخاصة بك.';
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('البيانات الأساسية')
                    ->description('تعديل الاسم والبريد الإلكتروني المسجل في النظام')
                    ->icon('heroicon-o-user')
                    ->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                    ])->columns(2),

                Section::make('تغيير كلمة المرور')
                    ->description('اترك الحقول فارغة إذا كنت لا ترغب في تغيير كلمة المرور الحالية')
                    ->icon('heroicon-o-key')
                    ->schema([
                        $this->getPasswordFormComponent()
                            ->label('كلمة المرور الجديدة')
                            ->placeholder('أدخل كلمة المرور الجديدة'),
                        $this->getPasswordConfirmationFormComponent()
                            ->label('تأكيد كلمة المرور الجديدة')
                            ->placeholder('أعد إدخال كلمة المرور للتأكيد'),
                    ])->columns(2),
            ]);
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')
            ->label('الاسم الكامل')
            ->required()
            ->maxLength(255)
            ->autofocus();
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('البريد الإلكتروني')
            ->email()
            ->required()
            ->maxLength(255)
            ->unique($this->getUserModel(), ignorable: $this->getUser());
    }
}
