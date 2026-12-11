<?php

namespace App\Services;

use App\Enums\WorkSection;
use App\Models\BudgetLine;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\ProjectSubPhaseQuestion;
use App\Models\TakeoffSpaceItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the execution phases of a project with design from its approved estimate, instead of
 * a template: an opening phase, one phase per catalog section the work uses (in the order the
 * sections are executed), and a closing phase. Inside each section, one stage per project item
 * (one kind of work across the whole unit), weighted by its cost, dated from the detailed
 * schedule, and linked to the item and its budget line.
 *
 * Runs when the client approves the estimate, and again for a newer version until execution
 * starts: generated phases and stages are updated in place (same ids), new ones added, ones
 * no longer in the estimate removed. Design phases keep their share of the project's weight.
 */
class ExecutionPhasesBuilder
{
    public const SOURCE = 'estimate';

    private const OTHER = 'other';

    private const OPENING = '_start';

    private const CLOSING = '_handover';

    /** Why the phases cannot be built now, or null. */
    public function blocker(Project $project): ?string
    {
        return match (true) {
            ! $project->service_scope?->includesDesign() => 'المشروع ده تنفيذ بس: مراحله بتيجي من القالب.',
            $project->execution_started_at !== null => 'التنفيذ بدأ خلاص، ومراحله مش هتتبني من جديد.',
            $project->approved_estimate_id === null || ! $project->hasBudget() => 'العميل لسه موافقش على المقايسة.',
            default => null,
        };
    }

    /**
     * Builds when possible, without failing the caller (the client's approval of the estimate
     * must go through even if the phases cannot be built; the manager can rebuild them).
     */
    public static function buildQuietly(Project $project, ?User $by = null): void
    {
        $builder = app(self::class);

        if ($builder->blocker($project) !== null) {
            return;
        }

        try {
            $builder->build($project, $by);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Execution phases not built', ['project' => $project->id, 'error' => $e->getMessage()]);
            ProjectActivityLogger::log($project->id, 'execution_phases_failed', 'مراحل التنفيذ ما اتبنتش من المقايسة', $e->getMessage(), null, $by?->id);
        }
    }

    public function hasGeneratedPhases(Project $project): bool
    {
        return $project->phases()->where('source', self::SOURCE)->exists();
    }

    /**
     * @return array{phases: int, stages: int, removed: int}
     */
    public function build(Project $project, ?User $by = null): array
    {
        if ($reason = $this->blocker($project)) {
            throw \App\Exceptions\BusinessRuleException::locked($reason);
        }

        $result = DB::transaction(fn () => Model::withoutEvents(fn () => $this->write($project)));

        $project->refresh()->recalculateProgress();

        ProjectActivityLogger::log(
            $project->id,
            'execution_phases_built',
            'مراحل التنفيذ اتبنت من المقايسة المعتمدة',
            "{$result['phases']} مرحلة و{$result['stages']} بند تنفيذي".($result['removed'] ? "، واتشال {$result['removed']} بند مبقاش في المقايسة" : ''),
            null,
            $by?->id ?? auth()->id(),
        );

        return $result;
    }

    /**
     * Copies the detailed schedule onto the generated stages and their phases (after it is
     * approved, and when execution starts on another date).
     */
    public function syncDates(Project $project): void
    {
        Model::withoutEvents(function () use ($project) {
            $phases = $project->phases()->where('source', self::SOURCE)->with('subPhases')->get();
            $items = $project->items()->get()->keyBy('id');

            foreach ($phases as $phase) {
                foreach ($phase->subPhases as $stage) {
                    $item = $stage->project_item_id ? $items->get($stage->project_item_id) : null;
                    if ($item) {
                        $stage->forceFill($this->stageDates($item))->save();
                    }
                }

                $phase->forceFill($this->phaseDates($phase->subPhases))->save();
            }
        });
    }

    /** @return array{phases: int, stages: int, removed: int} */
    private function write(Project $project): array
    {
        $lines = BudgetLine::query()
            ->where('project_id', $project->id)
            ->whereNotNull('estimate_item_id')
            ->with('projectItem.workItem.subPhaseTemplate.questions')
            ->orderBy('sort_order')
            ->get();

        $sections = $lines->groupBy(fn (BudgetLine $line) => $line->section?->value ?? self::OTHER)
            ->sortBy(fn ($group, string $section) => $this->sectionRank($section));

        $config = config('scheduling.execution_phases');
        $designShare = (float) $config['design_share'];
        $executionShare = 100 - $designShare;
        $fixedShare = (float) $config['opening']['weight'] + (float) $config['closing']['weight'];
        $totalCost = (float) $lines->sum('cost_budget');

        // Phase weights in % of the whole project.
        $plan = [self::OPENING => $executionShare * $config['opening']['weight'] / 100];
        foreach ($sections as $section => $group) {
            $share = $totalCost > 0 ? (float) $group->sum('cost_budget') / $totalCost : 1 / max(1, $sections->count());
            $plan[$section] = $executionShare * (100 - $fixedShare) / 100 * $share;
        }
        $plan[self::CLOSING] = $executionShare * $config['closing']['weight'] / 100;

        $this->rescaleDesignPhases($project, $designShare);
        $weights = $this->roundTo($plan, $executionShare);

        $existing = $project->phases()->where('source', self::SOURCE)->with('subPhases')->get()->keyBy('section');
        $order = (int) $project->phases()->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', self::SOURCE))->max('order_index');
        $keptPhases = [];
        $keptStages = [];
        $stageCount = 0;

        foreach ($weights as $section => $weight) {
            $phase = $existing->get($section) ?? new ProjectPhase([
                'project_id' => $project->id,
                'status' => 'pending',
                'progress_percentage' => 0,
            ]);

            $phase->forceFill([
                'name' => $this->phaseName($section, $config),
                'weight' => $weight,
                'order_index' => ++$order,
                'is_sequential' => false,
                'source' => self::SOURCE,
                'section' => $section,
            ])->save();
            $keptPhases[] = $phase->id;

            $stages = in_array($section, [self::OPENING, self::CLOSING], true)
                ? $this->fixedStages($phase, $config[$section === self::OPENING ? 'opening' : 'closing']['stages'])
                : $this->itemStages($project, $phase, $sections->get($section));

            $keptStages = [...$keptStages, ...$stages->pluck('id')->all()];
            $stageCount += $stages->count();
            $phase->forceFill($this->phaseDates($stages))->save();
        }

        // Stages and phases no longer in the estimate (all still pending: execution has not started).
        $removed = ProjectSubPhase::query()
            ->whereIn('project_phase_id', $project->phases()->where('source', self::SOURCE)->select('id'))
            ->whereNotIn('id', $keptStages)
            ->get();
        $removed->each->forceDelete();
        $project->phases()->where('source', self::SOURCE)->whereNotIn('id', $keptPhases)->get()->each->forceDelete();

        return ['phases' => count($keptPhases), 'stages' => $stageCount, 'removed' => $removed->count()];
    }

    /**
     * One stage per item of the section, weighted by cost inside the phase.
     *
     * @param  Collection<int, BudgetLine>  $lines
     * @return Collection<int, ProjectSubPhase>
     */
    private function itemStages(Project $project, ProjectPhase $phase, Collection $lines): Collection
    {
        $cost = (float) $lines->sum('cost_budget');
        $weights = $this->roundTo($lines->mapWithKeys(fn (BudgetLine $line) => [
            $line->id => $cost > 0 ? (float) $line->cost_budget / $cost * 100 : 100 / $lines->count(),
        ])->all(), 100);

        $current = ProjectSubPhase::query()
            ->whereIn('project_phase_id', $project->phases()->where('source', self::SOURCE)->select('id'))
            ->whereNotNull('project_item_id')
            ->get()
            ->keyBy('project_item_id');

        return $lines->values()->map(function (BudgetLine $line, int $index) use ($phase, $weights, $current) {
            $item = $line->projectItem;
            $stage = ($item ? $current->get($item->id) : null) ?? new ProjectSubPhase([
                'status' => 'pending',
                'is_completed' => false,
            ]);
            $isNew = ! $stage->exists;
            $template = $item?->workItem?->subPhaseTemplate;

            $stage->forceFill([
                'project_phase_id' => $phase->id,
                'project_item_id' => $item?->id,
                'name' => $line->name,
                'description' => $item ? $this->whereText($item) : null,
                'weight' => $weights[$line->id],
                'order_index' => $index + 1,
                'action_type' => $template?->action_type ?? 'attachment_only',
                ...($item ? $this->stageDates($item) : []),
            ])->save();

            // A catalog item tied to a template stage brings that stage's inspection questions.
            if ($isNew && $template) {
                foreach ($template->questions as $question) {
                    ProjectSubPhaseQuestion::create([
                        'project_sub_phase_id' => $stage->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'options' => $question->options,
                        'requires_attachment' => $question->requires_attachment,
                        'attachment_instructions' => $question->attachment_instructions,
                        'is_required' => $question->is_required,
                        'order_index' => $question->order_index,
                    ]);
                }
            }

            if ($item) {
                $item->forceFill(['project_sub_phase_id' => $stage->id])->save();
            }
            $line->forceFill(['project_sub_phase_id' => $stage->id])->save();

            return $stage;
        });
    }

    /**
     * @param  list<string>  $names
     * @return Collection<int, ProjectSubPhase>
     */
    private function fixedStages(ProjectPhase $phase, array $names): Collection
    {
        $current = $phase->exists ? $phase->subPhases()->get()->keyBy('name') : collect();
        $weights = $this->roundTo(array_fill_keys($names, 100 / max(1, count($names))), 100);

        return collect($names)->values()->map(function (string $name, int $index) use ($phase, $current, $weights) {
            $stage = $current->get($name) ?? new ProjectSubPhase(['status' => 'pending', 'is_completed' => false]);
            $stage->forceFill([
                'project_phase_id' => $phase->id,
                'name' => $name,
                'weight' => $weights[$name],
                'order_index' => $index + 1,
                'action_type' => 'attachment_only',
                'duration_days' => $stage->duration_days ?? 1,
            ])->save();

            return $stage;
        });
    }

    /** Design phases keep design_share % of the project between them, in their own proportions. */
    private function rescaleDesignPhases(Project $project, float $share): void
    {
        $design = $project->phases()->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', self::SOURCE))->get();
        $total = (float) $design->sum('weight');

        if ($design->isEmpty() || $total <= 0) {
            return;
        }

        $weights = $this->roundTo($design->mapWithKeys(fn (ProjectPhase $p) => [$p->id => (float) $p->weight / $total * $share])->all(), $share);
        $design->each(fn (ProjectPhase $p) => $p->forceFill(['weight' => $weights[$p->id]])->save());
    }

    /** "في: مطبخ، ريسبشن، نوم ×2" from the takeoff spaces that use the item's work. */
    private function whereText(ProjectItem $item): ?string
    {
        if (! $item->work_item_id) {
            return $item->description;
        }

        $spaces = TakeoffSpaceItem::query()
            ->where('work_item_id', $item->work_item_id)
            ->whereHas('space', fn ($q) => $q->where('project_id', $item->project_id))
            ->with('space:id,name,count')
            ->get()
            ->pluck('space')
            ->unique('id')
            ->map(fn ($space) => $space->name.((int) $space->count > 1 ? ' ×'.$space->count : ''));

        return $spaces->isEmpty() ? $item->description : 'في: '.$spaces->join('، ');
    }

    /**
     * Dates from the detailed schedule; before it exists, the duration the schedule would give
     * (quantity ÷ daily output, or the section's default).
     *
     * @return array{start_date: ?string, duration_days: int, expected_end_date: ?string}
     */
    private function stageDates(ProjectItem $item): array
    {
        return [
            'start_date' => $item->planned_start?->toDateString(),
            'duration_days' => $item->duration_days ?? app(DetailedScheduleService::class)->durationFor($item),
            'expected_end_date' => $item->planned_start && $item->duration_days
                ? $item->plannedEnd()->subDay()->toDateString()
                : null,
        ];
    }

    /** @return array{start_date: ?string, end_date: ?string} */
    private function phaseDates(Collection $stages): array
    {
        return [
            'start_date' => $stages->pluck('start_date')->filter()->min()?->toDateString(),
            'end_date' => $stages->pluck('expected_end_date')->filter()->max()?->toDateString(),
        ];
    }

    private function phaseName(string $section, array $config): string
    {
        return match ($section) {
            self::OPENING => $config['opening']['name'],
            self::CLOSING => $config['closing']['name'],
            self::OTHER => 'بنود أخرى',
            default => WorkSection::from($section)->getLabel(),
        };
    }

    /** Execution order: the schedule waves, then the catalog order, then items without a section. */
    private function sectionRank(string $section): int
    {
        if ($section === self::OTHER) {
            return PHP_INT_MAX;
        }

        $waves = collect(config('scheduling.waves'))->flatten()->values();
        $position = $waves->search($section);
        $catalog = collect(WorkSection::cases())->search(fn (WorkSection $case) => $case->value === $section);

        return $position !== false ? (int) $position : 1000 + (int) $catalog;
    }

    /**
     * Rounds the values to 2 decimals so they add up exactly to $total (the remainder goes to
     * the largest).
     *
     * @param  array<int|string, float>  $values
     * @return array<int|string, float>
     */
    private function roundTo(array $values, float $total): array
    {
        if ($values === []) {
            return [];
        }

        $rounded = array_map(fn ($v) => round($v, 2), $values);
        $largest = array_search(max($rounded), $rounded, true);
        $rounded[$largest] = round($rounded[$largest] + round($total - array_sum($rounded), 2), 2);

        return $rounded;
    }
}
