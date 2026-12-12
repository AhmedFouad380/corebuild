<?php

namespace App\Services;

use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\StageCompletion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The detailed schedule, item by item, built from the BOQ:
 *
 *  - duration = quantity ÷ the catalog item's daily output (or the section's default days);
 *  - sections run in waves (config scheduling.waves): rough-ins together, then plaster, then
 *    floors and wall cladding together...; a wave starts when the previous one ends, and its
 *    items wait for the longest item of that wave.
 *
 * The engineer can move or stretch any item afterwards; whatever waits for it moves with it.
 * Approving the schedule completes the "detailed schedule" stage and sets the delivery date.
 */
class DetailedScheduleService
{
    /** @return Collection<int, ProjectItem> items with a quantity, the ones a schedule covers */
    public function items(Project $project): Collection
    {
        return $project->items()->where('quantity', '>', 0)->with(['workItem', 'dependsOn'])->get();
    }

    public function suggestedStart(Project $project): CarbonImmutable
    {
        $initial = app(InitialScheduleService::class)->build($project);

        return ($initial['design_end'] ?? $initial['start'])->max(CarbonImmutable::today());
    }

    public function durationFor(ProjectItem $item): int
    {
        $output = (float) $item->workItem?->daily_output;

        if ($output > 0) {
            return max(1, (int) ceil((float) $item->quantity / $output));
        }

        return max(1, (int) (config('scheduling.section_default_days')[$item->section?->value] ?? 3));
    }

    /** @return list<list<string>> section values per wave, with unlisted sections appended */
    public function waves(): array
    {
        $waves = config('scheduling.waves', []);
        $listed = array_merge(...array_values($waves ?: [[]]));

        foreach (WorkSection::cases() as $section) {
            if (! in_array($section->value, $listed, true)) {
                $waves[] = [$section->value];
            }
        }

        return array_values($waves);
    }

    /** Builds the schedule from scratch, replacing any manual changes. */
    public function generate(Project $project, CarbonImmutable $start): int
    {
        $items = $this->items($project);
        if ($items->isEmpty()) {
            throw BusinessRuleException::locked('مفيش بنود بكميات. الجدول بيتعمل من بنود المشروع بعد الحصر.');
        }

        DB::transaction(function () use ($items, $start) {
            $cursor = $start;
            $previousLongest = null;

            foreach ($this->waves() as $sections) {
                $wave = $items->filter(fn (ProjectItem $item) => in_array($item->section?->value, $sections, true));
                if ($wave->isEmpty()) {
                    continue;
                }

                $longest = null;
                foreach ($wave->sortBy('sort_order') as $item) {
                    $item->update([
                        'planned_start' => $cursor->toDateString(),
                        'duration_days' => $this->durationFor($item),
                        'depends_on_id' => $previousLongest?->id,
                    ]);
                    if ($longest === null || $item->duration_days > $longest->duration_days) {
                        $longest = $item;
                    }
                }

                $cursor = $cursor->addDays($longest->duration_days);
                $previousLongest = $longest;
            }

            // Items without a section start with the schedule.
            $items->whereNull('section')->each(fn (ProjectItem $item) => $item->update([
                'planned_start' => $start->toDateString(),
                'duration_days' => $this->durationFor($item),
                'depends_on_id' => null,
            ]));
        });

        return $items->count();
    }

    /**
     * After a manual change: every item starts no earlier than the end of the item it waits
     * for. Returns how many items moved.
     */
    public function cascade(Project $project): int
    {
        $moved = 0;

        // A chain is at most as long as the number of items.
        for ($pass = 0, $max = $project->items()->count(); $pass < $max; $pass++) {
            $changed = false;

            foreach ($project->items()->whereNotNull('depends_on_id')->whereNotNull('planned_start')->with('dependsOn')->get() as $item) {
                $end = $item->dependsOn?->plannedEnd();
                if ($end !== null && $item->planned_start->lt($end)) {
                    $item->update(['planned_start' => $end->toDateString()]);
                    $moved++;
                    $changed = true;
                }
            }

            if (! $changed) {
                break;
            }
        }

        return $moved;
    }

    public function end(Project $project): ?CarbonImmutable
    {
        $end = $this->items($project)
            ->map(fn (ProjectItem $item) => $item->plannedEnd())
            ->filter()
            ->max();

        return $end ? CarbonImmutable::parse($end) : null;
    }

    /** Every item with a quantity has a start and a duration. */
    public function isComplete(Project $project): bool
    {
        $items = $this->items($project);

        return $items->isNotEmpty() && $items->every(fn (ProjectItem $item) => $item->planned_start && $item->duration_days);
    }

    public function approve(Project $project, User $by): void
    {
        if (! $by->can('manage_project_schedule')) {
            throw BusinessRuleException::locked('ليس لديك صلاحية اعتماد الجدول الزمني.');
        }

        if (! $this->isComplete($project)) {
            throw BusinessRuleException::locked('في بنود من غير بداية أو مدة. اعمل "توليد الجدول" الأول.');
        }

        if ($stage = StageCompletion::heldBackStage($project, StageCompletion::SCHEDULE_APPROVED)) {
            throw BusinessRuleException::locked("مرحلة [{$stage->name}] لسه مقفولة: المقايسة لازم تتعتمد من العميل الأول.");
        }

        DB::transaction(function () use ($project, $by) {
            $end = $this->end($project);
            $project->forceFill([
                'schedule_approved_at' => now(),
                'schedule_approved_by' => $by->id,
                'expected_end_date' => $end?->subDay()->toDateString() ?? $project->expected_end_date,
            ])->saveQuietly();

            ProjectActivityLogger::log(
                projectId: $project->id,
                eventType: 'approved',
                title: 'اعتماد الجدول الزمني التفصيلي',
                description: $end ? 'التسليم المتوقع: '.$end->subDay()->format('d/m/Y') : null,
                userId: $by->id,
            );

            StageCompletion::complete($project, StageCompletion::SCHEDULE_APPROVED, $by);

            // Execution stages built from the estimate take the approved dates.
            app(ExecutionPhasesBuilder::class)->syncDates($project);

            // Material requests drafted for each item, due the day it starts.
            SupplyPlanService::generateQuietly($project, $by);
        });
    }

    /** Any change after approval: the schedule needs approving again. */
    public static function unapprove(?int $projectId): void
    {
        if ($projectId === null) {
            return;
        }

        Project::whereKey($projectId)->whereNotNull('schedule_approved_at')
            ->update(['schedule_approved_at' => null, 'schedule_approved_by' => null]);
    }

    /**
     * Rows for the timeline (same shape as InitialScheduleService rows), grouped by section.
     *
     * @return list<array{group: string, name: string, start: CarbonImmutable, end: CarbonImmutable, days: int, state: string}>
     */
    public function rows(Project $project, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        return $this->items($project)
            ->filter(fn (ProjectItem $item) => $item->planned_start && $item->duration_days)
            ->sortBy(fn (ProjectItem $item) => [$item->planned_start->timestamp, $item->section?->order(), $item->sort_order])
            ->map(function (ProjectItem $item) use ($today) {
                $start = CarbonImmutable::parse($item->planned_start);
                $end = $start->addDays($item->duration_days);

                return [
                    'group' => 'التنفيذ – '.($item->section?->getLabel() ?? 'بنود أخرى'),
                    'name' => $item->name,
                    'start' => $start,
                    'end' => $end,
                    'days' => $item->duration_days,
                    'state' => $start->lte($today) && $end->gt($today) ? 'active' : 'planned',
                ];
            })
            ->values()
            ->all();
    }
}
