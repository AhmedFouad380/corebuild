<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectTemplateResource\Pages;
use App\Filament\Resources\ProjectTemplateResource\RelationManagers\PhasesRelationManager;
use App\Enums\ServiceScope;
use App\Models\ProjectTemplate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectTemplateResource extends Resource
{
    protected static ?string $model = ProjectTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';
    protected static ?string $modelLabel = 'قالب مشروع';
    protected static ?string $pluralModelLabel = 'قوالب المشروعات الجاهزة';
    protected static ?string $navigationGroup = 'الإعدادات والقوالب';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('معلومات القالب العام')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم القالب')
                            ->placeholder('مثال: قالب تشطيب ألترا لوكس، قالب بناء هيكل خرساني')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Toggle::make('is_active')
                            ->label('نشط ومتاح للاستخدام')
                            ->default(true),
                        Forms\Components\Select::make('service_scope')
                            ->label('نطاق الخدمة')
                            ->options(ServiceScope::class)
                            ->placeholder('أي نطاق')
                            ->helperText('بيتقترح تلقائياً للمشروع الجديد اللي نطاقه كده'),
                        Forms\Components\Textarea::make('description')
                            ->label('وصف القالب ومجالات تطبيقه')
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم القالب')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('service_scope')
                    ->label('نطاق الخدمة')
                    ->badge()
                    ->placeholder('أي نطاق'),
                Tables\Columns\TextColumn::make('phases_count')
                    ->label('عدد المراحل الرئيسية')
                    ->counts('phases')
                    ->badge()
                    ->color('primary'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('مفعل')
                    ->boolean(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime('Y-m-d')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('الحالة'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PhasesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjectTemplates::route('/'),
            'create' => Pages\CreateProjectTemplate::route('/create'),
            'edit' => Pages\EditProjectTemplate::route('/{record}/edit'),
        ];
    }
}
