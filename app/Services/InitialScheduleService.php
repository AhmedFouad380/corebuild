<?php

namespace App\Services;

use App\Enums\ServiceScope;
use App\Models\Project;
use App\Models\ProjectSubPhase;
use Carbon\CarbonImmutable;

/**
 * The initial schedule shown from the day a project opens, before the detailed takeoff:
 *
 *  - Design stages (the project's sequential phases) chained one after the other. Finished
 *    stages keep their real dates, running ones their expected end (pushed to today when
 *    late), and the rest start when the previous one ends, never before today. So a late
 *    stage slides everything after it.
 *  - Rough execution stages from config/scheduling.php, sized by the project's area, starting
 *    when design ends. Marked as estimates until the detailed schedule replaces them.
 */
class InitialScheduleService
{
    /**
     * @return array{
     *     start: CarbonImmutable,
     *     end: CarbonImmutable,
     *     design_end: ?CarbonImmutable,
     *     execution_end: ?CarbonImmutable,
     *     rows: list<array{group: string, name: string, start: CarbonImmutable, end: CarbonImmutable, days: int, state: string}>,
     *     needs_area: bool,
     *     needs_design_stages: bool,
     * }
     */
    public function build(Project $project, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $scope = $project->service_scope ?? ServiceScope::Execution;
        $anchor = $this->anchor($project, $today);

        $rows = [];
        $cursor = $anchor;
        $chain = ProjectSubPhase::sequentialChain($project->id)->load('phase:id,name');

        foreach ($chain as $stage) {
            [$start, $end, $state] = $this->designStage($stage, $cursor, $today);
            $rows[] = [
                'group' => $stage->phase?->name ?? 'التصميم',
                'name' => $stage->name,
                'start' => $start,
                'end' => $end,
                'days' => max(1, (int) $start->diffInDays($end)),
                'state' => $state,
            ];
            $cursor = $end;
        }

        $designEnd = $chain->isNotEmpty() ? $cursor : null;
        $executionEnd = null;
        $area = (float) $project->area_m2;
        $detailed = $scope->includesExecution() ? app(DetailedScheduleService::class)->rows($project, $today) : [];

        if ($detailed !== []) {
            // The detailed schedule, item by item, replaces the rough estimate.
            array_push($rows, ...$detailed);
            $executionEnd = collect($detailed)->max('end');
            $cursor = $cursor->max($executionEnd);
        } elseif ($scope->includesExecution() && $area > 0) {
            foreach ($this->executionStages($project) as $stage) {
                $days = max((int) $stage['min_days'], (int) ceil($stage['days_per_100m2'] * $area / 100));
                $end = $cursor->addDays($days);
                $rows[] = [
                    'group' => 'التنفيذ (مبدئي)',
                    'name' => $stage['name'],
                    'start' => $cursor,
                    'end' => $end,
                    'days' => $days,
                    'state' => 'estimate',
                ];
                $cursor = $end;
            }
            $executionEnd = $cursor;
        }

        return [
            'start' => $anchor,
            'end' => $cursor,
            'design_end' => $designEnd,
            'execution_end' => $executionEnd,
            'rows' => $rows,
            'execution_detailed' => $detailed !== [],
            'needs_area' => $scope->includesExecution() && $area <= 0 && $detailed === [],
            'needs_design_stages' => $scope->includesDesign() && $chain->isEmpty(),
        ];
    }

    private function anchor(Project $project, CarbonImmutable $today): CarbonImmutable
    {
        $date = $project->start_date ?? $project->created_at ?? $today;

        return CarbonImmutable::parse($date)->startOfDay();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    private function designStage(ProjectSubPhase $stage, CarbonImmutable $cursor, CarbonImmutable $today): array
    {
        $days = max(1, (int) ($stage->duration_days ?: 1));
        $started = $stage->start_date ? CarbonImmutable::parse($stage->start_date) : null;

        if ($stage->status === 'approved') {
            $start = $started ?? $cursor;
            $done = $stage->actual_end_date ?? $stage->approved_at;
            $end = $done ? CarbonImmutable::parse($done)->startOfDay() : $start->addDays($days);

            return [$start, $end->max($start), 'done'];
        }

        if ($started !== null && in_array($stage->status, ['in_progress', 'submitted', 'rejected'], true)) {
            $end = $stage->expected_end_date ? CarbonImmutable::parse($stage->expected_end_date) : $started->addDays($days);

            return $end->lt($today)
                ? [$started, $today, 'late']
                : [$started, $end, 'active'];
        }

        $start = $cursor->max($today);

        return [$start, $start->addDays($days), 'planned'];
    }

    /** @return list<array{name: string, days_per_100m2: float, min_days: int}> */
    private function executionStages(Project $project): array
    {
        $stages = config('scheduling.execution_stages', []);

        return $stages[$project->project_type] ?? $stages['finishing'] ?? [];
    }
}
