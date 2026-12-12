<?php

namespace App\Services;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\DeliverableStatus;
use App\Enums\EstimateStatus;
use App\Enums\MaterialRequestStatus;
use App\Filament\Resources\ProjectResource\RelationManagers;
use App\Filament\Resources\ProjectResource\Support\ProjectSections;
use App\Models\CraftsmanAssignment;
use App\Models\CraftsmanPayment;
use App\Models\DesignDeliverable;
use App\Models\Estimate;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectItem;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectSubPhase;
use App\Models\TakeoffSpace;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What needs attention in one project right now, worked out from its data (not from the
 * notifications): late supply, a schedule waiting for approval, expenses to review, design
 * waiting on someone... Each alert names its section, and only shows to a user who can open it.
 */
class ProjectAlerts
{
    public const DANGER = 'danger';

    public const WARNING = 'warning';

    public const INFO = 'info';

    /**
     * @return list<array{level: string, icon: string, title: string, detail: ?string, section: string, url: string}>
     *                                                                                                                most urgent first
     */
    public function for(Project $project, User $user, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $visible = ProjectSections::visibleManagers($project);
        $alerts = [];

        $add = function (string $level, string $icon, string $title, ?string $detail, string $section, ?string $manager = null) use (&$alerts, $visible, $project): void {
            if (! array_key_exists($section, $visible)) {
                return;
            }

            if ($manager !== null && ! in_array($manager, $visible[$section], true)) {
                return;
            }

            $alerts[] = [
                'level' => $level,
                'icon' => $icon,
                'title' => $title,
                'detail' => $detail,
                'section' => $section,
                'url' => ProjectSections::url($project, $section, $manager),
            ];
        };

        $this->design($project, $user, $add);
        $this->takeoff($project, $add);
        $this->execution($project, $user, $today, $add);
        $this->supply($project, $user, $today, $add);
        $this->accounts($project, $user, $add);

        $rank = [self::DANGER => 0, self::WARNING => 1, self::INFO => 2];
        usort($alerts, fn (array $a, array $b): int => $rank[$a['level']] <=> $rank[$b['level']]);

        return $alerts;
    }

    /** @return array<string, int> section => alerts that need doing (danger or warning) */
    public function countsBySection(array $alerts): array
    {
        $counts = [];

        foreach ($alerts as $alert) {
            if ($alert['level'] !== self::INFO) {
                $counts[$alert['section']] = ($counts[$alert['section']] ?? 0) + 1;
            }
        }

        return $counts;
    }

    protected function design(Project $project, User $user, callable $add): void
    {
        $counts = DesignDeliverable::query()
            ->where('project_id', $project->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        $count = fn (DeliverableStatus $status): int => (int) ($counts[$status->value] ?? 0);

        if ($n = $count(DeliverableStatus::AwaitingExtraApproval)) {
            $add($user->can('approve_extra_revision') ? self::DANGER : self::WARNING, 'heroicon-o-hand-raised',
                "{$n} طلب تعديل زيادة مستني موافقة المدير", 'العميل طلب تعديل بعد ما خلصت التعديلات المجانية.', 'design');
        }

        if ($n = $count(DeliverableStatus::ChangesRequested)) {
            $add(self::WARNING, 'heroicon-o-arrow-path', "العميل طلب تعديل على {$n} تسليم", 'ارفع نسخة جديدة وابعتها.', 'design');
        }

        if ($n = $count(DeliverableStatus::WithClient)) {
            $add(self::INFO, 'heroicon-o-paper-airplane', "{$n} تسليم مستني رد العميل", 'تقدر تعتمده بالنيابة عنه لو وافق برا السيستم.', 'design');
        }
    }

    protected function takeoff(Project $project, callable $add): void
    {
        $unreviewed = TakeoffSpace::query()->where('project_id', $project->id)->where('source', 'ai')->whereNull('reviewed_at')->count();

        if ($unreviewed > 0) {
            $add(self::WARNING, 'heroicon-o-sparkles', "{$unreviewed} فراغ من تحليل الرسومات مستني مراجعة",
                'راجع مقاساتها قبل اعتماد الحصر.', 'takeoff', RelationManagers\TakeoffSpacesRelationManager::class);
        }

        $estimate = Estimate::query()->where('project_id', $project->id)
            ->whereIn('status', [EstimateStatus::Issued, EstimateStatus::Sent, EstimateStatus::RevisionRequested])
            ->latest('id')
            ->first();

        if ($estimate !== null) {
            [$level, $title, $detail] = match ($estimate->status) {
                EstimateStatus::Issued => [self::WARNING, "المقايسة v{$estimate->version} مقفولة ومستنية تتبعت للعميل", null],
                EstimateStatus::Sent => [self::INFO, "المقايسة v{$estimate->version} مع العميل", 'مستنيين موافقته أو طلب تعديل.'],
                default => [self::WARNING, "العميل طلب تعديل على المقايسة v{$estimate->version}", 'اعمل نسخة جديدة بعد التعديل.'],
            };

            $add($level, 'heroicon-o-document-text', $title, $detail, 'takeoff', RelationManagers\EstimatesRelationManager::class);
        }
    }

    protected function execution(Project $project, User $user, CarbonImmutable $today, callable $add): void
    {
        $subPhases = ProjectSubPhase::query()->whereIn('project_phase_id', $project->phases()->select('id'));

        $late = (clone $subPhases)->whereIn('status', ['in_progress', 'submitted'])
            ->whereDate('expected_end_date', '<', $today)
            ->count();

        if ($late > 0) {
            $add(self::DANGER, 'heroicon-o-exclamation-triangle', "{$late} بند متأخر عن ميعاده", 'ميعاد تسليمه فات وهو لسه شغال.',
                'execution', RelationManagers\SubPhasesRelationManager::class);
        }

        $submitted = (clone $subPhases)->where('status', 'submitted')->count();

        if ($submitted > 0 && $user->can('approve_subphases')) {
            $add(self::WARNING, 'heroicon-o-clipboard-document-check', "{$submitted} بند اتسلّم ومستني مراجعتك", null,
                'execution', RelationManagers\SubPhasesRelationManager::class);
        }

        if ($project->schedule_approved_at === null && $user->can('manage_project_schedule')
            && ProjectItem::query()->where('project_id', $project->id)->whereNotNull('planned_start')->exists()) {
            $add(self::WARNING, 'heroicon-o-calendar-days', 'الجدول الزمني التفصيلي مستني اعتماد',
                'بعد الاعتماد طلبات التوريد بتتعمل لوحدها بمواعيدها.', 'execution', RelationManagers\ScheduleRelationManager::class);
        }

        if ($user->can('view_craftsman_assignments')) {
            $lateCrew = CraftsmanAssignment::query()->where('project_id', $project->id)
                ->whereIn('status', CraftsmanAssignmentStatus::occupying())
                ->whereDate('end_date', '<', $today)
                ->count();

            if ($lateCrew > 0) {
                $add(self::WARNING, 'heroicon-o-user-group', "{$lateCrew} صنايعي عدّى المدة المتفق عليها", null,
                    'execution', RelationManagers\CraftsmanAssignmentsRelationManager::class);
            }
        }
    }

    protected function supply(Project $project, User $user, CarbonImmutable $today, callable $add): void
    {
        $open = MaterialRequest::query()->where('project_id', $project->id)
            ->whereIn('status', [MaterialRequestStatus::Draft, MaterialRequestStatus::Submitted, MaterialRequestStatus::Approved]);

        $overdue = (clone $open)->whereDate('needed_by_date', '<', $today)->count();

        if ($overdue > 0) {
            $add(self::DANGER, 'heroicon-o-truck', "{$overdue} طلب توريد فات ميعاده ولسه متشراش", null,
                'supply', RelationManagers\MaterialRequestsRelationManager::class);
        }

        $soon = (clone $open)->whereDate('needed_by_date', '>=', $today)
            ->whereDate('needed_by_date', '<=', $today->addDays(SupplyPlanService::ENGINEER_DAYS));
        $soonCount = (clone $soon)->count();

        if ($soonCount > 0) {
            $first = CarbonImmutable::parse((clone $soon)->min('needed_by_date'));
            $add(self::WARNING, 'heroicon-o-shopping-cart', "{$soonCount} طلب توريد لازم يتشري خلال ".SupplyPlanService::ENGINEER_DAYS.' أيام',
                'أقربهم يوم '.$first->format('d/m'), 'supply', RelationManagers\MaterialRequestsRelationManager::class);
        }

        $unconfirmed = (clone $open)->where('status', MaterialRequestStatus::Draft)->where('auto_generated', true)
            ->where(fn ($q) => $q->whereNull('needed_by_date')->orWhereDate('needed_by_date', '>', $today->addDays(SupplyPlanService::ENGINEER_DAYS)))
            ->count();

        if ($unconfirmed > 0) {
            $add(self::INFO, 'heroicon-o-calendar', "{$unconfirmed} طلب توريد من الجدول مستني تأكيد المهندس", null,
                'supply', RelationManagers\MaterialRequestsRelationManager::class);
        }

        $toApprove = (clone $open)->where('status', MaterialRequestStatus::Submitted)->count();

        if ($toApprove > 0 && $user->can('approve_material_requests')) {
            $add(self::WARNING, 'heroicon-o-check-badge', "{$toApprove} طلب توريد مستني اعتمادك", null,
                'supply', RelationManagers\MaterialRequestsRelationManager::class);
        }

        if ($user->can('approve_expenses')) {
            $pending = ProjectExpense::query()->where('project_id', $project->id)->where('status', 'pending_review')->count();

            if ($pending > 0) {
                $add(self::WARNING, 'heroicon-o-receipt-percent', "{$pending} مصروف مستني المراجعة", null,
                    'supply', RelationManagers\ExpensesRelationManager::class);
            }
        }

        $estimate = $project->approvedEstimate;

        if ($estimate !== null && $user->canSeeProjectFinancials()) {
            $budget = (float) $estimate->cost_total;
            $spent = (float) $project->total_expenses_amount;

            if ($budget > 0 && $spent > $budget + (float) $estimate->risk_total) {
                $add(self::DANGER, 'heroicon-o-fire', 'المصروف عدّى الميزانية والاحتياطي',
                    number_format($spent, 0).' من '.number_format($budget, 0).' ج.م', 'supply', RelationManagers\BudgetRelationManager::class);
            } elseif ($budget > 0 && $spent > $budget) {
                $add(self::WARNING, 'heroicon-o-scale', 'المصروف عدّى الميزانية وبيسحب من الاحتياطي',
                    number_format($spent, 0).' من '.number_format($budget, 0).' ج.م', 'supply', RelationManagers\BudgetRelationManager::class);
            }
        }
    }

    protected function accounts(Project $project, User $user, callable $add): void
    {
        if (! $user->canSeeProjectFinancials()) {
            return;
        }

        $due = ProjectPaymentMilestone::query()->where('project_id', $project->id)->due();
        $dueCount = (clone $due)->count();

        if ($dueCount > 0) {
            $add(self::INFO, 'heroicon-o-banknotes', "{$dueCount} دفعة مستحقة على العميل",
                'الإجمالي '.number_format((float) (clone $due)->sum('amount'), 0).' ج.م', 'accounts', RelationManagers\PaymentMilestonesRelationManager::class);
        }

        if ($user->can('view_craftsman_assignments')) {
            $craftsmen = CraftsmanPayment::query()->where('project_id', $project->id)->due();
            $late = (clone $craftsmen)->whereDate('due_date', '<', CarbonImmutable::today());
            $soon = (clone $craftsmen)->whereDate('due_date', '>=', CarbonImmutable::today())
                ->whereDate('due_date', '<=', CarbonImmutable::today()->addDays(CraftsmanPaymentService::REMIND_DAYS));

            if (($n = (clone $late)->count()) > 0) {
                $add(self::DANGER, 'heroicon-o-user-group', "{$n} دفعة صنايعية فات ميعادها",
                    'الإجمالي '.number_format((float) (clone $late)->sum('due_amount'), 0).' ج.م', 'accounts', RelationManagers\CraftsmanPaymentsRelationManager::class);
            }

            if (($n = (clone $soon)->count()) > 0) {
                $add(self::WARNING, 'heroicon-o-user-group', "{$n} دفعة صنايعية مستحقة خلال ".CraftsmanPaymentService::REMIND_DAYS.' يوم',
                    'الإجمالي '.number_format((float) (clone $soon)->sum('due_amount'), 0).' ج.م', 'accounts', RelationManagers\CraftsmanPaymentsRelationManager::class);
            }
        }

        $custody = app(CustodyForecast::class);

        if ($custody->applies($project) && ($forecast = $custody->for($project))['status'] !== CustodyForecast::OK) {
            $add($forecast['status'] === CustodyForecast::EMPTY ? self::DANGER : self::WARNING, 'heroicon-o-wallet',
                $custody->headline($forecast), $custody->detail($forecast), 'accounts', RelationManagers\ClientPaymentsRelationManager::class);
        }
    }
}
