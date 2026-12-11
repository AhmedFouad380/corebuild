<?php

namespace App\Services;

use App\Enums\ServiceScope;
use App\Exceptions\BusinessRuleException;
use App\Models\BudgetLine;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "بدء التنفيذ": a design project moves on to execution in the same record. The execution
 * template's phases are added after the design phases, the BOQ items and their budget lines
 * are linked to the execution stages, and the approved detailed schedule moves to the real
 * start date (still approved).
 */
class ExecutionHandoverService
{
    /** @return list<string> what still stands in the way; empty when ready */
    public function blockers(Project $project): array
    {
        $blockers = [];

        if (! $project->service_scope?->includesDesign()) {
            return ['المشروع ده تنفيذ من الأول، مفيهوش مرحلة تصميم يتحول منها.'];
        }

        if ($project->execution_started_at !== null) {
            return ['التنفيذ بدأ خلاص يوم '.$project->execution_started_at->format('d/m/Y').'.'];
        }

        $open = ProjectSubPhase::sequentialChain($project->id)->where('status', '!=', 'approved');
        if ($open->isNotEmpty()) {
            $blockers[] = 'مراحل التصميم لسه متعتمدتش: '.$open->pluck('name')->join('، ').'.';
        }

        if ($project->approved_estimate_id === null) {
            $blockers[] = 'العميل لسه موافقش على المقايسة.';
        }

        if ($project->schedule_approved_at === null) {
            $blockers[] = 'الجدول الزمني التفصيلي لسه متعتمدش.';
        }

        return $blockers;
    }

    /**
     * Starts execution. A project whose execution phases were built from the estimate needs no
     * template; otherwise the template's phases are added (projects from before the builder).
     */
    public function start(Project $project, ?ProjectTemplate $template, CarbonImmutable $start, User $by): void
    {
        if (! $by->can('clone_templates') || ! $by->can('edit_projects')) {
            throw BusinessRuleException::locked('ليس لديك صلاحية بدء التنفيذ.');
        }

        if ($blockers = $this->blockers($project)) {
            throw BusinessRuleException::locked(implode(' ', $blockers));
        }

        $builder = app(ExecutionPhasesBuilder::class);
        $built = $builder->hasGeneratedPhases($project);

        if (! $built && $template === null) {
            throw BusinessRuleException::locked('مراحل التنفيذ لسه ما اتبنتش من المقايسة. ابنيها من تاب المراحل، أو اختار قالب.');
        }

        if (! $built && $template->service_scope === ServiceScope::Design) {
            throw BusinessRuleException::locked('اختار قالب تنفيذ، مش قالب تصميم.');
        }

        DB::transaction(function () use ($project, $template, $start, $by, $built, $builder) {
            if (! $built) {
                app(ProjectCloneService::class)->cloneTemplateToProject($project, $template);
            }

            $linked = $this->linkItems($project);
            $this->shiftSchedule($project, $start);
            $builder->syncDates($project);

            $project->forceFill([
                'service_scope' => ServiceScope::DesignExecution,
                'execution_started_at' => $start->toDateString(),
                'status' => 'in_progress',
                'expected_end_date' => app(DetailedScheduleService::class)->end($project)?->subDay()->toDateString() ?? $project->expected_end_date,
            ])->save();

            ProjectActivityLogger::log(
                projectId: $project->id,
                eventType: 'update',
                title: 'بدء التنفيذ',
                description: ($built
                    ? 'مراحل التنفيذ المبنية من المقايسة اتنقلت لتاريخ البداية الحقيقي.'
                    : "مراحل التنفيذ من قالب [{$template->name}] اتضافت بعد التصميم، و{$linked} بند اتربط بمرحلته.")
                    ." بداية التنفيذ: {$start->format('d/m/Y')}.",
                userId: $by->id,
            );
        });
    }

    /** Items (and their budget lines) without a stage get the execution stage made for them. */
    private function linkItems(Project $project): int
    {
        $items = app(ProjectItemsService::class);
        $linked = 0;

        $project->items()->whereNull('project_sub_phase_id')->with('workItem.subPhaseTemplate')->get()
            ->each(function (ProjectItem $item) use ($project, $items, &$linked) {
                $subPhaseId = $item->workItem ? $items->suggestSubPhaseId($project, $item->workItem) : null;
                if ($subPhaseId === null) {
                    return;
                }

                // Quietly: linking a stage changes neither cost nor schedule.
                $item->forceFill(['project_sub_phase_id' => $subPhaseId])->saveQuietly();
                BudgetLine::where('project_item_id', $item->id)->whereNull('project_sub_phase_id')
                    ->update(['project_sub_phase_id' => $subPhaseId]);
                $linked++;
            });

        return $linked;
    }

    /** Moves the approved schedule as a block so it starts on the real start date. */
    private function shiftSchedule(Project $project, CarbonImmutable $start): void
    {
        $scheduled = $project->items()->whereNotNull('planned_start')->get();
        $first = $scheduled->min('planned_start');

        if ($first === null) {
            return;
        }

        $days = (int) CarbonImmutable::parse($first)->diffInDays($start, false);
        if ($days === 0) {
            return;
        }

        // Quietly: the same schedule moved as a whole stays approved.
        $scheduled->each(function (ProjectItem $item) use ($days) {
            $item->planned_start = $item->planned_start->copy()->addDays($days);
            $item->saveQuietly();
        });
    }
}
