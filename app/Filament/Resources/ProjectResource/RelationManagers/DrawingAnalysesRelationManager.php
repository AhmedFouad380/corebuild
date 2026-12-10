<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\DesignDeliverableVersion;
use Illuminate\Support\Str;

use App\Enums\DrawingAnalysisStatus;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use App\Services\Takeoff\DrawingAnalysisImporter;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
            ->description(ClaudeDrawingAnalyzer::isConfigured()
                ? 'ارفع مساقط الـ 2D (PDF) وصور الـ 3D، وClaude هيقرا الأوض والأبعاد والفتحات والتشطيبات ويطلّع مسودة لاستمارة الحصر وأسئلة للحاجات الناقصة. المسودة ما بتأثرش على الكميات غير لما تراجعها.'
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
                    ->state(fn (DrawingAnalysis $record) => $record->result ? count($record->draftSpaces()).' / '.count($record->questions()) : '—'),
                Tables\Columns\TextColumn::make('cost_usd')
                    ->label('التكلفة')
                    ->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 2))
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('الإجمالي')->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 2))),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions([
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
                Tables\Actions\Action::make('import')
                    ->label('نقل للاستمارة')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->visible(fn (DrawingAnalysis $record) => $record->status === DrawingAnalysisStatus::Completed)
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('manage_project_items'))
                    ->modalHeading('نقل المسودة لاستمارة الحصر')
                    ->modalDescription('الأوض هتنزل في "استمارة الحصر" بعلامة "ذكاء اصطناعي". مش هتدخل في الكميات غير لما تراجع كل أوضة وتضغط "تأكيد".')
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

    private function analyzeAction(): Tables\Actions\Action
    {
        $maxMb = (int) config('services.anthropic.max_upload_mb', 20);

        return Tables\Actions\Action::make('analyze')
            ->label('تحليل رسومات')
            ->icon('heroicon-o-sparkles')
            ->color('primary')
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
