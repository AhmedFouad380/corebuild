<?php

namespace App\Filament\Resources\ProjectTemplateResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class PhasesRelationManager extends RelationManager
{
    protected static string $relationship = 'phases';
    protected static ?string $title = 'شجرة المراحل الرئيسية والفرعية وبنك الأسئلة';
    protected static ?string $modelLabel = 'مرحلة رئيسية';
    protected static ?string $pluralModelLabel = 'المراحل الرئيسية';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('المرحلة الرئيسية')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم المرحلة الرئيسية')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('default_weight')
                            ->label('الوزن النسبي الافتراضي (%)')
                            ->numeric()
                            ->suffix('%')
                            ->default(25.00)
                            ->required(),
                        Forms\Components\TextInput::make('order_index')
                            ->label('الترتيب')
                            ->numeric()
                            ->default(1),
                        Forms\Components\Textarea::make('description')
                            ->label('وصف المرحلة')
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('is_sequential')
                            ->label('مراحل متسلسلة (كل بند مقفول لحد ما اللي قبله يتعتمد)')
                            ->helperText('للتصميم: المعاينة ثم الـ 2D ثم الـ 3D... ومش للتنفيذ اللي بنوده بتشتغل مع بعض')
                            ->default(false)
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('المراحل الداخلية وبنك أسئلة الفحص والمرفقات')
                    ->schema([
                        Forms\Components\Repeater::make('subPhases')
                            ->relationship('subPhases')
                            ->label('المراحل الداخلية (Sub-Phases)')
                            ->schema([
                                Forms\Components\Grid::make(4)
                                    ->schema([
                                        Forms\Components\TextInput::make('name')
                                            ->label('اسم البند / المرحلة الداخلية')
                                            ->required(),
                                        Forms\Components\TextInput::make('default_weight')
                                            ->label('الوزن من المرحلة (%)')
                                            ->numeric()
                                            ->suffix('%')
                                            ->default(50.00)
                                            ->required(),
                                        Forms\Components\TextInput::make('duration_days')
                                            ->label('المدة الافتراضية')
                                            ->numeric()
                                            ->minValue(1)
                                            ->suffix('يوم')
                                            ->default(3)
                                            ->required(),
                                        Forms\Components\Select::make('action_type')
                                            ->label('نوع الإجراء المطلوب')
                                            ->options([
                                                'attachment_only' => 'رفع صور/مرفقات عامة فقط',
                                                'question_checklist' => 'أسئلة وفحص جودة (Checklist)',
                                                'mixed' => 'أسئلة فحص + صور إثبات',
                                                'simple_confirm' => 'تأكيد إنجاز عادي',
                                            ])
                                            ->default('question_checklist')
                                            ->required(),
                                    ]),
                                Forms\Components\Grid::make(3)
                                    ->schema([
                                        Forms\Components\Toggle::make('requires_client_approval')
                                            ->label('بتتعتمد بموافقة العميل من البوابة')
                                            ->live(),
                                        Forms\Components\Toggle::make('per_space')
                                            ->label('تسليم لكل فراغ (زي الـ 3D)')
                                            ->visible(fn (Forms\Get $get) => (bool) $get('requires_client_approval')),
                                        Forms\Components\TextInput::make('free_revisions')
                                            ->label('التعديلات المجانية')
                                            ->helperText('فاضي = من غير حد')
                                            ->numeric()
                                            ->minValue(0)
                                            ->visible(fn (Forms\Get $get) => (bool) $get('requires_client_approval')),
                                    ]),
                                Forms\Components\Textarea::make('description')
                                    ->label('شرح تفصيلي للبند')
                                    ->rows(2),

                                // بنك الأسئلة المتداخل
                                Forms\Components\Repeater::make('questions')
                                    ->relationship('questions')
                                    ->label('أسئلة الفحص وقوائم التدقيق (Checklist Questions)')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\TextInput::make('question_text')
                                                    ->label('نص السؤال / بند الفحص')
                                                    ->required()
                                                    ->columnSpan(2),
                                                Forms\Components\Select::make('question_type')
                                                    ->label('نوع السؤال')
                                                    ->options([
                                                        'boolean_yes_no' => 'نعم / لا',
                                                        'single_choice' => 'اختيار من متعدد (Select)',
                                                        'multiple_choice' => 'اختيارات متعددة (Checkboxes)',
                                                        'text' => 'إجابة نصية',
                                                        'number' => 'رقم / مقاس / بار',
                                                        'rating' => 'تقييم جودة (نجوم)',
                                                    ])
                                                    ->default('boolean_yes_no')
                                                    ->reactive()
                                                    ->required(),
                                            ]),
                                        Forms\Components\TagsInput::make('options')
                                            ->label('الخيارات المتاحة (في حال الاختيارات)')
                                            ->placeholder('اكتب الخيار واضغط Enter')
                                            ->visible(fn (Forms\Get $get) => in_array($get('question_type'), ['single_choice', 'multiple_choice'])),
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\Toggle::make('requires_attachment')
                                                    ->label('يلزم رفع صورة/مرفق إثبات لهذا السؤال')
                                                    ->default(false)
                                                    ->reactive(),
                                                Forms\Components\Toggle::make('is_required')
                                                    ->label('الإجابة إجبارية')
                                                    ->default(true),
                                                Forms\Components\TextInput::make('attachment_instructions')
                                                    ->label('تعليمات الصورة المطلوبة')
                                                    ->placeholder('مثال: صورة واضحة لعداد الضغط')
                                                    ->visible(fn (Forms\Get $get) => (bool) $get('requires_attachment')),
                                            ]),
                                    ])
                                    ->collapsible()
                                    ->defaultItems(0)
                                    ->itemLabel(fn (array $state): ?string => $state['question_text'] ?? 'سؤال فحص جديد'),
                            ])
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? 'مرحلة داخلية جديدة')
                            ->defaultItems(1),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                Tables\Columns\TextColumn::make('order_index')
                    ->label('#')
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم المرحلة الرئيسية')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('default_weight')
                    ->label('الوزن النسبي')
                    ->suffix('%')
                    ->badge()
                    ->color('warning'),
                Tables\Columns\IconColumn::make('is_sequential')
                    ->label('متسلسلة')
                    ->boolean(),
                Tables\Columns\TextColumn::make('subPhases_count')
                    ->label('عدد المراحل الداخلية')
                    ->counts('subPhases')
                    ->badge()
                    ->color('info'),
            ])
            ->defaultSort('order_index')
            ->headerActions([
                Tables\Actions\CreateAction::make(),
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
