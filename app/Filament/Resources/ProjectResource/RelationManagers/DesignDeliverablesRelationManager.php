<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\DeliverableStatus;
use App\Models\DesignDeliverable;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Services\DesignDeliverableService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "تسليمات التصميم": the 2D, the 3D space by space and the execution drawings. The designer
 * uploads versions and sends them; the client approves or asks for changes from the portal;
 * the stage is approved when all its deliverables are.
 */
class DesignDeliverablesRelationManager extends RelationManager
{
    protected static string $relationship = 'designDeliverables';

    protected static ?string $title = 'تسليمات التصميم';

    protected static ?string $modelLabel = 'تسليم';

    protected static ?string $pluralModelLabel = 'تسليمات التصميم';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord, $pageClass)
            && ($ownerRecord->service_scope?->includesDesign() || $ownerRecord->designDeliverables()->exists());
    }

    /** @return array<int, string> */
    protected function approvalStages(): array
    {
        return ProjectSubPhase::query()
            ->whereIn('project_phase_id', $this->getOwnerRecord()->phases()->select('id'))
            ->where('requires_client_approval', true)
            ->where('status', '!=', 'approved')
            ->orderBy(ProjectPhase::query()->select('order_index')->whereColumn('project_phases.id', 'project_sub_phases.project_phase_id'))
            ->orderBy('order_index')
            ->pluck('name', 'id')
            ->all();
    }

    /** Deliverables grouped by stage, the groups in the order the stages are done (not by name). */
    protected function stageGroup(): Tables\Grouping\Group
    {
        return Tables\Grouping\Group::make('subPhase.name')
            ->label('المرحلة')
            ->collapsible()
            ->orderQueryUsing(fn (Builder $query) => $query
                ->orderBy(DB::table('project_sub_phases as stage')
                    ->join('project_phases as stage_phase', 'stage_phase.id', '=', 'stage.project_phase_id')
                    ->whereColumn('stage.id', 'design_deliverables.project_sub_phase_id')
                    ->selectRaw('stage_phase.order_index * 10000 + stage.order_index'))
                ->orderBy('design_deliverables.project_sub_phase_id'));
    }

    public function table(Table $table): Table
    {
        $service = fn (): DesignDeliverableService => app(DesignDeliverableService::class);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['subPhase.phase', 'latestVersion'])->withCount('versions'))
            ->defaultGroup($this->stageGroup())
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('التسليم')->weight('bold')
                    ->description(fn (DesignDeliverable $record) => $record->staff_note),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge(),
                Tables\Columns\TextColumn::make('versions_count')->label('النسخ')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('revisions')
                    ->label('التعديلات')
                    ->getStateUsing(fn (DesignDeliverable $record) => $record->revisionsLabel())
                    ->color(fn (DesignDeliverable $record) => $record->revisionsLeft() === 0 ? 'danger' : null),
                Tables\Columns\TextColumn::make('latestVersion.client_comment')->label('آخر تعليق من العميل')->limit(60)->placeholder('—')->wrap(),
                Tables\Columns\TextColumn::make('latestVersion.sent_at')->label('آخر إرسال')->dateTime('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('add_deliverables')
                    ->label('إضافة تسليمات')
                    ->icon('heroicon-o-plus')
                    ->authorize(fn () => auth()->user()?->can('create', DesignDeliverable::class))
                    ->fillForm(fn (array $arguments) => ['stage_id' => $arguments['stage_id'] ?? null])
                    ->modalHeading(fn (array $arguments) => isset($arguments['stage_id'])
                        ? 'إضافة تسليمات: '.ProjectSubPhase::find($arguments['stage_id'])?->name
                        : 'إضافة تسليمات')
                    ->form([
                        Forms\Components\Select::make('stage_id')
                            ->label('المرحلة')
                            ->options(fn () => $this->approvalStages())
                            ->required(),
                        Forms\Components\TagsInput::make('titles')
                            ->label('التسليمات (الفراغات في الـ 3D)')
                            ->placeholder('ريسبشن، نوم ماستر، مطبخ...')
                            ->suggestions(fn () => $this->getOwnerRecord()->takeoffSpaces()->pluck('name')->all())
                            ->required(),
                    ])
                    ->action(function (array $data) use ($service) {
                        $created = $service()->addDeliverables(ProjectSubPhase::findOrFail($data['stage_id']), $data['titles']);
                        Notification::make()->title('اتضاف '.count($created).' تسليم')->success()->send();
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('upload_version')
                    ->label(fn (DesignDeliverable $record) => $record->versions_count ? 'رفع تعديل' : 'رفع النسخة الأولى')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->authorize(fn (DesignDeliverable $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (DesignDeliverable $record) => $record->status->acceptsNewVersion())
                    ->modalDescription(fn (DesignDeliverable $record) => $record->versions_count
                        ? 'التعديلات: '.$record->revisionsLabel().'. آخر طلب من العميل: '.($record->latestVersion?->client_comment ?? '—')
                        : 'رفع أول نسخة بيبدأ المرحلة لو لسه مابدأتش.')
                    ->form([
                        Forms\Components\FileUpload::make('files')
                            ->label('الملفات (PDF أو صور)')
                            ->disk('public')
                            ->directory(fn () => 'design/'.$this->getOwnerRecord()->id)
                            ->multiple()
                            ->storeFileNamesIn('file_names')
                            ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(30 * 1024)
                            ->required(),
                        Forms\Components\Textarea::make('notes')->label('ملاحظات للعميل')->rows(2),
                        Forms\Components\Toggle::make('send')->label('ابعتها للعميل دلوقتي')->default(true),
                    ])
                    ->action(function (DesignDeliverable $record, array $data) use ($service) {
                        $service()->addVersion($record, array_values($data['files']), $data['file_names'] ?? [], $data['notes'] ?? null, auth()->user(), (bool) $data['send']);
                        Notification::make()->title($data['send'] ? 'اتبعتت للعميل' : 'اترفعت كمسودة')->success()->send();
                    }),
                Tables\Actions\Action::make('send')
                    ->label('إرسال للعميل')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->authorize(fn (DesignDeliverable $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (DesignDeliverable $record) => $record->latestVersion && $record->latestVersion->sent_at === null)
                    ->action(fn (DesignDeliverable $record) => $service()->send($record, auth()->user())),
                Tables\Actions\Action::make('approve_now')
                    ->label('اعتماد')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->authorize(fn () => (bool) auth()->user()?->can('manage_design_deliverables'))
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::WithClient
                        || ($record->latestVersion && $record->latestVersion->sent_at === null && $record->status->acceptsNewVersion()))
                    ->modalHeading(fn (DesignDeliverable $record) => "اعتماد {$record->title}")
                    ->modalDescription('بتعتمد آخر نسخة بالنيابة عن العميل، من غير ما يدخل البوابة. لو النسخة لسه ماتبعتتش هتتبعتله الأول عشان تبقى قدامه. بيتسجل باسمك.')
                    ->form([Forms\Components\Textarea::make('note')->label('ملاحظة (اختياري)')->placeholder('مثلاً: العميل وافق في اجتماع ١١/١٢')->rows(2)])
                    ->action(function (DesignDeliverable $record, array $data) use ($service) {
                        $service()->approveOnBehalf($record, auth()->user(), $data['note'] ?? null);
                        Notification::make()->title('اتعتمدت')->success()->send();
                    }),
                Tables\Actions\Action::make('record_decision')
                    ->label('تسجيل قرار العميل')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->authorize(fn (DesignDeliverable $record) => auth()->user()?->can('update', $record))
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::WithClient)
                    ->modalDescription('لو العميل بلّغ قراره بالتليفون أو في الاجتماع. بيتسجل باسمك.')
                    ->form([
                        Forms\Components\Radio::make('decision')->label('القرار')->options(['approve' => 'موافق', 'changes' => 'طلب تعديل'])->required()->live(),
                        Forms\Components\Textarea::make('comment')->label('التعديلات المطلوبة')->rows(3)
                            ->required(fn (Forms\Get $get) => $get('decision') === 'changes'),
                    ])
                    ->action(fn (DesignDeliverable $record, array $data) => $service()->decide($record, $data['decision'] === 'approve', $data['comment'] ?? null, auth()->user(), request()->ip())),
                Tables\Actions\Action::make('approve_extra')
                    ->label('موافقة على تعديل زيادة')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (DesignDeliverable $record) => 'العميل استهلك التعديلات المجانية ('.$record->revisionsLabel().') وطلب: '.($record->latestVersion?->client_comment ?? '—'))
                    ->authorize(fn () => (bool) auth()->user()?->can('approve_extra_revision'))
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::AwaitingExtraApproval)
                    ->action(fn (DesignDeliverable $record) => $service()->approveExtraRevision($record, auth()->user())),
                Tables\Actions\Action::make('reject_extra')
                    ->label('رفض التعديل الزيادة')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->authorize(fn () => (bool) auth()->user()?->can('approve_extra_revision'))
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::AwaitingExtraApproval)
                    ->modalDescription('النسخة الحالية هترجع للعميل يوافق عليها زي ما هي، والسبب هيظهرله.')
                    ->form([Forms\Components\Textarea::make('note')->label('السبب للعميل')->required()->rows(2)])
                    ->action(fn (DesignDeliverable $record, array $data) => $service()->rejectExtraRevision($record, auth()->user(), $data['note'])),
                Tables\Actions\Action::make('versions')
                    ->label('النسخ')
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->modalHeading(fn (DesignDeliverable $record) => $record->title)
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (DesignDeliverable $record) => view('filament.design.deliverable-versions', [
                        'deliverable' => $record->load('versions.decider'),
                    ])),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (DesignDeliverable $record) => $record->versions_count === 0),
            ])
            ->emptyStateHeading('مفيش تسليمات لسه')
            ->emptyStateDescription('مراحل الـ 2D بيتعملها تسليم أوتوماتيك. للـ 3D: "إضافة تسليمات" بأسماء الفراغات.');
    }
}
