<?php

namespace App\Services;

use App\Enums\DeliverableStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Exceptions\BusinessRuleException;
use App\Models\DesignDeliverable;
use App\Models\DesignDeliverableVersion;
use App\Models\ProjectSubPhase;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use Illuminate\Support\Facades\DB;

/**
 * The design approval loop:
 *
 *   upload a version → send it to the client → the client approves, or asks for changes
 *   → a new version (a revision) → ...
 *
 * Each deliverable has free revisions (null = unlimited). When the client asks for changes
 * with none left, the request waits for a manager (approve_extra_revision). When every
 * deliverable of a stage is approved, the stage is approved, which opens the next one.
 */
class DesignDeliverableService
{
    /**
     * Adds deliverables to a stage (the spaces of a 3D stage, for instance).
     *
     * @param  list<string>  $titles
     * @return list<DesignDeliverable>
     */
    public function addDeliverables(ProjectSubPhase $stage, array $titles): array
    {
        $titles = array_values(array_unique(array_filter(array_map('trim', $titles))));
        if ($titles === []) {
            throw BusinessRuleException::locked('اكتب اسم تسليم واحد على الأقل.');
        }

        if ($stage->status === 'approved') {
            throw BusinessRuleException::locked("المرحلة [{$stage->name}] اتعتمدت خلاص.");
        }

        $next = (int) $stage->deliverables()->max('sort_order');

        return array_map(fn (string $title) => $stage->deliverables()->create([
            'project_id' => $stage->phase->project_id,
            'title' => $title,
            'free_revisions' => $stage->free_revisions,
            'sort_order' => ++$next,
        ]), $titles);
    }

    /**
     * A new version: the first one, or a revision after the client asked for changes.
     * Uploading starts the stage if it has not started, so a locked or unpaid stage refuses it.
     *
     * @param  list<string>  $files  paths on the public disk
     * @param  array<string, string>  $fileNames  path => original name
     */
    public function addVersion(DesignDeliverable $deliverable, array $files, array $fileNames, ?string $notes, User $by, bool $send = true): DesignDeliverableVersion
    {
        if ($files === []) {
            throw BusinessRuleException::locked('ارفع ملف واحد على الأقل.');
        }

        if (! $deliverable->status->acceptsNewVersion()) {
            throw BusinessRuleException::locked(match ($deliverable->status) {
                DeliverableStatus::WithClient => 'النسخة الحالية مع العميل، استنى قراره.',
                DeliverableStatus::AwaitingExtraApproval => 'العميل طلب تعديل زيادة عن المجاني، ومستني موافقة المدير.',
                default => 'التسليم ده اتعتمد خلاص.',
            });
        }

        return DB::transaction(function () use ($deliverable, $files, $fileNames, $notes, $by, $send) {
            $stage = $deliverable->subPhase;
            if (in_array($stage->status, ['pending', 'rejected'], true)) {
                $stage->startWork(today()->toDateString(), max(1, (int) $stage->duration_days), userId: $by->id);
            }

            $last = $deliverable->versions()->max('version_no');
            $isRevision = $last !== null;
            $isExtra = $isRevision && $deliverable->free_revisions !== null
                && $deliverable->revisions_used + 1 > $deliverable->free_revisions;

            $version = $deliverable->versions()->create([
                'version_no' => ((int) $last) + 1,
                'files' => array_values($files),
                'file_names' => $fileNames,
                'notes' => $notes,
                'created_by' => $by->id,
                'is_extra_revision' => $isExtra,
            ]);

            if ($isRevision) {
                $deliverable->increment('revisions_used');
            }

            if ($send) {
                $this->send($deliverable->refresh(), $by);
            }

            return $version;
        });
    }

    public function send(DesignDeliverable $deliverable, User $by): void
    {
        $version = $deliverable->latestVersion()->first();

        if ($version === null || $version->sent_at !== null) {
            throw BusinessRuleException::locked('مفيش نسخة جديدة لسه ماتبعتتش.');
        }

        DB::transaction(function () use ($deliverable, $version, $by) {
            $version->update(['sent_at' => now(), 'sent_by' => $by->id]);
            $deliverable->update(['status' => DeliverableStatus::WithClient, 'staff_note' => null]);

            ProjectActivityLogger::log(
                projectId: $deliverable->project_id,
                eventType: 'update',
                title: "إرسال للعميل: {$deliverable->title} (نسخة {$version->version_no})",
                description: 'التسليم مستني موافقة العميل أو طلب تعديل من البوابة.',
                userId: $by->id,
            );

            $project = $deliverable->project;
            Notifier::send(NotificationType::DesignSentToClient, Recipients::client(),
                title: "عندك تصميم جديد مستني موافقتك: {$deliverable->title}",
                body: "نسخة {$version->version_no}. راجعها ووافق أو اطلب تعديل.",
                url: Links::clientProject($project), project: $project, actor: $by);
            Notifier::send(NotificationType::DesignSentToClient, Recipients::staff()->projectTeam(),
                title: "اتبعت للعميل: {$deliverable->title} (نسخة {$version->version_no})",
                url: Links::project($project, 'design'), project: $project, actor: $by, level: NotificationLevel::Info);
        });
    }

    /**
     * The client's decision on the version with them: approve, or ask for changes (with a
     * comment). Staff with manage_design_deliverables may record it on the client's behalf.
     */
    public function decide(DesignDeliverable $deliverable, bool $approve, ?string $comment, User $by, ?string $ip = null): void
    {
        if ($deliverable->status !== DeliverableStatus::WithClient) {
            throw BusinessRuleException::locked('التسليم ده مش مستني قرار العميل.');
        }

        if (! $deliverable->isClientOf($by) && ! $by->can('manage_design_deliverables')) {
            throw BusinessRuleException::locked('القرار ده للعميل بتاع المشروع.');
        }

        if (! $approve && blank($comment)) {
            throw BusinessRuleException::locked('اكتب التعديلات المطلوبة.');
        }

        DB::transaction(function () use ($deliverable, $approve, $comment, $by, $ip) {
            $deliverable->latestVersion()->first()->update([
                'client_decision' => $approve ? 'approved' : 'changes_requested',
                'client_comment' => $comment,
                'decided_at' => now(),
                'decided_by' => $by->id,
                'decided_ip' => $ip,
            ]);

            $status = match (true) {
                $approve => DeliverableStatus::Approved,
                $deliverable->revisionsLeft() === 0 => DeliverableStatus::AwaitingExtraApproval,
                default => DeliverableStatus::ChangesRequested,
            };
            $deliverable->update(['status' => $status]);

            ProjectActivityLogger::log(
                projectId: $deliverable->project_id,
                eventType: $approve ? 'approved' : 'update',
                title: ($approve ? 'العميل وافق على: ' : 'العميل طلب تعديل على: ').$deliverable->title
                    .($deliverable->isClientOf($by) ? '' : ' (اتسجل بالنيابة عنه)'),
                description: $comment,
                userId: $by->id,
            );

            if ($approve) {
                $this->approveStageWhenDone($deliverable->subPhase, $by);
            }

            $this->notifyDecision($deliverable, $status, $comment, $by);
        });
    }

    /**
     * Staff approve the latest version themselves, without waiting for the client to open the
     * portal: a version not sent yet is sent first, so the client still sees what was approved.
     */
    public function approveOnBehalf(DesignDeliverable $deliverable, User $by, ?string $note = null): void
    {
        if (! $by->can('manage_design_deliverables')) {
            throw BusinessRuleException::locked('الاعتماد بالنيابة عن العميل محتاج صلاحية إدارة تسليمات التصميم.');
        }

        $version = $deliverable->latestVersion()->first();
        if ($version === null) {
            throw BusinessRuleException::locked('ارفع نسخة الأول.');
        }

        DB::transaction(function () use ($deliverable, $version, $by, $note) {
            if ($version->sent_at === null) {
                $this->send($deliverable, $by);
            }

            $this->decide($deliverable->refresh(), true, filled($note) ? $note : 'اتعتمدت من الإدارة.', $by);
        });
    }

    private function notifyDecision(DesignDeliverable $deliverable, DeliverableStatus $status, ?string $comment, User $by): void
    {
        $project = $deliverable->project;
        $onBehalf = $deliverable->isClientOf($by) ? '' : " (سجّله {$by->name})";
        $url = Links::project($project, 'design');

        match ($status) {
            DeliverableStatus::Approved => Notifier::send(NotificationType::DesignApproved,
                Recipients::staff()->permission('manage_design_deliverables')->projectTeam(),
                title: "العميل وافق على: {$deliverable->title}{$onBehalf}", body: $comment, url: $url, project: $project, actor: $by),
            DeliverableStatus::AwaitingExtraApproval => Notifier::send(NotificationType::DesignExtraRevisionRequested,
                Recipients::staff()->permission('approve_extra_revision')->projectTeam(),
                title: "العميل طلب تعديل زيادة عن المجاني: {$deliverable->title}",
                body: "التعديلات المجانية خلصت ({$deliverable->revisionsLabel()}). المطلوب: {$comment}", url: $url, project: $project, actor: $by),
            default => Notifier::send(NotificationType::DesignChangesRequested,
                Recipients::staff()->permission('manage_design_deliverables')->projectTeam(),
                title: "العميل طلب تعديل على: {$deliverable->title}{$onBehalf}", body: $comment, url: $url, project: $project, actor: $by),
        };
    }

    /** A manager allows one more revision beyond the free ones. */
    public function approveExtraRevision(DesignDeliverable $deliverable, User $by): void
    {
        $this->assertAwaitingExtra($deliverable, $by);

        $deliverable->update([
            'status' => DeliverableStatus::ChangesRequested,
            'extra_revisions_approved' => $deliverable->extra_revisions_approved + 1,
        ]);
        $deliverable->latestVersion()->first()->update(['extra_approved_by' => $by->id, 'extra_approved_at' => now()]);

        ProjectActivityLogger::log(
            projectId: $deliverable->project_id,
            eventType: 'approved',
            title: "موافقة على تعديل زيادة: {$deliverable->title}",
            description: 'المدير وافق على تعديل زيادة عن المجاني.',
            userId: $by->id,
        );
    }

    /** A manager refuses the extra revision: the version goes back to the client to decide on as it is. */
    public function rejectExtraRevision(DesignDeliverable $deliverable, User $by, string $note): void
    {
        $this->assertAwaitingExtra($deliverable, $by);

        if (blank($note)) {
            throw BusinessRuleException::locked('اكتب السبب للعميل.');
        }

        DB::transaction(function () use ($deliverable, $by, $note) {
            $deliverable->latestVersion()->first()->update([
                'client_decision' => null,
                'decided_at' => null,
                'decided_by' => null,
                'decided_ip' => null,
            ]);
            $deliverable->update(['status' => DeliverableStatus::WithClient, 'staff_note' => $note]);

            ProjectActivityLogger::log(
                projectId: $deliverable->project_id,
                eventType: 'rejected',
                title: "رفض تعديل زيادة: {$deliverable->title}",
                description: $note,
                userId: $by->id,
            );
        });
    }

    private function assertAwaitingExtra(DesignDeliverable $deliverable, User $by): void
    {
        if (! $by->can('approve_extra_revision')) {
            throw BusinessRuleException::locked('الموافقة على التعديل الزيادة للمدير.');
        }

        if ($deliverable->status !== DeliverableStatus::AwaitingExtraApproval) {
            throw BusinessRuleException::locked('التسليم ده مش مستني موافقة على تعديل زيادة.');
        }
    }

    private function approveStageWhenDone(ProjectSubPhase $stage, User $by): void
    {
        $open = $stage->deliverables()->where('status', '!=', DeliverableStatus::Approved->value)->exists();

        if (! $open && $stage->status !== 'approved') {
            $stage->markAsApproved($by->id);
        }
    }
}
