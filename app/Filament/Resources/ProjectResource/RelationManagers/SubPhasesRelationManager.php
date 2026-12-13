<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\NotificationType;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectSubPhase;
use App\Models\SubPhaseSubmission;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use App\Services\ProjectActivityLogger;
use App\Support\ProofUpload;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SubPhasesRelationManager extends RelationManager
{
    protected static string $relationship = 'subPhases';

    protected static ?string $title = 'بنود ومراحل التنفيذ الفردية (إنجاز واعتماد كل بند منفصل)';

    protected static ?string $modelLabel = 'بند تنفيذي';

    protected static ?string $pluralModelLabel = 'البنود التنفيذية الفردية';

    /** @var array<int, ProjectSubPhase>|null Locked stages of this project (ProjectSubPhase::locksFor). */
    protected ?array $stageLocks = null;

    /** The stage holding this one back, when it sits in a sequential phase. */
    protected function stageLock(ProjectSubPhase $record): ?ProjectSubPhase
    {
        $this->stageLocks ??= ProjectSubPhase::locksFor($this->getOwnerRecord()->id);

        return $this->stageLocks[$record->id] ?? null;
    }

    /** @var array<int, ProjectPaymentMilestone>|null Stages waiting for a payment (ProjectSubPhase::paymentLocksFor). */
    protected ?array $paymentLocks = null;

    /** The unpaid payment this stage waits for, if it has not started yet. */
    protected function paymentLock(ProjectSubPhase $record): ?ProjectPaymentMilestone
    {
        $this->paymentLocks ??= ProjectSubPhase::paymentLocksFor($this->getOwnerRecord()->id);

        return $this->paymentLocks[$record->id] ?? null;
    }

    protected function isHeldBack(ProjectSubPhase $record): bool
    {
        return $this->stageLock($record) !== null || $this->paymentLock($record) !== null;
    }

    protected function resetLocks(): void
    {
        $this->stageLocks = null;
        $this->paymentLocks = null;
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('اسم البند الداخلي')
                    ->required(),
                Forms\Components\Select::make('assigned_to')
                    ->label('الفني / الموظف المكلف')
                    ->options(User::pluck('name', 'id'))
                    ->searchable()
                    ->nullable(),
                Forms\Components\TextInput::make('weight')
                    ->label('الوزن من المرحلة (%)')
                    ->numeric()
                    ->suffix('%')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // Workers only see the sub-phases assigned to them (ProjectSubPhase::scopeVisibleTo).
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user()))
            // The order the work is done in: by phase, then by stage inside it (as in the phases tree).
            // (the relationship already joins project_phases)
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy('project_phases.order_index')
                ->orderBy('project_sub_phases.project_phase_id')
                ->orderBy('project_sub_phases.order_index')
                ->orderBy('project_sub_phases.id'))
            ->recordTitleAttribute('name')
            ->columns([
                Tables\Columns\TextColumn::make('phase.name')
                    ->label('المرحلة الرئيسية')
                    ->badge()
                    ->color('primary')
                    ->searchable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم البند الداخلي')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('assignedUser.name')
                    ->label('المكلف بالتنفيذ')
                    ->icon('heroicon-m-user')
                    ->default('الجميع'),
                Tables\Columns\TextColumn::make('weight')
                    ->label('الوزن')
                    ->suffix('%')
                    ->badge()
                    ->color('warning')
                    ->sortable(),

                Tables\Columns\TextColumn::make('start_date')
                    ->label('تاريخ البدء')
                    ->date('d M Y')
                    ->placeholder('لم يبدأ')
                    ->sortable(),

                Tables\Columns\TextColumn::make('duration_days')
                    ->label('المدة')
                    ->suffix(' أيام')
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('expected_end_date')
                    ->label('التسليم المتوقع')
                    ->date('d M Y')
                    ->placeholder('غير محدد')
                    ->sortable(),

                Tables\Columns\TextColumn::make('schedule_status')
                    ->label('الموقف الزمني')
                    ->badge()
                    ->getStateUsing(fn (ProjectSubPhase $record) => $record->getScheduleStatus()['label'])
                    ->color(fn (ProjectSubPhase $record) => $record->getScheduleStatus()['color']),

                Tables\Columns\TextColumn::make('status')
                    ->label('حالة البند')
                    ->badge()
                    ->formatStateUsing(fn ($state, ProjectSubPhase $record) => $state === 'pending' && $this->stageLock($record) ? '🔒 مقفولة' : ($state === 'pending' && $this->paymentLock($record) ? '💰 مستنية دفعة' : match ($state) {
                        'approved' => '✅ معتمد (100%)',
                        'submitted' => '⏳ تم الرفع',
                        'rejected' => '❌ مرفوض',
                        'in_progress' => '🔨 جاري العمل',
                        default => '⚪ لم يبدأ',
                    }))
                    ->description(fn (ProjectSubPhase $record) => match (true) {
                        ($blocker = $this->stageLock($record)) !== null => "مستنية اعتماد: {$blocker->name}",
                        ($due = $this->paymentLock($record)) !== null => "مستنية تحصيل: {$due->title}",
                        default => null,
                    })
                    ->color(fn ($state) => match ($state) {
                        'approved' => 'success',
                        'submitted' => 'warning',
                        'rejected' => 'danger',
                        'in_progress' => 'info',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة البند')
                    ->options([
                        'approved' => 'معتمد ومكتمل',
                        'submitted' => 'بانتظار الاعتماد',
                        'in_progress' => 'جاري العمل',
                        'pending' => 'لم يبدأ',
                        'rejected' => 'مرفوض',
                    ]),
                Tables\Filters\Filter::make('delayed_only')
                    ->label('البنود المتأخرة عن موعدها فقط 🔴')
                    ->query(fn ($query) => $query->whereIn('status', ['in_progress', 'submitted'])
                        ->whereNotNull('expected_end_date')
                        ->whereDate('expected_end_date', '<', now()->toDateString())),
                Tables\Filters\SelectFilter::make('project_phase_id')
                    ->label('المرحلة الرئيسية')
                    ->relationship('phase', 'name'),
            ])
            ->actions([
                // 0. بدء العمل على البند وتحديد المدة
                Tables\Actions\Action::make('start_single_work')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('edit_phases'))
                    ->label('بدء العمل')
                    ->icon('heroicon-m-play')
                    ->color('warning')
                    ->modalHeading(fn (ProjectSubPhase $record) => "بدء العمل على بند: {$record->name}")
                    ->modalDescription('حدد تاريخ بدء التنفيذ الفعلي والمدة المتوقعة بالأيام لاحتساب موعد التسليم ومراقبة التأخير.')
                    ->form(function (ProjectSubPhase $record) {
                        return [
                            Forms\Components\DatePicker::make('start_date')
                                ->label('تاريخ بدء التنفيذ')
                                ->default(now())
                                ->required(),
                            Forms\Components\TextInput::make('duration_days')
                                ->label('مدة التنفيذ المحددة (بالأيام)')
                                ->numeric()
                                ->minValue(1)
                                ->default($record->duration_days ?: 3)
                                ->suffix('أيام')
                                ->required(),
                            Forms\Components\Select::make('assigned_to')
                                ->label('الفني / المشرف المكلف')
                                ->options(User::pluck('name', 'id'))
                                ->default($record->assigned_to)
                                ->searchable(),
                        ];
                    })
                    ->action(function (ProjectSubPhase $record, array $data) {
                        $record->startWork(
                            startDate: $data['start_date'],
                            durationDays: (int) $data['duration_days'],
                            assignedTo: ! empty($data['assigned_to']) ? (int) $data['assigned_to'] : null
                        );

                        Notification::make()
                            ->title("تم بدء العمل على بند [{$record->name}] بنجاح")
                            ->body('موعد التسليم المتوقع: '.Carbon::parse($record->expected_end_date)->format('Y-m-d'))
                            ->success()
                            ->send();
                    })
                    ->visible(fn (ProjectSubPhase $record) => in_array($record->status, ['pending', 'rejected']) && ! $this->isHeldBack($record))
                    ->after(fn () => $this->resetLocks()),

                // 1. تسجيل إنجاز هذا البند تحديداً ورفع الصور
                Tables\Actions\Action::make('submit_single_work')
                    ->visible(fn (ProjectSubPhase $record) => ! $this->isHeldBack($record))
                    ->after(fn () => $this->resetLocks())
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('submit_subphases'))
                    ->label('تسجيل إنجاز البند')
                    ->icon('heroicon-m-clipboard-document-check')
                    ->color('primary')
                    ->modalHeading(fn (ProjectSubPhase $record) => "تسجيل إنجاز بند: {$record->name} (وزن: {$record->weight}%)")
                    ->modalDescription('أجب على أسئلة الفحص المحددة لهذا البند وارفق صور أو ملفات PDF تثبت الإنجاز.')
                    ->form(function (ProjectSubPhase $record) {
                        $questions = $record->questions()->orderBy('order_index')->get();
                        $components = [];

                        if ($questions->isEmpty()) {
                            $components[] = Forms\Components\Placeholder::make('no_q')
                                ->label('تأكيد الإنجاز')
                                ->content('هذا البند لا يحتوي على أسئلة فحص مسبقة، يمكنك رفع صور وملاحظات الإنجاز مباشرة.');
                        }

                        foreach ($questions as $question) {
                            $fieldKey = "q_{$question->id}";
                            $attachKey = "attach_{$question->id}";

                            if ($question->question_type === 'boolean_yes_no') {
                                $components[] = Forms\Components\Radio::make($fieldKey)
                                    ->label($question->question_text)
                                    ->options(['نعم' => 'نعم / مطابق للمواصفات', 'لا' => 'لا / غير مطابق'])
                                    ->default('نعم')
                                    ->inline()
                                    ->required($question->is_required);
                            } elseif ($question->question_type === 'single_choice') {
                                $options = array_combine($question->options ?? [], $question->options ?? []);
                                $components[] = Forms\Components\Select::make($fieldKey)
                                    ->label($question->question_text)
                                    ->options($options)
                                    ->required($question->is_required);
                            } elseif ($question->question_type === 'number') {
                                $components[] = Forms\Components\TextInput::make($fieldKey)
                                    ->label($question->question_text)
                                    ->numeric()
                                    ->required($question->is_required);
                            } elseif ($question->question_type === 'rating') {
                                $components[] = Forms\Components\Select::make($fieldKey)
                                    ->label($question->question_text)
                                    ->options([
                                        '5' => '⭐⭐⭐⭐⭐ (ممتاز)',
                                        '4' => '⭐⭐⭐⭐ (جيد جداً)',
                                        '3' => '⭐⭐⭐ (جيد)',
                                        '2' => '⭐⭐ (مقبول)',
                                        '1' => '⭐ (غير مقبول)',
                                    ])
                                    ->required($question->is_required);
                            } else {
                                $components[] = Forms\Components\TextInput::make($fieldKey)
                                    ->label($question->question_text)
                                    ->required($question->is_required);
                            }

                            if ($question->requires_attachment) {
                                $components[] = ProofUpload::make($attachKey)
                                    ->label('📎 مرفق مطلوب: '.($question->attachment_instructions ?: $question->question_text))
                                    ->required($question->is_required);
                            }
                        }

                        $components[] = ProofUpload::make('general_attachment')
                            ->label('صورة أو ملف PDF لإثبات إنجاز البند');

                        $components[] = Forms\Components\Textarea::make('notes')
                            ->label('ملاحظات الفني / المشرف في الموقع')
                            ->placeholder('أدخل أي ملاحظات فنية أو تفاصيل التنفيذ')
                            ->rows(3);

                        $components[] = Forms\Components\Toggle::make('auto_approve')
                            ->label('اعتماد هذا البند فوراً واحتسابه في نسبة الإنجاز')
                            ->helperText('إذا تم تفعيله، سيتم احتساب وزن هذا البند فوراً في نسبة إنجاز المرحلة والمشروع')
                            ->default(true);

                        return $components;
                    })
                    ->action(function (ProjectSubPhase $record, array $data) {
                        DB::transaction(function () use ($record, $data) {
                            $isApproved = ! empty($data['auto_approve']);

                            $submission = SubPhaseSubmission::create([
                                'project_sub_phase_id' => $record->id,
                                'submitted_by' => auth()->id() ?? 1,
                                'notes' => $data['notes'] ?? null,
                                'review_status' => $isApproved ? 'approved' : 'pending',
                                'reviewed_by' => $isApproved ? (auth()->id() ?? 1) : null,
                                'reviewed_at' => $isApproved ? now() : null,
                            ]);

                            foreach ($record->questions as $question) {
                                $ansKey = "q_{$question->id}";
                                $attKey = "attach_{$question->id}";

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

                            if (! empty($data['general_attachment'])) {
                                $submission->attachments()->create([
                                    'file_path' => $data['general_attachment'],
                                    'file_name' => basename($data['general_attachment']),
                                    'file_type' => ProofUpload::type($data['general_attachment']),
                                    'photo_type' => ProofUpload::isPdf($data['general_attachment']) ? 'document' : 'after',
                                ]);
                            }

                            if ($isApproved) {
                                $record->markAsApproved(auth()->id() ?? 1);
                            } else {
                                $record->update([
                                    'status' => 'submitted',
                                    'submitted_at' => now(),
                                ]);

                                ProjectActivityLogger::log(
                                    projectId: $record->phase->project_id,
                                    eventType: 'submitted',
                                    title: "رفع إنجاز ومرفقات لبند: {$record->name}",
                                    description: 'قام الفني برفع إجابات الفحص وصور التنفيذ وهو بانتظار اعتماد المشرف.',
                                    properties: [
                                        'sub_phase_id' => $record->id,
                                        'sub_phase_name' => $record->name,
                                        'phase_name' => $record->phase->name,
                                        'notes' => $data['notes'] ?? null,
                                    ],
                                    userId: auth()->id() ?? 1
                                );

                                Notifier::send(
                                    NotificationType::SubPhaseSubmitted,
                                    Recipients::staff()->permission('approve_subphases')->users($record->phase->supervisor_id),
                                    title: "إنجاز مستني اعتمادك: {$record->name}",
                                    body: collect([$record->phase->name, auth()->user()?->name ? 'رفعه '.auth()->user()->name : null, $data['notes'] ?? null])->filter()->join(' · '),
                                    url: Links::project($record->phase->project_id, 'execution'),
                                    project: $record->phase->project,
                                );
                            }

                            $record->phase->recalculateProgress();
                        });

                        Notification::make()
                            ->title('تم حفظ إنجاز البند بنجاح وتحديث النسبة')
                            ->success()
                            ->send();
                    }),

                // 2. زر اعتماد البند بنقرة واحدة
                Tables\Actions\Action::make('approve_single')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('approve_subphases'))
                    ->label('اعتماد')
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (ProjectSubPhase $record) => "اعتماد بند: {$record->name}")
                    ->modalDescription('سيتم احتساب هذا البند كمكتمل وإضافة وزنه إلى نسبة إنجاز المرحلة والمشروع.')
                    ->action(function (ProjectSubPhase $record) {
                        $record->markAsApproved(auth()->id() ?? 1);
                        Notification::make()
                            ->title("تم اعتماد بند [{$record->name}] بنجاح")
                            ->body('تم تحديث نسبة إنجاز المرحلة والمشروع فوراً.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (ProjectSubPhase $record) => $record->status !== 'approved' && ! $this->isHeldBack($record) && ! $record->requires_client_approval)
                    ->after(fn () => $this->resetLocks()),

                // 3. زر رفض البند
                Tables\Actions\Action::make('reject_single')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('reject_subphases'))
                    ->label('رفض / إعادة')
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('سبب الرفض والملاحظات المطلوبة للتعديل')
                            ->required(),
                    ])
                    ->action(function (ProjectSubPhase $record, array $data) {
                        $record->markAsRejected($data['rejection_reason'], auth()->id() ?? 1);
                        Notification::make()
                            ->title("تم رفض بند [{$record->name}]")
                            ->body('تم إشعار الفني بطلب إعادة التنفيذ وتعديل الملاحظات.')
                            ->danger()
                            ->send();
                    })
                    ->visible(fn (ProjectSubPhase $record) => in_array($record->status, ['submitted', 'approved']))
                    ->after(fn () => $this->resetLocks()),

                // 4. عرض إجابات وصور الفحص السابقة
                Tables\Actions\Action::make('view_submissions')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('view_phases'))
                    ->label('سجل الإنجاز')
                    ->icon('heroicon-m-eye')
                    ->color('gray')
                    ->modalHeading(fn (ProjectSubPhase $record) => "سجل إنجاز وصور بند: {$record->name}")
                    ->form(function (ProjectSubPhase $record) {
                        $latest = $record->latestSubmission;
                        if (! $latest) {
                            return [
                                Forms\Components\Placeholder::make('no_sub')
                                    ->label('لا يوجد سجلات')
                                    ->content('لم يتم تسجيل أي محاولات إنجاز سابقة لهذا البند.'),
                            ];
                        }

                        $components = [
                            Forms\Components\Placeholder::make('info')
                                ->label('بيانات التسليم')
                                ->content("تم الرفع بواسطة: {$latest->submitter?->name} في تاريخ: {$latest->created_at->format('Y-m-d H:i')} | الحالة: {$latest->review_status}"),
                        ];

                        if ($latest->notes) {
                            $components[] = Forms\Components\Placeholder::make('sub_notes')
                                ->label('ملاحظات الفني')
                                ->content($latest->notes);
                        }

                        foreach ($latest->answers as $ans) {
                            $qText = $ans->question?->question_text ?? 'سؤال';
                            $components[] = Forms\Components\Placeholder::make("ans_{$ans->id}")
                                ->label($qText)
                                ->content('الإجابة: '.($ans->answer_value ?: 'بدون إجابة نصية'));

                            if ($ans->attachment_path) {
                                $components[] = Forms\Components\Placeholder::make("img_{$ans->id}")
                                    ->label("📎 المرفق الخاص بـ ({$qText})")
                                    ->content(ProofUpload::preview($ans->attachment_path));
                            }
                        }

                        foreach ($latest->attachments as $file) {
                            $components[] = Forms\Components\Placeholder::make("file_{$file->id}")
                                ->label('📎 مرفق إثبات الإنجاز')
                                ->content(ProofUpload::preview($file->file_path));
                        }

                        return $components;
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('bulk_approve')
                        ->authorize(fn (): bool => (bool) auth()->user()?->can('approve_subphases'))
                        ->label('اعتماد البنود المحددة')
                        ->icon('heroicon-m-check-badge')
                        ->color('success')
                        ->action(function ($records) {
                            // In stage order, so selecting a stage with the ones before it works.
                            $ordered = $records->load('phase')->sortBy(fn (ProjectSubPhase $r) => [$r->phase?->order_index, $r->project_phase_id, $r->order_index, $r->id]);

                            DB::transaction(function () use ($ordered) {
                                foreach ($ordered as $record) {
                                    $record->markAsApproved(auth()->id() ?? 1);
                                }
                            });
                        })
                        ->after(fn () => $this->resetLocks()),
                ]),
            ]);
    }
}
