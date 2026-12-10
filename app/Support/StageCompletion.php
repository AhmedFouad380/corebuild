<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectSubPhase;
use App\Models\User;
use App\Services\TakeoffApprovalService;

/**
 * Stages that complete themselves when something happens elsewhere (project_sub_phases
 * .completes_on). Such a stage cannot be approved by hand before its condition is met.
 */
final class StageCompletion
{
    public const TAKEOFF_APPROVED = 'takeoff_approved';

    public const ESTIMATE_APPROVED = 'estimate_approved';

    public const SCHEDULE_APPROVED = 'schedule_approved';

    public const RULES = [
        self::TAKEOFF_APPROVED => 'اعتماد الحصر من المهندس التنفيذي والمكتب الفني',
        self::ESTIMATE_APPROVED => 'موافقة العميل على المقايسة',
        self::SCHEDULE_APPROVED => 'اعتماد الجدول الزمني التفصيلي',
    ];

    public static function isMet(Project $project, string $rule): bool
    {
        return match ($rule) {
            self::TAKEOFF_APPROVED => app(TakeoffApprovalService::class)->isApproved($project),
            self::ESTIMATE_APPROVED => $project->approved_estimate_id !== null,
            self::SCHEDULE_APPROVED => $project->schedule_approved_at !== null,
            default => true,
        };
    }

    /** The project's stages waiting for this rule, not yet approved. */
    public static function stages(Project $project, string $rule)
    {
        return ProjectSubPhase::query()
            ->whereIn('project_phase_id', $project->phases()->select('id'))
            ->where('completes_on', $rule)
            ->where('status', '!=', 'approved')
            ->get();
    }

    /**
     * Completes the stages waiting for this rule. Best effort: a stage still held back (an
     * earlier stage unapproved, a payment due) is left for later, so the event that triggered
     * it (a client approving an estimate, say) never fails because of it.
     */
    public static function complete(Project $project, string $rule, ?User $by): void
    {
        foreach (self::stages($project, $rule) as $stage) {
            if ($stage->blockingStage() || $stage->duePayment()) {
                continue;
            }

            if (in_array($stage->status, ['pending', 'rejected'], true)) {
                $stage->startWork(today()->toDateString(), max(1, (int) $stage->duration_days), userId: $by?->id);
            }

            $stage->markAsApproved($by?->id ?? $stage->approved_by ?? 1);
        }
    }

    /** The first stage waiting for this rule that is still held back, if any. */
    public static function heldBackStage(Project $project, string $rule): ?ProjectSubPhase
    {
        return self::stages($project, $rule)->first(fn (ProjectSubPhase $stage) => $stage->blockingStage() || $stage->duePayment());
    }
}
