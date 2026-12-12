<?php

namespace App\Services;

use App\Enums\MaterialRequestStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\BudgetLine;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Supply planned from the schedule:
 *
 *   1. Each budget line (an item of the approved estimate) gets a draft material request with
 *      the materials still left to buy, needed on site by the day its item starts in the
 *      detailed schedule. Runs when the schedule is approved, or by hand.
 *   2. A site engineer checks each draft and sends it for approval (the usual cycle).
 *   3. Until it is ordered, reminders go out: the project's engineers 5 days before the date,
 *      the admins 3 days before (purchaseReminders, every morning).
 *
 * Running again moves the drafts to the new dates and quantities. A request someone already
 * sent, cancelled or rejected is left alone.
 */
class SupplyPlanService
{
    public const ENGINEER_DAYS = 5;

    public const ADMIN_DAYS = 3;

    /** Statuses still waiting to be bought. */
    public const OPEN = [MaterialRequestStatus::Draft, MaterialRequestStatus::Submitted, MaterialRequestStatus::Approved];

    public function __construct(private MaterialSupplyService $supply) {}

    /** Why the requests cannot be drafted now, or null. */
    public function blocker(Project $project): ?string
    {
        return match (true) {
            ! $project->hasBudget() => 'المقايسة لازم تتعتمد الأول: الطلبات بتتعمل من ميزانيتها.',
            $project->items()->where('quantity', '>', 0)->whereNotNull('planned_start')->doesntExist() => 'اعمل الجدول الزمني التفصيلي الأول: منه بيتحدد ميعاد كل طلب.',
            default => null,
        };
    }

    /** @return array{created: int, updated: int, removed: int} */
    public function generate(Project $project, ?User $by = null): array
    {
        $result = ['created' => 0, 'updated' => 0, 'removed' => 0];

        if ($this->blocker($project) !== null) {
            return $result;
        }

        DB::transaction(function () use ($project, $by, &$result) {
            $lines = BudgetLine::query()
                ->where('project_id', $project->id)
                ->whereNotNull('estimate_item_id')
                ->with('projectItem')
                ->get();

            foreach ($lines as $line) {
                $start = $line->projectItem?->planned_start;
                if ($start === null) {
                    continue;
                }

                $existing = MaterialRequest::query()
                    ->where('budget_line_id', $line->id)
                    ->where('auto_generated', true)
                    ->latest('id')
                    ->first();

                // Sent, ordered, cancelled or rejected: the engineer has decided.
                if ($existing && $existing->status !== MaterialRequestStatus::Draft) {
                    continue;
                }

                $items = array_map(fn (array $row) => [
                    'material_id' => $row['material_id'],
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'],
                ], $this->supply->suggestItems($line));

                if ($items === []) {
                    if ($existing) {
                        $existing->delete();
                        $result['removed']++;
                    }

                    continue;
                }

                $request = $existing ?? new MaterialRequest([
                    'project_id' => $project->id,
                    'budget_line_id' => $line->id,
                    'project_sub_phase_id' => $line->project_sub_phase_id,
                    'requested_by' => $by?->id,
                ]);
                $request->auto_generated = true;
                $request->needed_by_date = $start->toDateString();
                $request->notes ??= 'اتعمل أوتوماتيك من المقايسة والجدول الزمني. راجع الكميات وابعته للاعتماد.';
                $request->save();

                $this->supply->replaceItems($request, $items);
                $result[$existing ? 'updated' : 'created']++;
            }
        });

        if ($result['created'] > 0) {
            Notifier::send(NotificationType::SupplyRequestsGenerated,
                Recipients::staff()->permission('create_material_requests')->projectTeam(),
                title: "اتعمل {$result['created']} طلب توريد من الجدول الزمني: راجعهم وابعتهم للاعتماد",
                body: 'كل طلب ميعاده يوم بداية البند في الجدول.',
                url: Links::project($project, 'supply'), project: $project, actor: $by);
        }

        return $result;
    }

    /** generate() for callers that must not fail (approving the schedule). */
    public static function generateQuietly(Project $project, ?User $by = null): void
    {
        try {
            app(self::class)->generate($project, $by);
        } catch (Throwable $e) {
            Log::warning('Supply plan not generated', ['project' => $project->id, 'error' => $e->getMessage()]);
            report($e);
        }
    }

    /**
     * Purchase reminders for requests not ordered yet: one notification per project and
     * audience, listing the requests. Each request is reminded once per date.
     *
     * @return array{engineers: int, admins: int} requests reminded
     */
    public function purchaseReminders(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $sent = ['engineers' => 0, 'admins' => 0];

        $requests = MaterialRequest::query()
            ->whereIn('status', array_map(fn ($status) => $status->value, self::OPEN))
            ->whereNotNull('needed_by_date')
            ->whereDate('needed_by_date', '<=', $today->addDays(self::ENGINEER_DAYS))
            ->where(fn ($q) => $q->whereNull('engineer_reminded_at')->orWhereNull('admin_reminded_at'))
            ->with(['project', 'budgetLine'])
            ->orderBy('needed_by_date')
            ->get();

        foreach ($requests->groupBy('project_id') as $group) {
            $project = $group->first()->project;
            $days = fn (MaterialRequest $r) => (int) $today->diffInDays(CarbonImmutable::parse($r->needed_by_date), false);

            $forEngineers = $group->whereNull('engineer_reminded_at');
            if ($forEngineers->isNotEmpty()) {
                // The engineers: the project team, and whoever asked (not whoever approved the schedule).
                $askedBy = $forEngineers->reject->auto_generated->pluck('requested_by')->all();
                $this->remind($project, $forEngineers, $days,
                    Recipients::staff()->projectTeam()->users(...$askedBy)->withoutAdmins(), NotificationLevel::Action);
                MaterialRequest::whereKey($forEngineers->modelKeys())->update(['engineer_reminded_at' => now()]);
                $sent['engineers'] += $forEngineers->count();
            }

            $forAdmins = $group->whereNull('admin_reminded_at')->filter(fn (MaterialRequest $r) => $days($r) <= self::ADMIN_DAYS);
            if ($forAdmins->isNotEmpty()) {
                $this->remind($project, $forAdmins, $days, Recipients::admins(), NotificationLevel::Urgent);
                MaterialRequest::whereKey($forAdmins->modelKeys())->update(['admin_reminded_at' => now()]);
                $sent['admins'] += $forAdmins->count();
            }
        }

        return $sent;
    }

    /** @param  Collection<int, MaterialRequest>  $requests */
    private function remind(Project $project, $requests, callable $days, Recipients $to, NotificationLevel $level): void
    {
        $first = $requests->first();
        $soonest = $days($first);
        $when = match (true) {
            $soonest < 0 => 'متأخر '.abs($soonest).' يوم',
            $soonest === 0 => 'النهارده',
            $soonest === 1 => 'بكرة',
            default => "فاضل {$soonest} أيام",
        };
        $state = fn (MaterialRequest $r) => match ($r->status) {
            MaterialRequestStatus::Draft => 'لسه متأكدش',
            MaterialRequestStatus::Submitted => 'مستني الاعتماد',
            default => 'مستني أمر شراء',
        };

        $title = $requests->count() === 1
            ? 'اشتري خامات «'.($first->budgetLine?->name ?? $first->number).'» قبل '.$first->needed_by_date->format('d/m')." ({$when})"
            : "{$requests->count()} طلبات توريد لازم تتشترى، أولها قبل {$first->needed_by_date->format('d/m')} ({$when})";

        $body = $requests->take(6)
            ->map(fn (MaterialRequest $r) => $r->needed_by_date->format('d/m').': '.($r->budgetLine?->name ?? $r->number).' — '.$state($r))
            ->join("\n").($requests->count() > 6 ? "\n+".($requests->count() - 6).' تانيين' : '');

        Notifier::send(NotificationType::SupplyPurchaseDue, $to, title: $title, body: $body,
            url: Links::project($project, 'supply'), project: $project, actor: 0, level: $level);
    }
}
