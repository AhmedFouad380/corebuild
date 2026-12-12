<?php

namespace App\Models;

use App\Enums\DeliverableStatus;
use App\Exceptions\BusinessRuleException;
use App\Services\CraftsmanPaymentService;
use App\Services\ProjectActivityLogger;
use App\Support\StageCompletion;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class ProjectSubPhase extends Model
{
    use LogsProjectActivity, SoftDeletes;

    protected $fillable = [
        'project_phase_id',
        'project_item_id',
        'assigned_to',
        'name',
        'description',
        'weight',
        'order_index',
        'requires_client_approval',
        'free_revisions',
        'per_space',
        'completes_on',
        'start_date',
        'duration_days',
        'expected_end_date',
        'actual_end_date',
        'action_type',
        'status',
        'is_completed',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'order_index' => 'integer',
        'requires_client_approval' => 'boolean',
        'free_revisions' => 'integer',
        'per_space' => 'boolean',
        'duration_days' => 'integer',
        'start_date' => 'date',
        'expected_end_date' => 'date',
        'actual_end_date' => 'date',
        'is_completed' => 'boolean',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /** Statuses that mean work on the stage has begun. */
    public const STARTED_STATUSES = ['in_progress', 'submitted', 'approved'];

    protected static function booted(): void
    {
        // Gates on a stage that is about to start, be submitted or be approved. On `saving`,
        // which fires before `updating`, so a refused change leaves no activity log entry.
        static::saving(function (ProjectSubPhase $subPhase) {
            if (! $subPhase->exists || ! $subPhase->isDirty('status') || ! in_array($subPhase->status, self::STARTED_STATUSES, true)) {
                return;
            }

            // In a sequential phase (design stages), every earlier stage must be approved.
            if ($blocker = $subPhase->blockingStage()) {
                throw BusinessRuleException::locked(
                    "المرحلة [{$subPhase->name}] مقفولة: لازم [{$blocker->name}] تتعتمد الأول."
                );
            }

            // A stage the client approves is approved through its deliverables, all of them.
            if ($subPhase->status === 'approved' && $subPhase->requires_client_approval) {
                $deliverables = $subPhase->deliverables()->get();

                if ($deliverables->isEmpty() || $deliverables->contains(fn ($d) => $d->status !== DeliverableStatus::Approved)) {
                    throw BusinessRuleException::locked(
                        "المرحلة [{$subPhase->name}] بتتعتمد بموافقة العميل على كل تسليماتها."
                    );
                }
            }

            // A stage that completes itself (takeoff approved, estimate approved...) waits for that.
            if ($subPhase->status === 'approved' && $subPhase->completes_on
                && ! StageCompletion::isMet($subPhase->phase->project, $subPhase->completes_on)) {
                throw BusinessRuleException::locked(sprintf(
                    'المرحلة [%s] بتتعتمد أوتوماتيك بعد %s.',
                    $subPhase->name,
                    StageCompletion::RULES[$subPhase->completes_on] ?? $subPhase->completes_on,
                ));
            }

            // A stage with a payment milestone waits for it, unless someone allowed it in writing.
            if ($subPhase->getOriginal('status') === 'pending' && ($due = $subPhase->duePayment())) {
                throw BusinessRuleException::locked(sprintf(
                    'المرحلة [%s] مستنية تحصيل دفعة [%s] بمبلغ %s ج.م.',
                    $subPhase->name,
                    $due->title,
                    number_format((float) $due->amount, 2),
                ));
            }
        });
    }

    /**
     * The sub-phases of a project's sequential phases, in the order they must be done:
     * by phase order, then by sub-phase order.
     *
     * @return Collection<int, ProjectSubPhase>
     */
    public static function sequentialChain(int $projectId): Collection
    {
        return static::query()
            ->select('project_sub_phases.*')
            ->join('project_phases', 'project_phases.id', '=', 'project_sub_phases.project_phase_id')
            ->where('project_phases.project_id', $projectId)
            ->where('project_phases.is_sequential', true)
            ->whereNull('project_phases.deleted_at')
            ->orderBy('project_phases.order_index')
            ->orderBy('project_phases.id')
            ->orderBy('project_sub_phases.order_index')
            ->orderBy('project_sub_phases.id')
            ->get();
    }

    /**
     * Locked stages of a project, keyed by sub-phase id, with the earliest unapproved stage
     * that holds each one back. One query for a whole table.
     *
     * Stages the client approves (2D, 3D, full 2D) run in parallel: they wait only for the
     * internal stages before them (the site visit), not for each other. Every other stage
     * (takeoff, estimate...) still waits for all the stages before it.
     *
     * @return array<int, ProjectSubPhase>
     */
    public static function locksFor(int $projectId): array
    {
        $locks = [];
        $blocker = null;          // earliest unapproved stage
        $internalBlocker = null;  // earliest unapproved stage that is internal, or locked itself

        foreach (static::sequentialChain($projectId) as $stage) {
            $holder = $stage->requires_client_approval ? $internalBlocker : $blocker;

            if ($holder !== null) {
                $locks[$stage->id] = $holder;
            }

            if ($stage->status !== 'approved') {
                $blocker ??= $stage;

                if (! $stage->requires_client_approval || $holder !== null) {
                    $internalBlocker ??= $stage;
                }
            }
        }

        return $locks;
    }

    public function deliverables()
    {
        return $this->hasMany(DesignDeliverable::class)->orderBy('sort_order')->orderBy('id');
    }

    public function paymentMilestones()
    {
        return $this->hasMany(ProjectPaymentMilestone::class);
    }

    /** The first payment this stage still waits for (unpaid and not overridden). */
    public function duePayment(): ?ProjectPaymentMilestone
    {
        return $this->paymentMilestones()->due()->orderBy('sort_order')->first();
    }

    /**
     * Stages of a project waiting for a payment, keyed by sub-phase id. Only stages not
     * started yet are held back. One query for a whole table.
     *
     * @return array<int, ProjectPaymentMilestone>
     */
    public static function paymentLocksFor(int $projectId): array
    {
        return ProjectPaymentMilestone::query()
            ->where('project_id', $projectId)
            ->due()
            ->whereHas('subPhase', fn (Builder $q) => $q->where('status', 'pending'))
            ->orderBy('sort_order')
            ->get()
            ->unique('project_sub_phase_id')
            ->keyBy('project_sub_phase_id')
            ->all();
    }

    /** The earliest unapproved stage before this one in its project's chain, if any. */
    public function blockingStage(): ?self
    {
        $phase = $this->phase;

        if (! $phase?->is_sequential) {
            return null;
        }

        return static::locksFor($phase->project_id)[$this->id] ?? null;
    }

    /**
     * Sub-phases a user may see inside a project. Users with view_all_subphases see every
     * sub-phase; others (workers) only see those assigned to them, or in a phase they
     * supervise. Project-level visibility is checked separately (Project::scopeVisibleTo).
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null || $user->can('view_all_subphases')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where($this->qualifyColumn('assigned_to'), $user->id)
                ->orWhereHas('phase', fn (Builder $phase) => $phase->where('supervisor_id', $user->id));
        });
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->can('view_all_subphases')
            || (int) $this->assigned_to === $user->id
            || (int) $this->phase?->supervisor_id === $user->id;
    }

    public function phase()
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function questions()
    {
        return $this->hasMany(ProjectSubPhaseQuestion::class)->orderBy('order_index');
    }

    public function submissions()
    {
        return $this->hasMany(SubPhaseSubmission::class)->latest();
    }

    public function latestSubmission()
    {
        return $this->hasOne(SubPhaseSubmission::class)->latestOfMany();
    }

    /**
     * Mark as approved and recalculate
     */
    public function markAsApproved(int $approverId): void
    {
        $this->update([
            'status' => 'approved',
            'is_completed' => true,
            'approved_by' => $approverId,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        $this->phase->recalculateProgress();

        // The craftsmen booked on this work are owed it now (less the retention until handover).
        app(CraftsmanPaymentService::class)->onSubPhaseApproved($this);

        ProjectActivityLogger::log(
            projectId: $this->phase->project_id,
            eventType: 'approved',
            title: "اعتماد البند التنفيذي: {$this->name}",
            description: "تم اعتماد البند بنجاح من قبل المشرف، واحتساب وزنه ({$this->weight}%) في تقدم المرحلة والمشروع.",
            properties: [
                'sub_phase_id' => $this->id,
                'sub_phase_name' => $this->name,
                'phase_name' => $this->phase->name,
                'weight' => $this->weight,
            ],
            userId: $approverId
        );
    }

    /**
     * Start work on this sub-phase
     */
    public function startWork(string $startDate, int $durationDays, ?int $assignedTo = null, ?int $userId = null): void
    {
        $start = Carbon::parse($startDate);
        $expectedEnd = (clone $start)->addDays($durationDays);

        $updateData = [
            'status' => 'in_progress',
            'start_date' => $start->toDateString(),
            'duration_days' => $durationDays,
            'expected_end_date' => $expectedEnd->toDateString(),
        ];

        if ($assignedTo) {
            $updateData['assigned_to'] = $assignedTo;
        }

        $this->update($updateData);

        // Update main phase status if pending
        if ($this->phase && $this->phase->status === 'pending') {
            $this->phase->update([
                'status' => 'in_progress',
                'start_date' => $this->phase->start_date ?: $start->toDateString(),
            ]);
        }

        // Update project status if planned
        if ($this->phase?->project && $this->phase->project->status === 'planned') {
            $this->phase->project->update([
                'status' => 'in_progress',
                'start_date' => $this->phase->project->start_date ?: $start->toDateString(),
            ]);
        }

        ProjectActivityLogger::log(
            projectId: $this->phase->project_id,
            eventType: 'update',
            title: "بدء العمل على بند: {$this->name}",
            description: "تم بدء التنفيذ بتاريخ {$start->format('Y-m-d')} بمدة محددة ({$durationDays} أيام) وموعد تسليم متوقع: {$expectedEnd->format('Y-m-d')}.",
            properties: [
                'sub_phase_id' => $this->id,
                'sub_phase_name' => $this->name,
                'start_date' => $start->toDateString(),
                'duration_days' => $durationDays,
                'expected_end_date' => $expectedEnd->toDateString(),
            ],
            userId: $userId ?? auth()->id()
        );
    }

    /**
     * Calculate live schedule/delay status
     */
    public function getScheduleStatus(): array
    {
        if ($this->status === 'approved' || $this->is_completed) {
            $isDelayedOnApproval = $this->expected_end_date && $this->approved_at && $this->approved_at->isAfter($this->expected_end_date->endOfDay());

            return [
                'code' => 'completed',
                'label' => $isDelayedOnApproval ? '✅ مكتمل (بتأخير)' : '✅ مكتمل في الموعد',
                'badge' => $isDelayedOnApproval ? 'مكتمل بعد الموعد' : 'مكتمل في الموعد',
                'color' => $isDelayedOnApproval ? 'warning' : 'success',
                'is_delayed' => false,
            ];
        }

        if ($this->status === 'in_progress' || $this->status === 'submitted') {
            if (! $this->expected_end_date) {
                return [
                    'code' => 'in_progress',
                    'label' => '🔨 جاري العمل',
                    'badge' => 'قيد التنفيذ',
                    'color' => 'info',
                    'is_delayed' => false,
                ];
            }

            $today = Carbon::today();
            $expected = $this->expected_end_date;

            if ($today->isAfter($expected)) {
                $days = $today->diffInDays($expected);

                return [
                    'code' => 'delayed',
                    'label' => "🔴 متأخر {$days} يوم",
                    'badge' => "متأخر {$days} يوم عن الموعد",
                    'color' => 'danger',
                    'is_delayed' => true,
                    'delayed_days' => $days,
                ];
            }

            if ($today->equalTo($expected)) {
                return [
                    'code' => 'due_today',
                    'label' => '⚠️ موعد التسليم اليوم',
                    'badge' => 'يجب التسليم اليوم',
                    'color' => 'warning',
                    'is_delayed' => false,
                ];
            }

            $daysLeft = $today->diffInDays($expected);

            return [
                'code' => 'on_track',
                'label' => "🟢 متبقي {$daysLeft} يوم",
                'badge' => "متبقي {$daysLeft} يوم",
                'color' => 'success',
                'is_delayed' => false,
                'days_left' => $daysLeft,
            ];
        }

        return [
            'code' => 'pending',
            'label' => '⚪ لم يبدأ بعد',
            'badge' => 'لم يبدأ',
            'color' => 'gray',
            'is_delayed' => false,
        ];
    }

    /** The project item this execution stage was built for (ExecutionPhasesBuilder). */
    public function projectItem()
    {
        return $this->belongsTo(ProjectItem::class);
    }
}
