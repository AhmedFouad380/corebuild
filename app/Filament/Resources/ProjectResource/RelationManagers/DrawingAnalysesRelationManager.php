<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\DrawingAnalysisStatus;
use App\Jobs\AnalyzeDrawings;
use App\Models\DesignDeliverableVersion;
use App\Models\DrawingAnalysis;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use App\Services\Takeoff\DrawingAnalysisImporter;
use App\Services\Takeoff\DrawingConversation;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Project drawings sent to Claude to draft the takeoff form: upload, follow the run, read the
 * result and its open questions, then bring it into the form as drafts for review.
 */
class DrawingAnalysesRelationManager extends RelationManager
{
    protected static string $relationship = 'drawingAnalyses';

    protected static ?string $title = 'تحليل الرسومات';

    protected static ?string $modelLabel = 'تحليل';

    protected static ?string $pluralModelLabel = 'تحليلات الرسومات';

    protected static ?string $icon = 'heroicon-o-sparkles';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('run_drawing_analysis');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('requestedBy'))
            ->poll(fn () => $this->getOwnerRecord()->drawingAnalyses()
                ->whereIn('status', [DrawingAnalysisStatus::Pending, DrawingAnalysisStatus::Processing])
                ->exists() ? '5s' : null)
            ->description(fn () => ClaudeDrawingAnalyzer::isConfigured()
                ? ($this->designApproved() ? '✅ العميل وافق على التصميم كله: اضغط "حلّل التصميم المعتمد بـ Claude" وملفات الـ 2D والـ 3D المعتمدة هتتبعت كلها، وبعدها راجع المسودة معاه في المحادثة. ' : '').'ارفع مساقط الـ 2D (PDF) وصور الـ 3D، وClaude هيقرا الأوض والأبعاد والفتحات والتشطيبات ويطلّع مسودة لاستمارة الحصر وأسئلة للحاجات الناقصة. المسودة ما بتأثرش على الكميات غير لما تراجعها.'
                : 'التحليل محتاج مفتاح Claude: ضيف ANTHROPIC_API_KEY في ملف .env على السيرفر.')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('التاريخ')
                    ->dateTime('Y-m-d H:i')
                    ->description(fn (DrawingAnalysis $record) => $record->requestedBy?->name),
                Tables\Columns\TextColumn::make('files')
                    ->label('الملفات')
                    ->state(fn (DrawingAnalysis $record) => collect($record->files ?? [])->map(fn ($path) => $record->fileName($path))->join('، '))
                    ->description(fn (DrawingAnalysis $record) => DrawingAnalysis::KINDS[$record->kind] ?? $record->kind)
                    ->wrap(),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (DrawingAnalysis $record) => $record->status === DrawingAnalysisStatus::Failed ? str($record->error)->limit(80) : null),
                Tables\Columns\TextColumn::make('spaces_found')
                    ->label('أوض / أسئلة')
                    ->state(fn (DrawingAnalysis $record) => $record->result ? count($record->draftSpaces()).' / '.count($record->questions()) : '—')
                    ->description(fn (DrawingAnalysis $record) => $record->versionCount() > 1 ? 'النسخة '.$record->versionCount() : null),
                Tables\Columns\TextColumn::make('cost_usd')
                    ->label('التكلفة')
                    ->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 2))
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 2))),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions([
                $this->analyzeAction('analyze_design'),
                $this->analyzeAction(),
            ])
            ->actions([
                Tables\Actions\Action::make('result')
                    ->label('النتيجة')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->visible(fn (DrawingAnalysis $record) => $record->result !== null || $record->error !== null)
                    ->modalHeading('نتيجة تحليل الرسومات')
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (DrawingAnalysis $record) => view('filament.resources.projects.drawing-analysis-result', ['analysis' => $record])),
                $this->conversationAction(),
                Tables\Actions\Action::make('discard_reply')
                    ->label('إلغاء الرد الفاشل')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (DrawingAnalysis $record) => app(DrawingConversation::class)->failedReply($record) !== null)
                    ->authorize(fn (DrawingAnalysis $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('ردك الأخير هيتمسح والتحليل يرجع لآخر نسخة سليمة، وتقدر تكتب الرد تاني.')
                    ->action(fn (DrawingAnalysis $record) => app(DrawingConversation::class)->discardFailedReply($record, auth()->user())),
                Tables\Actions\Action::make('import')
                    ->label('نقل للاستمارة')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->visible(fn (DrawingAnalysis $record) => $record->status === DrawingAnalysisStatus::Completed)
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('manage_project_items'))
                    ->modalHeading('نقل المسودة لاستمارة الحصر')
                    ->modalDescription(fn (DrawingAnalysis $record) => collect([
                        count($record->questions()) > 0
                            ? '⚠️ لسه في '.count($record->questions()).' سؤال مفتوح من Claude. تقدر ترد عليهم من "المحادثة" الأول، أو تنقل والافتراضات هتفضل في ملاحظات الأوض.'
                            : null,
                        'هيتنقل آخر نسخة (النسخة '.max(1, $record->versionCount()).')، والمحادثة هتتقفل.',
                        'الأوض هتنزل في "استمارة الحصر" بعلامة "ذكاء اصطناعي". مش هتدخل في الكميات غير لما تراجع كل أوضة وتضغط "تأكيد".',
                    ])->filter()->join(' '))
                    ->modalSubmitActionLabel('نقل')
                    ->form([
                        Forms\Components\Checkbox::make('replace_drafts')
                            ->label('امسح مسودات الذكاء الاصطناعي اللي لسه ما اتراجعتش')
                            ->helperText('الأوض اللي دخلتها بإيدك أو أكدتها مش هتتلمس.')
                            ->default(true),
                    ])
                    ->action(function (DrawingAnalysis $record, array $data) {
                        $result = app(DrawingAnalysisImporter::class)->import($record, auth()->user(), (bool) ($data['replace_drafts'] ?? false));

                        Notification::make()
                            ->title("نزل {$result['spaces']} أوضة و{$result['items']} بند و{$result['openings']} فتحة في الاستمارة")
                            ->body($result['skipped'] ? 'اتساب: '.implode('، ', array_slice($result['skipped'], 0, 8)) : 'راجعهم في تاب "استمارة الحصر" وأكّد كل أوضة.')
                            ->success()
                            ->persistent()
                            ->send();
                    }),
                Tables\Actions\Action::make('retry')
                    ->label('إعادة المحاولة')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (DrawingAnalysis $record) => $record->status === DrawingAnalysisStatus::Failed && ClaudeDrawingAnalyzer::isConfigured())
                    ->authorize(fn (DrawingAnalysis $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('هيتبعت نفس الملفات تاني، وده بيتكلف تاني.')
                    ->action(function (DrawingAnalysis $record) {
                        $record->update(['status' => DrawingAnalysisStatus::Pending, 'error' => null]);
                        AnalyzeDrawings::dispatch($record);

                        Notification::make()->title('التحليل رجع للطابور')->success()->send();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (DrawingAnalysis $record) => ! $record->status->isRunning())
                    ->modalDescription('هيتمسح التحليل وملفاته. الأوض اللي اتنقلت للاستمارة هتفضل.'),
            ])
            ->emptyStateHeading('لسه مفيش تحليلات')
            ->emptyStateDescription('اضغط "تحليل رسومات" وارفع ملفات المشروع.');
    }

    /**
     * "المحادثة": the thread with Claude, and a reply form (answers to the open questions, a
     * note, more drawings) while the analysis is open for review.
     */
    private function conversationAction(): Tables\Actions\Action
    {
        $conversation = app(DrawingConversation::class);
        $maxMb = (int) config('services.anthropic.max_upload_mb', 20);
        $blocker = fn (DrawingAnalysis $record) => $conversation->blocker($record, auth()->user());

        return Tables\Actions\Action::make('conversation')
            ->label(fn (DrawingAnalysis $record) => $record->messages()->where('role', 'user')->exists() ? 'المحادثة' : 'رد على Claude')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('primary')
            ->visible(fn (DrawingAnalysis $record) => $record->result !== null || $record->messages()->exists())
            ->authorize(fn (DrawingAnalysis $record): bool => (bool) auth()->user()?->can('update', $record))
            ->slideOver()
            ->modalWidth('4xl')
            ->modalHeading('المحادثة مع Claude')
            ->modalDescription('رد على أسئلته أو صحّح اللي فهمه غلط أو ارفع رسومات زيادة، وهو هيطلّع نسخة جديدة كاملة من المسودة. كل رد بيتكلف (أقل من التحليل الأول لأن الرسومات بتتقري من الكاش لو رديت خلال ساعة).')
            ->modalContent(fn (DrawingAnalysis $record) => view('filament.resources.projects.drawing-analysis-conversation', [
                'analysis' => $record->load('messages.user'),
                'blocker' => $blocker($record),
                'repliesLeft' => max(0, DrawingConversation::maxReplies() - $conversation->repliesUsed($record)),
            ]))
            ->fillForm(fn (DrawingAnalysis $record) => [
                'answers' => collect($record->questions())->map(fn (array $q) => [
                    'question' => $q['question'],
                    'reason' => $q['reason'] ?? '',
                    'answer' => null,
                    'unknown' => false,
                ])->all(),
            ])
            ->form(fn (DrawingAnalysis $record) => $blocker($record) ? [] : [
                Forms\Components\Repeater::make('answers')
                    ->label('أسئلة Claude المفتوحة')
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->visible(fn (Forms\Get $get) => ! empty($get('answers')))
                    ->schema([
                        Forms\Components\Hidden::make('question'),
                        Forms\Components\Hidden::make('reason'),
                        Forms\Components\Placeholder::make('question_view')
                            ->hiddenLabel()
                            ->content(fn (Forms\Get $get) => new HtmlString('<b>'.e($get('question')).'</b>'
                                .(filled($get('reason')) ? '<div style="opacity:.65;font-size:12px;">'.e($get('reason')).'</div>' : ''))),
                        Forms\Components\Textarea::make('answer')
                            ->hiddenLabel()
                            ->placeholder('ردك (سيبه فاضي لو مش هترد عليه دلوقتي)')
                            ->rows(2)
                            ->maxLength(1000),
                        Forms\Components\Checkbox::make('unknown')->label('مش عارف — افترض انت واكتب افتراضك'),
                    ]),
                Forms\Components\Textarea::make('note')
                    ->label('ملاحظة أو تصحيح')
                    ->placeholder('مثال: المطبخ 4.20 × 3.10، والأرضية بورسلين 60×60 مش رخام')
                    ->rows(3)
                    ->maxLength(3000),
                Forms\Components\FileUpload::make('files')
                    ->label('رسومات أو صور زيادة (اختياري)')
                    ->multiple()
                    ->maxFiles(5)
                    ->maxSize($maxMb * 1024)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->disk('local')
                    ->directory(fn () => 'drawings/'.$this->getOwnerRecord()->id.'/replies')
                    ->visibility('private')
                    ->storeFileNamesIn('file_names'),
            ])
            ->modalSubmitAction(fn (DrawingAnalysis $record, $action) => $blocker($record) ? false : $action->label('ابعت لـ Claude'))
            ->modalCancelActionLabel('إغلاق')
            ->action(function (DrawingAnalysis $record, array $data) use ($conversation) {
                $conversation->reply(
                    $record,
                    auth()->user(),
                    array_values($data['answers'] ?? []),
                    $data['note'] ?? null,
                    array_values((array) ($data['files'] ?? [])),
                    (array) ($data['file_names'] ?? []),
                );

                Notification::make()
                    ->title('ردك اتبعت لـ Claude')
                    ->body('النسخة الجديدة هتظهر في المحادثة لما يخلص (حوالي دقيقة).')
                    ->success()
                    ->send();
            });
    }

    /**
     * "analyze": any drawings. "analyze_design": shown once the client approved every design
     * stage, with all the approved design files already ticked.
     */
    private function analyzeAction(string $name = 'analyze'): Tables\Actions\Action
    {
        $maxMb = (int) config('services.anthropic.max_upload_mb', 20);
        $design = $name === 'analyze_design';

        return Tables\Actions\Action::make($name)
            ->label($design ? 'حلّل التصميم المعتمد بـ Claude' : 'تحليل رسومات')
            ->icon('heroicon-o-sparkles')
            ->color($design ? 'success' : ($this->designApproved() ? 'gray' : 'primary'))
            ->visible(fn (): bool => ! $design || ($this->designApproved() && $this->approvedDesignFiles() !== []))
            ->fillForm(fn () => $design
                ? ['design_files' => array_keys($this->approvedDesignFiles()), 'kind' => 'both']
                : ['kind' => '2d'])
            ->authorize(fn (): bool => (bool) auth()->user()?->can('run_drawing_analysis'))
            ->disabled(fn (): bool => ! ClaudeDrawingAnalyzer::isConfigured())
            ->modalHeading('تحليل رسومات المشروع بـ Claude')
            ->modalDescription("PDF للمساقط والجداول، أو صور JPG/PNG للـ 3D. الحد الأقصى {$maxMb} ميجا لكل الملفات. التحليل بيتكلف تقريباً من سنتات لنص دولار حسب حجم الملفات، وبياخد من دقيقة لكام دقيقة.")
            ->modalSubmitActionLabel('ابدأ التحليل')
            ->form([
                Forms\Components\CheckboxList::make('design_files')
                    ->label('من التصميمات المعتمدة')
                    ->helperText('آخر نسخة وافق عليها العميل من كل تسليم (2D / 3D / اللوحات التنفيذية)، من غير رفع تاني.')
                    ->options(fn () => $this->approvedDesignFiles())
                    ->visible(fn () => $this->approvedDesignFiles() !== [])
                    ->live()
                    ->columns(2),
                Forms\Components\FileUpload::make('files')
                    ->label('الملفات')
                    ->multiple()
                    ->required(fn (Forms\Get $get) => empty($get('design_files')))
                    ->maxFiles(10)
                    ->maxSize($maxMb * 1024)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->disk('local')
                    ->directory(fn () => 'drawings/'.$this->getOwnerRecord()->id)
                    ->visibility('private')
                    ->storeFileNamesIn('file_names'),
                Forms\Components\Radio::make('kind')
                    ->label('نوع الرسومات')
                    ->options(DrawingAnalysis::KINDS)
                    ->default('2d')
                    ->required()
                    ->inline(),
                Forms\Components\Textarea::make('instructions')
                    ->label('معلومات من الموقع (اختياري)')
                    ->placeholder('مثال: ارتفاع السقف 2.95، الحمامات سيراميك لحد السقف، الأرضيات بورسلين 60×120 في كل الشقة')
                    ->helperText('اللي تكتبه هنا Claude بيمشي عليه بدل الرسومات.')
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data) {
                $files = array_values((array) ($data['files'] ?? []));
                $fileNames = (array) ($data['file_names'] ?? []);
                $disk = Storage::disk('local');

                // Approved design files are copied next to the uploads: the analysis owns its files.
                foreach ((array) ($data['design_files'] ?? []) as $source) {
                    $target = 'drawings/'.$this->getOwnerRecord()->id.'/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);
                    $disk->put($target, Storage::disk(DesignDeliverableVersion::DISK)->get($source));
                    $files[] = $target;
                    $fileNames[$target] = $this->approvedDesignFiles()[$source] ?? basename($source);
                }

                $bytes = array_sum(array_map(fn ($path) => $disk->size($path), $files));

                if ($bytes > (int) config('services.anthropic.max_upload_mb', 20) * 1024 * 1024) {
                    $disk->delete($files);

                    Notification::make()->title('الملفات أكبر من الحد المسموح')->body('قسّمها على أكتر من تحليل.')->danger()->send();

                    return;
                }

                $analysis = $this->getOwnerRecord()->drawingAnalyses()->create([
                    'kind' => $data['kind'],
                    'files' => $files,
                    'file_names' => $fileNames,
                    'instructions' => $data['instructions'] ?? null,
                    'status' => DrawingAnalysisStatus::Pending,
                    'requested_by' => auth()->id(),
                ]);

                AnalyzeDrawings::dispatch($analysis);

                Notification::make()
                    ->title('التحليل بدأ')
                    ->body('شغال في الخلفية والجدول هيتحدث لوحده. لما يخلص اضغط "النتيجة" ثم "نقل للاستمارة".')
                    ->success()
                    ->send();
            });
    }

    /** Every stage the client approves (2D, 3D, full 2D) is approved. */
    protected function designApproved(): bool
    {
        $stages = \App\Models\ProjectSubPhase::query()
            ->whereIn('project_phase_id', $this->getOwnerRecord()->phases()->select('id'))
            ->where('requires_client_approval', true)
            ->pluck('status');

        return $stages->isNotEmpty() && $stages->every(fn (string $status) => $status === 'approved');
    }

    /** @return array<string, string> path on the public disk => "deliverable – file name" */
    protected function approvedDesignFiles(): array
    {
        return DesignDeliverableVersion::query()
            ->with('deliverable:id,title')
            ->where('client_decision', 'approved')
            ->whereHas('deliverable', fn ($q) => $q->where('project_id', $this->getOwnerRecord()->id))
            ->get()
            ->flatMap(fn (DesignDeliverableVersion $version) => collect($version->files)
                ->mapWithKeys(fn (string $path) => [$path => $version->deliverable->title.' – '.($version->file_names[$path] ?? basename($path))]))
            ->all();
    }
}
