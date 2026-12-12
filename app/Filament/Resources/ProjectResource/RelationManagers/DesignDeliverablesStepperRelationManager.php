<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\DeliverableStatus;
use App\Models\DesignDeliverable;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * "تسليمات التصميم" as on the preview page (ViewProjectV2): the design stages as steps on top,
 * then one card per deliverable with a single line of details, one main button for what comes
 * next and the rest under "⋯". Same actions and rules as DesignDeliverablesRelationManager.
 */
class DesignDeliverablesStepperRelationManager extends DesignDeliverablesRelationManager
{
    /** Actions shown as buttons, the next step of a deliverable (send and approve may both apply). */
    private const PRIMARY = ['upload_version', 'send', 'approve_now', 'approve_extra'];

    public function table(Table $table): Table
    {
        $table = parent::table($table);

        $actions = $table->getActions();
        $primary = array_values(array_filter($actions, fn ($action, $name) => in_array($name, self::PRIMARY, true), ARRAY_FILTER_USE_BOTH));
        $more = array_values(array_filter($actions, fn ($action, $name) => ! in_array($name, self::PRIMARY, true), ARRAY_FILTER_USE_BOTH));

        foreach ($primary as $action) {
            $action->button()->size('sm');
        }

        return $table
            ->heading(null)
            ->header(fn () => view('filament.design.deliverables-stepper', ['steps' => $this->steps()]))
            ->defaultGroup($this->stageGroup()->titlePrefixedWithLabel(false))
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\Layout\Stack::make([
                        Tables\Columns\TextColumn::make('title')->weight('bold')->size('md'),
                        Tables\Columns\TextColumn::make('details')
                            ->getStateUsing(fn (DesignDeliverable $record) => $this->details($record))
                            ->color('gray')
                            ->size('sm'),
                        Tables\Columns\TextColumn::make('latestVersion.client_comment')
                            ->formatStateUsing(fn (?string $state) => '💬 '.$state)
                            ->color('warning')
                            ->size('sm')
                            ->limit(120)
                            ->wrap(),
                    ])->space(1),
                    Tables\Columns\TextColumn::make('status')->badge()->grow(false),
                ]),
            ])
            ->actions([
                ...$primary,
                Tables\Actions\ActionGroup::make($more)
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->tooltip('خيارات تانية')
                    ->color('gray'),
            ])
            ->emptyStateIcon('heroicon-o-paint-brush')
            ->emptyStateHeading('مفيش تسليمات لسه')
            ->emptyStateDescription('ابدأ من الخطوات اللي فوق: المرحلة المفتوحة هي اللي عليها الدور.');
    }

    /** One line: versions, revisions used, last sent. Only what exists. */
    private function details(DesignDeliverable $record): string
    {
        $parts = [];
        $parts[] = $record->versions_count ? 'نسخة '.$record->versions_count : 'لسه مفيش نسخة';
        $parts[] = 'التعديلات '.$record->revisionsLabel();

        if ($sent = $record->latestVersion?->sent_at) {
            $parts[] = 'اتبعتت '.$sent->format('d/m');
        }

        return implode(' · ', $parts);
    }

    /**
     * The design flow as steps: every stage of the sequential phases up to the last one the
     * client approves (visit, 2D, 3D, full 2D).
     *
     * @return list<array{name: string, state: string, hint: ?string, approved: int, total: int, add: ?array{stage_id: int, label: string}}>
     */
    private function steps(): array
    {
        $stages = ProjectSubPhase::query()
            ->whereIn('project_phase_id', ProjectPhase::query()
                ->where('project_id', $this->getOwnerRecord()->getKey())
                ->where('is_sequential', true)
                ->select('id'))
            ->with(['phase', 'deliverables'])
            ->get()
            ->sortBy(fn (ProjectSubPhase $stage) => [$stage->phase->order_index, $stage->order_index])
            ->values();

        $lastClient = $stages->keys()->filter(fn ($i) => (bool) $stages[$i]->requires_client_approval)->last();

        if ($lastClient === null) {
            return [];
        }

        $canAdd = (bool) auth()->user()?->can('create', DesignDeliverable::class);

        return $stages->take($lastClient + 1)->map(function (ProjectSubPhase $stage) use ($canAdd) {
            $deliverables = $stage->deliverables;
            $blocking = $stage->status === 'approved' ? null : $stage->blockingStage();

            return [
                'name' => $stage->name,
                'state' => match (true) {
                    $stage->status === 'approved' => 'done',
                    $blocking !== null => 'locked',
                    default => 'current',
                },
                'hint' => match (true) {
                    $stage->status === 'approved' => 'اتعتمدت',
                    $blocking !== null => 'مستنية: '.$blocking->name,
                    ! $stage->requires_client_approval => 'بتتعتمد من المراحل',
                    $deliverables->isEmpty() => 'مفيش تسليمات لسه',
                    default => null,
                },
                'approved' => $deliverables->where('status', DeliverableStatus::Approved)->count(),
                'total' => $deliverables->count(),
                // "+ add" under a stage the client approves (the spaces of the 3D stage, for instance)
                'add' => $canAdd && $stage->requires_client_approval && $stage->status !== 'approved'
                    ? ['stage_id' => $stage->id, 'label' => $stage->per_space ? 'إضافة فراغات' : 'إضافة تسليم']
                    : null,
            ];
        })->values()->all();
    }
}
