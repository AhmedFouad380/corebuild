<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\ProjectSubPhaseQuestion;
use App\Models\SubPhaseSubmission;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

class PhasesRelationManager extends RelationManager
{
    protected static string $relationship = 'phases';
    protected static ?string $title = 'شجرة المراحل التنفيذية للمشروع';
    protected static ?string $modelLabel = 'مرحلة رئيسية';
    protected static ?string $pluralModelLabel = 'مراحل المشروع التنفيذية';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('المرحلة الرئيسية')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('اسم المرحلة')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('supervisor_id')
                            ->label('مهندس الموقع / المشرف المسؤول')
                            ->options(User::role(['supervisor', 'admin', 'project_manager'])->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Forms\Components\TextInput::make('weight')
                            ->label('الوزن النسبي للمرحلة (%)')
                            ->numeric()
                            ->suffix('%')
                            ->required(),
                        Forms\Components\TextInput::make('progress_percentage')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectProgress())
                            ->label('نسبة إنجاز المرحلة الحالية')
                            ->suffix('%')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\Select::make('status')
                            ->label('الحالة')
                            ->options([
                                'pending' => 'لم تبدأ',
                                'in_progress' => 'قيد التنفيذ',
                                'completed' => 'مكتملة',
                            ])
                            ->default('pending')
                            ->required(),
                        Forms\Components\TextInput::make('order_index')
                            ->label('الترتيب')
                            ->numeric()
                            ->default(1),
                        Forms\Components\Toggle::make('is_sequential')
                            ->label('مراحل متسلسلة (كل بند مقفول لحد ما اللي قبله يتعتمد)')
                            ->helperText('للتصميم: المعاينة ثم الـ 2D ثم الـ 3D... ومش للتنفيذ اللي بنوده بتشتغل مع بعض')
                            ->default(false)
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('المراحل الداخلية وبنك أسئلة الفحص المخصصة للمشروع')
                    ->schema([
                        Forms\Components\Repeater::make('subPhases')
                            ->relationship('subPhases')
                            ->label('المراحل والمهام الداخلية (Sub-Phases)')
                            ->schema([
                                Forms\Components\Grid::make(4)
                                    ->schema([
                                        Forms\Components\TextInput::make('name')
                                            ->label('اسم البند الداخلي')
                                            ->required()
                                            ->columnSpan(2),
                                        Forms\Components\Select::make('assigned_to')
                                            ->label('الفني / الموظف المكلف')
                                            ->options(User::pluck('name', 'id'))
                                            ->searchable()
                                            ->nullable(),
                                        Forms\Components\TextInput::make('weight')
                                            ->label('الوزن من المرحلة (%)')
                                            ->numeric()
                                            ->suffix('%')
                                            ->default(50.00)
                                            ->required(),
                                    ]),
                                Forms\Components\Grid::make(3)
                                    ->schema([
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
                                        Forms\Components\Select::make('status')
                                            ->label('حالة الإنجاز')
                                            ->options([
                                                'pending' => 'معلقة (لم تبدأ)',
                                                'in_progress' => 'جاري العمل',
                                                'submitted' => 'تم الرفع (بانتظار الاعتماد)',
                                                'approved' => 'معتمدة ومحتسبة في النسبة',
                                                'rejected' => 'مرفوضة (تتطلب إعادة)',
                                            ])
                                            ->default('pending')
                                            ->disabled()
                                            ->dehydrated(false),
                                        Forms\Components\Toggle::make('is_completed')
                                            ->label('مكتملة ومعتمدة')
                                            ->disabled()
                                            ->dehydrated(false),
                                    ]),

                                // أسئلة الفحص المخصصة لهذا المشروع
                                Forms\Components\Repeater::make('questions')
                                    ->relationship('questions')
                                    ->label('قائمة أسئلة الفحص والتدقيق (Checklist Questions)')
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
                                            ->label('الخيارات المتاحة')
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
                                                    ->visible(fn (Forms\Get $get) => (bool) $get('requires_attachment')),
                                            ]),
                                    ])
                                    ->collapsible()
                                    ->defaultItems(0)
                                    ->itemLabel(fn (array $state): ?string => $state['question_text'] ?? 'سؤال فحص جديد'),
                            ])
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => ($state['name'] ?? 'بند فرعي') . ' [' . ($state['weight'] ?? 0) . '%]'),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // Workers only see phases holding their sub-phases (ProjectPhase::scopeVisibleTo).
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user()))
            ->recordTitleAttribute('name')
            ->columns([
                Tables\Columns\TextColumn::make('order_index')
                    ->label('#')
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('المرحلة الرئيسية')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('supervisor.name')
                    ->label('المشرف الهندسي')
                    ->icon('heroicon-m-user')
                    ->default('غير معين'),
                Tables\Columns\TextColumn::make('weight')
                    ->label('الوزن من المشروع')
                    ->suffix('%')
                    ->badge()
                    ->color('warning'),
                Tables\Columns\TextColumn::make('progress_percentage')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectProgress())
                    ->label('نسبة إنجاز المرحلة')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 1) . '%')
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state >= 100 => 'success',
                        $state > 0 => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('subPhases_count')
                    ->label('المراحل الداخلية')
                    ->counts(['subPhases' => fn (Builder $query) => $query->visibleTo(auth()->user())])
                    ->badge()
                    ->color('primary'),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'لم تبدأ',
                        'in_progress' => 'قيد التنفيذ',
                        'completed' => 'مكتملة',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'gray',
                        'in_progress' => 'warning',
                        'completed' => 'success',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('order_index')
            ->headerActions([
                Tables\Actions\Action::make('build_execution_phases')
                    ->label(fn () => app(\App\Services\ExecutionPhasesBuilder::class)->hasGeneratedPhases($this->getOwnerRecord())
                        ? 'تحديث مراحل التنفيذ من المقايسة'
                        : 'بناء مراحل التنفيذ من المقايسة')
                    ->icon('heroicon-o-sparkles')
                    ->color('warning')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('create_phases'))
                    ->visible(fn () => app(\App\Services\ExecutionPhasesBuilder::class)->blocker($this->getOwnerRecord()) === null)
                    ->requiresConfirmation()
                    ->modalDescription('مرحلة لكل باب في المقايسة المعتمدة (بترتيب التنفيذ)، وجواها بند لكل نوع شغل بوزنه من التكلفة ومدته من الجدول التفصيلي، ومرحلة استلام موقع في الأول وتسليم في الآخر. البنود اللي اتبنت قبل كده بتتحدث مكانها.')
                    ->action(function () {
                        $result = app(\App\Services\ExecutionPhasesBuilder::class)->build($this->getOwnerRecord(), auth()->user());
                        Notification::make()->success()->title("اتبنت {$result['phases']} مرحلة و{$result['stages']} بند")->send();
                    }),
                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                // زر تنفيذ وتسجيل الإنجاز للمراحل الداخلية
                Tables\Actions\Action::make('manage_execution')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('submit_subphases'))
                    ->label('تسجيل إنجاز واعتماد البنود')
                    ->icon('heroicon-m-clipboard-document-check')
                    ->color('success')
                    ->modalHeading(fn (ProjectPhase $record) => "تسجيل وفحص بنود مرحلة: {$record->name}")
                    ->modalDescription('استعرض بنود المرحلة وسجل الإجابات والمرفقات أو اعتمد الإنجاز لحساب النسبة فوراً.')
                    ->form(function (ProjectPhase $record) {
                        $subPhases = $record->subPhases()->visibleTo(auth()->user())->with(['questions', 'assignedUser'])->get();
                        $locks = ProjectSubPhase::locksFor($record->project_id);
                        $paymentLocks = ProjectSubPhase::paymentLocksFor($record->project_id);
                        $formComponents = [];

                        foreach ($subPhases as $subPhase) {
                            $statusBadge = match ($subPhase->status) {
                                'approved' => '✅ معتمدة (100%)',
                                'submitted' => '⏳ تم الرفع وبانتظار الاعتماد',
                                'rejected' => '❌ مرفوضة',
                                default => '⚪ لم تنفذ بعد',
                            };

                            $subComponents = [
                                Forms\Components\Placeholder::make("info_{$subPhase->id}")
                                    ->label("بند: {$subPhase->name} (الوزن: {$subPhase->weight}%)")
                                    ->content("الحالة الحالية: {$statusBadge} | المكلف: " . ($subPhase->assignedUser?->name ?? 'الجميع')),
                            ];

                            // Dynamic Questions form
                            foreach ($subPhase->questions as $question) {
                                $fieldKey = "sub_{$subPhase->id}_q_{$question->id}";
                                $attachKey = "sub_{$subPhase->id}_attach_{$question->id}";

                                if ($question->question_type === 'boolean_yes_no') {
                                    $subComponents[] = Forms\Components\Radio::make($fieldKey)
                                        ->label($question->question_text)
                                        ->options(['نعم' => 'نعم / مطابق', 'لا' => 'لا / غير مطابق'])
                                        ->inline();
                                } elseif ($question->question_type === 'single_choice') {
                                    $options = array_combine($question->options ?? [], $question->options ?? []);
                                    $subComponents[] = Forms\Components\Select::make($fieldKey)
                                        ->label($question->question_text)
                                        ->options($options);
                                } elseif ($question->question_type === 'number') {
                                    $subComponents[] = Forms\Components\TextInput::make($fieldKey)
                                        ->label($question->question_text)
                                        ->numeric();
                                } elseif ($question->question_type === 'rating') {
                                    $subComponents[] = Forms\Components\Select::make($fieldKey)
                                        ->label($question->question_text)
                                        ->options([
                                            '5' => '⭐⭐⭐⭐⭐ (ممتاز)',
                                            '4' => '⭐⭐⭐⭐ (جيد جداً)',
                                            '3' => '⭐⭐⭐ (جيد)',
                                            '2' => '⭐⭐ (مقبول)',
                                            '1' => '⭐ (غير مقبول)',
                                        ]);
                                } else {
                                    $subComponents[] = Forms\Components\TextInput::make($fieldKey)
                                        ->label($question->question_text);
                                }

                                if ($question->requires_attachment) {
                                    $subComponents[] = Forms\Components\FileUpload::make($attachKey)
                                        ->label("📷 صورة إثبات مطلوبة: " . ($question->attachment_instructions ?: $question->question_text))
                                        ->disk('public')
                                        ->directory('submissions')
                                        ->image();
                                }
                            }

                            $subComponents[] = Forms\Components\Textarea::make("notes_{$subPhase->id}")
                                ->label('ملاحظات الفني / المشرف الميداني')
                                ->rows(2);

                            $subComponents[] = Forms\Components\Toggle::make("approve_{$subPhase->id}")
                                ->label("اعتماد هذا البند فوراً واحتسابه في نسبة إنجاز المشروع")
                                ->default($subPhase->status === 'approved')
                                ->disabled(isset($locks[$subPhase->id]) || isset($paymentLocks[$subPhase->id]) || $subPhase->requires_client_approval)
                                ->helperText(match (true) {
                                    $subPhase->requires_client_approval => '👤 بتتعتمد بموافقة العميل على تسليماتها (تاب تسليمات التصميم)',
                                    isset($locks[$subPhase->id]) => "🔒 مقفولة لحد ما [{$locks[$subPhase->id]->name}] تتعتمد",
                                    isset($paymentLocks[$subPhase->id]) => "💰 مستنية تحصيل [{$paymentLocks[$subPhase->id]->title}]",
                                    default => null,
                                })
                                ->visible(fn (): bool => (bool) auth()->user()?->can('approve_subphases'));

                            $formComponents[] = Forms\Components\Section::make("{$subPhase->name} ({$subPhase->weight}%)")
                                ->schema($subComponents)
                                ->collapsible();
                        }

                        return $formComponents;
                    })
                    ->action(function (ProjectPhase $record, array $data) {
                        DB::transaction(function () use ($record, $data) {
                            $subPhases = $record->subPhases()->visibleTo(auth()->user())->with('questions')->get();
                            $locks = ProjectSubPhase::locksFor($record->project_id) + ProjectSubPhase::paymentLocksFor($record->project_id);

                            foreach ($subPhases as $subPhase) {
                                // A locked design stage takes no submission until the stage before it is approved.
                                if (isset($locks[$subPhase->id])) {
                                    continue;
                                }

                                $isApproved = !empty($data["approve_{$subPhase->id}"])
                                    && ! $subPhase->requires_client_approval
                                    && auth()->user()?->can('approve_subphases');
                                $notes = $data["notes_{$subPhase->id}"] ?? null;

                                // Create or update submission record
                                $submission = SubPhaseSubmission::create([
                                    'project_sub_phase_id' => $subPhase->id,
                                    'submitted_by' => auth()->id() ?? 1,
                                    'notes' => $notes,
                                    'review_status' => $isApproved ? 'approved' : 'pending',
                                    'reviewed_by' => $isApproved ? auth()->id() : null,
                                    'reviewed_at' => $isApproved ? now() : null,
                                ]);

                                foreach ($subPhase->questions as $question) {
                                    $ansKey = "sub_{$subPhase->id}_q_{$question->id}";
                                    $attKey = "sub_{$subPhase->id}_attach_{$question->id}";

                                    $ansVal = $data[$ansKey] ?? null;
                                    $attVal = $data[$attKey] ?? null;

                                    if ($ansVal !== null || $attVal !== null) {
                                        $submission->answers()->create([
                                            'project_sub_phase_question_id' => $question->id,
                                            'answer_value' => is_array($ansVal) ? json_encode($ansVal) : (string) $ansVal,
                                            'attachment_path' => $attVal,
                                            'attachment_name' => $attVal ? basename($attVal) : null,
                                        ]);
                                    }
                                }

                                if ($isApproved) {
                                    $subPhase->markAsApproved(auth()->id() ?? 1);
                                } elseif ($notes) {
                                    $subPhase->update([
                                        'status' => 'submitted',
                                        'submitted_at' => now(),
                                    ]);
                                }
                            }

                            // Recalculate phase and project progress
                            $record->recalculateProgress();
                        });

                        Notification::make()
                            ->title('تم حفظ واعتماد بنود المرحلة وتحديث النسبة')
                            ->success()
                            ->send();
                    }),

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
