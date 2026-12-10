<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\TakeoffApproval;
use App\Models\TakeoffSpace;
use App\Models\User;
use App\Support\StageCompletion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The takeoff is approved from two sides: the site engineer and the technical office, two
 * different people. Any change to the takeoff afterwards cancels both approvals. With both,
 * the "takeoff" stage completes and, in a design project, the BOQ can be issued.
 */
class TakeoffApprovalService
{
    public const ROLES = [
        'site' => ['label' => 'المهندس التنفيذي', 'permission' => 'approve_takeoff_site'],
        'office' => ['label' => 'المكتب الفني', 'permission' => 'approve_takeoff_office'],
    ];

    /** @return Collection<string, TakeoffApproval> keyed by role */
    public function approvals(Project $project): Collection
    {
        return TakeoffApproval::with('approver:id,name')->where('project_id', $project->id)->get()->keyBy('role');
    }

    public function isApproved(Project $project): bool
    {
        return TakeoffApproval::where('project_id', $project->id)->distinct()->count('role') === count(self::ROLES);
    }

    public function approve(Project $project, string $role, User $by): void
    {
        if (! isset(self::ROLES[$role])) {
            throw BusinessRuleException::locked('جهة اعتماد غير معروفة.');
        }

        if (! $by->can(self::ROLES[$role]['permission'])) {
            throw BusinessRuleException::locked('ليس لديك صلاحية الاعتماد كـ '.self::ROLES[$role]['label'].'.');
        }

        if (! TakeoffSpace::where('project_id', $project->id)->counted()->exists()) {
            throw BusinessRuleException::locked('استمارة الحصر فاضية.');
        }

        $drafts = TakeoffSpace::where('project_id', $project->id)->where('source', 'ai')->whereNull('reviewed_at')->count();
        if ($drafts > 0) {
            throw BusinessRuleException::locked("في {$drafts} أوضة مسودة من الذكاء الاصطناعي. أكّدها أو امسحها قبل الاعتماد.");
        }

        $other = TakeoffApproval::where('project_id', $project->id)->where('role', '!=', $role)->first();
        if ($other && (int) $other->approved_by === (int) $by->id) {
            throw BusinessRuleException::locked('الاعتماد من جهتين: لازم شخص تاني غير اللي اعتمد قبلك.');
        }

        if ($stage = StageCompletion::heldBackStage($project, StageCompletion::TAKEOFF_APPROVED)) {
            throw BusinessRuleException::locked("مرحلة [{$stage->name}] لسه مقفولة: اللي قبلها لازم يتعتمد أو دفعتها تتحصّل.");
        }

        DB::transaction(function () use ($project, $role, $by) {
            TakeoffApproval::updateOrCreate(
                ['project_id' => $project->id, 'role' => $role],
                ['approved_by' => $by->id, 'approved_at' => now()],
            );

            ProjectActivityLogger::log(
                projectId: $project->id,
                eventType: 'approved',
                title: 'اعتماد الحصر: '.self::ROLES[$role]['label'],
                description: $this->isApproved($project) ? 'الحصر اتعتمد من الجهتين.' : 'مستني اعتماد الجهة التانية.',
                userId: $by->id,
            );

            if ($this->isApproved($project)) {
                StageCompletion::complete($project, StageCompletion::TAKEOFF_APPROVED, $by);
            }
        });
    }

    public function revoke(Project $project, string $role, User $by): void
    {
        if (! $by->can(self::ROLES[$role]['permission'] ?? '')) {
            throw BusinessRuleException::locked('ليس لديك صلاحية على الاعتماد ده.');
        }

        TakeoffApproval::where('project_id', $project->id)->where('role', $role)->delete();
    }

    /** Called on any change to the takeoff: the approved quantities are no longer the same. */
    public static function invalidate(?int $projectId): void
    {
        if ($projectId === null) {
            return;
        }

        $deleted = TakeoffApproval::where('project_id', $projectId)->delete();

        if ($deleted > 0) {
            ProjectActivityLogger::log(
                projectId: $projectId,
                eventType: 'update',
                title: 'إلغاء اعتماد الحصر',
                description: 'الاستمارة اتعدلت بعد الاعتماد، فلازم تتعتمد تاني من الجهتين.',
                userId: auth()->id(),
            );
        }
    }
}
