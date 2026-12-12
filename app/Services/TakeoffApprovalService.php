<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\TakeoffApproval;
use App\Models\TakeoffSpace;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use App\Support\StageCompletion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The takeoff is approved from two sides: the site engineer and the technical office. One
 * user holding both permissions may approve both sides. Any change to the takeoff afterwards cancels both approvals. With both,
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

        // Drafts first: a takeoff made only of unconfirmed AI drafts would otherwise read as "empty".
        $drafts = TakeoffSpace::where('project_id', $project->id)->where('source', 'ai')->whereNull('reviewed_at')->count();
        if ($drafts > 0) {
            throw BusinessRuleException::locked("في {$drafts} أوضة مسودة من الذكاء الاصطناعي. أكّدها (زرار \"تأكيد\" في صف الأوضة) أو امسحها قبل الاعتماد.");
        }

        if (! TakeoffSpace::where('project_id', $project->id)->counted()->exists()) {
            throw BusinessRuleException::locked('استمارة الحصر فاضية.');
        }

        if ($stage = StageCompletion::heldBackStage($project, StageCompletion::TAKEOFF_APPROVED)) {
            throw BusinessRuleException::locked("مرحلة [{$stage->name}] لسه مقفولة: اللي قبلها لازم يتعتمد أو دفعتها تتحصّل.");
        }

        DB::transaction(function () use ($project, $role, $by) {
            TakeoffApproval::updateOrCreate(
                ['project_id' => $project->id, 'role' => $role],
                ['approved_by' => $by->id, 'approved_at' => now()],
            );

            $approved = $this->isApproved($project);
            $applied = $approved ? app(TakeoffService::class)->applyAll($project) : null;

            ProjectActivityLogger::log(
                projectId: $project->id,
                eventType: 'approved',
                title: 'اعتماد الحصر: '.self::ROLES[$role]['label'],
                description: $approved
                    ? "الحصر اتعتمد من الجهتين. بنود المشروع: اتضاف {$applied['added']} واتحدث {$applied['updated']}"
                        .($applied['skipped'] ? '، ومتحدثوش لأنهم متكررين: '.implode('، ', $applied['skipped']) : '').'.'
                    : 'مستني اعتماد الجهة التانية.',
                userId: $by->id,
            );

            if ($approved) {
                StageCompletion::complete($project, StageCompletion::TAKEOFF_APPROVED, $by);

                Notifier::send(NotificationType::TakeoffApproved, Recipients::staff()->permission('create_estimates')->projectTeam(),
                    title: 'الحصر اتعتمد من الجهتين: المقايسة جاهزة للإصدار',
                    body: "بنود المشروع: اتضاف {$applied['added']} واتحدث {$applied['updated']}.",
                    url: Links::project($project, 'takeoff'), project: $project, actor: $by);
            } else {
                $other = $role === 'site' ? 'office' : 'site';
                Notifier::send(NotificationType::TakeoffAwaitingOtherSide, Recipients::staff()->permission(self::ROLES[$other]['permission']),
                    title: 'الحصر مستني اعتمادك كـ '.self::ROLES[$other]['label'],
                    body: self::ROLES[$role]['label']." اعتمده ({$by->name}).",
                    url: Links::project($project, 'takeoff'), project: $project, actor: $by);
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

        $approvedBy = TakeoffApproval::where('project_id', $projectId)->pluck('approved_by')->all();
        $deleted = TakeoffApproval::where('project_id', $projectId)->delete();

        if ($deleted > 0) {
            $project = Project::find($projectId);
            Notifier::send(NotificationType::TakeoffApprovalRevoked, Recipients::staff()->users(...$approvedBy)->projectTeam(),
                title: 'اعتماد الحصر اتلغى',
                body: 'الاستمارة اتعدلت بعد الاعتماد، ولازم تتعتمد تاني من الجهتين.',
                url: $project ? Links::project($project, 'takeoff') : null, project: $project);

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
