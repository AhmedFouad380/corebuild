<?php

namespace App\Services;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Exceptions\BusinessRuleException;
use App\Models\BudgetLine;
use App\Models\CraftsmanAssignment;
use App\Models\CraftsmanPayment;
use App\Models\ProjectExpense;
use App\Models\ProjectItem;
use App\Models\ProjectSubPhase;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Paying a craftsman on a booking, the way the work is done here:
 *
 *  1. The advance: set on the booking, due on its start.
 *  2. Progress: the engineer records how much is done (percent, or quantity / days); what is
 *     due is the value of that work, less the retention, less everything paid or due already.
 *  3. After handover: the final total (actual quantity x rate, or the agreed amount) less
 *     everything paid. The retention comes back here.
 *
 * Paying records what he was actually handed, which may be more or less than due: the next
 * claim works from what was paid, so a difference carries over by itself. Each payment is a
 * project expense on the booking's budget line.
 */
class CraftsmanPaymentService
{
    /** Days before a due date the project manager and the admins are told. */
    public const REMIND_DAYS = 2;

    /**
     * What the BOQ says this craftsman earns on the project (or on one sub-phase): the labor of
     * his items, and the quantity and rate when it is a single item.
     *
     * @return array{amount: float, quantity: ?float, rate: ?float, budget_line_id: ?int}
     */
    public function suggestion(int $projectId, int $craftsmanId, ?int $subPhaseId = null): array
    {
        $items = ProjectItem::query()
            ->where('project_id', $projectId)
            ->where('craftsman_id', $craftsmanId)
            ->when($subPhaseId, fn ($query) => $query->where('project_sub_phase_id', $subPhaseId))
            ->get();

        $line = BudgetLine::query()
            ->where('project_id', $projectId)
            ->where('craftsman_id', $craftsmanId)
            ->when($subPhaseId, fn ($query) => $query->orderByRaw('project_sub_phase_id = ? desc', [$subPhaseId]))
            ->orderByDesc('labor_budget')
            ->first();

        $single = $items->count() === 1 ? $items->first() : null;

        return [
            'amount' => round((float) $items->sum('labor_total'), 2),
            'quantity' => $single ? (float) $single->quantity : null,
            'rate' => $single ? (float) $single->labor_rate : null,
            'budget_line_id' => $line?->id,
        ];
    }

    /** Keeps the advance in step with the booking until it is paid. */
    public function syncAdvance(CraftsmanAssignment $assignment): void
    {
        $advance = $assignment->payments()->where('kind', CraftsmanPayment::ADVANCE)->where('status', '!=', CraftsmanPayment::CANCELLED)->first();

        if ($advance?->status === CraftsmanPayment::PAID) {
            return;
        }

        $amount = round((float) $assignment->advance_amount, 2);

        if ($amount <= 0 || $assignment->status === CraftsmanAssignmentStatus::Cancelled) {
            $advance?->update(['status' => CraftsmanPayment::CANCELLED]);

            return;
        }

        $values = [
            'project_id' => $assignment->project_id,
            'craftsman_id' => $assignment->craftsman_id,
            'title' => 'مقدم'.($assignment->scope ? ' — '.$assignment->scope : ''),
            'due_amount' => $amount,
            'due_date' => ($assignment->actual_start_date ?? $assignment->start_date)->toDateString(),
        ];

        $advance = $advance
            ? tap($advance)->update($values)
            : $assignment->payments()->create($values + ['kind' => CraftsmanPayment::ADVANCE, 'status' => CraftsmanPayment::DUE]);

        $this->remindIfSoon($advance);
    }

    /** The value of the work done so far: quantity x rate, or a percent of the agreed total. */
    public function earned(CraftsmanAssignment $assignment, ?float $percent, ?float $quantity): float
    {
        if ($assignment->usesUnitRate() && $assignment->unit_rate !== null && $quantity !== null) {
            return round($quantity * (float) $assignment->unit_rate, 2);
        }

        return round((float) $assignment->agreed_amount * min(100, max(0, (float) $percent)) / 100, 2);
    }

    /** Paid already, plus worked out but not paid yet. */
    public function committed(CraftsmanAssignment $assignment): float
    {
        return round($assignment->paidTotal() + $assignment->pendingTotal(), 2);
    }

    /**
     * What a progress claim would come to, for the form preview.
     *
     * @return array{earned: float, retention: float, committed: float, due: float}
     */
    public function preview(CraftsmanAssignment $assignment, ?float $percent, ?float $quantity): array
    {
        $earned = $this->earned($assignment, $percent, $quantity);
        $retention = round($earned * (float) $assignment->retention_percent / 100, 2);
        $committed = $this->committed($assignment);

        return [
            'earned' => $earned,
            'retention' => $retention,
            'committed' => $committed,
            'due' => round($earned - $retention - $committed, 2),
        ];
    }

    /** A progress claim: the work done so far (cumulative), less retention and what was paid. */
    public function certify(CraftsmanAssignment $assignment, ?float $percent, ?float $quantity, CarbonInterface $dueDate, ?string $notes = null): CraftsmanPayment
    {
        if ($assignment->isSettled()) {
            throw BusinessRuleException::locked('الحساب ده اتسوّى بعد الاستلام، مفيش دفعات بالإنجاز تاني.');
        }

        if ((float) $assignment->agreed_amount <= 0) {
            throw BusinessRuleException::locked('حدد المبلغ المتفق عليه مع الصنايعي الأول.');
        }

        $figures = $this->preview($assignment, $percent, $quantity);

        if ($figures['due'] <= 0) {
            throw BusinessRuleException::locked('مفيش مستحق دلوقتي: اللي اتصرف أو مستحق ('.number_format($figures['committed'], 0)
                .' ج.م) بيغطي قيمة الشغل اللي خلص بعد المحجوز ('.number_format($figures['earned'] - $figures['retention'], 0).' ج.م).');
        }

        $byQuantity = $assignment->usesUnitRate() && $assignment->unit_rate !== null && $quantity !== null;
        $percent = $byQuantity && (float) $assignment->agreed_quantity > 0
            ? round($quantity / (float) $assignment->agreed_quantity * 100, 2)
            : $percent;

        $payment = $assignment->payments()->create([
            'project_id' => $assignment->project_id,
            'craftsman_id' => $assignment->craftsman_id,
            'kind' => CraftsmanPayment::PROGRESS,
            'title' => 'دفعة بالإنجاز'.($byQuantity
                ? ' — '.rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.').' '.($assignment->rate_type?->value === 'daily' ? 'يوم' : 'وحدة')
                : ' — '.rtrim(rtrim(number_format((float) $percent, 2, '.', ''), '0'), '.').'%'),
            'progress_percent' => $percent,
            'work_quantity' => $byQuantity ? $quantity : null,
            'earned_amount' => $figures['earned'],
            'due_amount' => $figures['due'],
            'due_date' => $dueDate->toDateString(),
            'status' => CraftsmanPayment::DUE,
            'notes' => $notes,
        ]);

        if ($assignment->status === CraftsmanAssignmentStatus::Planned) {
            $assignment->update(['status' => CraftsmanAssignmentStatus::Active]);
        }

        $this->remindIfSoon($payment);

        return $payment;
    }

    /**
     * Handover: the final total (actual quantity x rate, or an amount, the agreed one by default),
     * less everything paid or due. Returns the final payment, or null when nothing is left to pay
     * (a negative balance means he was paid more than the work).
     */
    public function settle(CraftsmanAssignment $assignment, ?float $finalQuantity, ?float $finalAmount, CarbonInterface $handover, CarbonInterface $dueDate, ?string $notes = null): ?CraftsmanPayment
    {
        if ($assignment->isSettled()) {
            throw BusinessRuleException::locked('الحساب ده اتسوّى قبل كده.');
        }

        $final = $assignment->usesUnitRate() && $assignment->unit_rate !== null && $finalQuantity !== null
            ? round($finalQuantity * (float) $assignment->unit_rate, 2)
            : round((float) ($finalAmount ?? $assignment->agreed_amount), 2);

        return DB::transaction(function () use ($assignment, $final, $finalQuantity, $handover, $dueDate, $notes) {
            $assignment->update([
                'final_amount' => $final,
                'handed_over_at' => $handover->toDateString(),
                'status' => CraftsmanAssignmentStatus::Completed,
                'actual_end_date' => $assignment->actual_end_date ?? $handover->toDateString(),
            ]);

            $due = round($final - $this->committed($assignment), 2);

            if ($due <= 0) {
                return null;
            }

            $payment = $assignment->payments()->create([
                'project_id' => $assignment->project_id,
                'craftsman_id' => $assignment->craftsman_id,
                'kind' => CraftsmanPayment::FINAL,
                'title' => 'تسوية بعد الاستلام',
                'progress_percent' => 100,
                'work_quantity' => $finalQuantity,
                'earned_amount' => $final,
                'due_amount' => $due,
                'due_date' => $dueDate->toDateString(),
                'status' => CraftsmanPayment::DUE,
                'notes' => $notes,
            ]);

            $this->remindIfSoon($payment);

            return $payment;
        });
    }

    /**
     * Hands him the money: records what he actually got (more or less than due) as a project
     * expense on the booking's budget line.
     */
    public function pay(CraftsmanPayment $payment, float $amount, CarbonInterface $date, string $source, User $by, ?string $notes = null): ProjectExpense
    {
        if (! $by->can('create_expenses') || ! $by->canSeeProjectFinancials()) {
            throw BusinessRuleException::locked('صرف دفعات الصنايعية محتاج صلاحية تسجيل المصروفات والماليات.');
        }

        if (! $payment->isDue()) {
            throw BusinessRuleException::locked('الدفعة دي مش مستحقة (اتصرفت أو اتلغت).');
        }

        if ($amount <= 0) {
            throw BusinessRuleException::locked('اكتب المبلغ اللي اتصرف فعلاً.');
        }

        return DB::transaction(function () use ($payment, $amount, $date, $source, $by, $notes) {
            $assignment = $payment->assignment;

            $expense = ProjectExpense::create([
                'project_id' => $payment->project_id,
                'budget_line_id' => $assignment->budget_line_id,
                'project_phase_id' => $assignment->project_phase_id,
                'project_sub_phase_id' => $assignment->project_sub_phase_id,
                'craftsman_id' => $payment->craftsman_id,
                'title' => $payment->kindLabel().' — '.($payment->craftsman?->name ?? 'صنايعي').($assignment->scope ? ' — '.$assignment->scope : ''),
                'description' => collect([
                    'المستحق '.number_format((float) $payment->due_amount, 2).' ج.م',
                    round($amount - (float) $payment->due_amount, 2) != 0 ? 'الفرق '.number_format($amount - (float) $payment->due_amount, 2).' ج.م' : null,
                    $notes,
                ])->filter()->join(' · '),
                'expense_date' => $date->toDateString(),
                'amount' => round($amount, 2),
                'payment_source' => $source,
                'created_by' => $by->id,
            ]);

            $payment->update([
                'status' => CraftsmanPayment::PAID,
                'paid_amount' => round($amount, 2),
                'paid_at' => $date->toDateString(),
                'paid_by' => $by->id,
                'project_expense_id' => $expense->id,
                'notes' => trim(($payment->notes ? $payment->notes."\n" : '').($notes ?? '')) ?: null,
            ]);

            return $expense;
        });
    }

    public function cancel(CraftsmanPayment $payment): void
    {
        if (! $payment->isDue()) {
            throw BusinessRuleException::locked('الدفعة دي اتصرفت، الغي المصروف بتاعها لو محتاج.');
        }

        $payment->update(['status' => CraftsmanPayment::CANCELLED]);
    }

    /**
     * A sub-phase was approved: the craftsmen booked on it have finished that work, so a claim
     * for all of it (less the retention) falls due today. Nothing when nothing is left to pay.
     */
    public function onSubPhaseApproved(ProjectSubPhase $subPhase): void
    {
        $assignments = CraftsmanAssignment::query()
            ->where('project_sub_phase_id', $subPhase->id)
            ->whereNull('final_amount')
            ->where('agreed_amount', '>', 0)
            ->where('status', '!=', CraftsmanAssignmentStatus::Cancelled)
            ->get();

        foreach ($assignments as $assignment) {
            $quantity = $assignment->usesUnitRate() && $assignment->agreed_quantity !== null ? (float) $assignment->agreed_quantity : null;

            if ($this->preview($assignment, 100, $quantity)['due'] > 0) {
                $this->certify($assignment, 100, $quantity, CarbonImmutable::today(), 'اتعملت لوحدها لما البند «'.$subPhase->name.'» اتعتمد.');
            }
        }
    }

    /** Tells the project manager and the admins of payments due within REMIND_DAYS, once each. */
    public function remind(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();

        $payments = CraftsmanPayment::query()
            ->due()
            ->whereNull('reminded_at')
            ->whereDate('due_date', '<=', $today->addDays(self::REMIND_DAYS))
            ->with(['project', 'craftsman'])
            ->orderBy('due_date')
            ->get();

        foreach ($payments->groupBy('project_id') as $group) {
            $this->notify($group, $today);
        }

        return $payments->count();
    }

    private function remindIfSoon(CraftsmanPayment $payment): void
    {
        $today = CarbonImmutable::today();

        if ($payment->isDue() && $payment->reminded_at === null && $payment->due_date->lte($today->addDays(self::REMIND_DAYS))) {
            $this->notify(collect([$payment->loadMissing(['project', 'craftsman'])]), $today);
        }
    }

    /** @param  Collection<int, CraftsmanPayment>  $payments  one project's */
    private function notify(Collection $payments, CarbonImmutable $today): void
    {
        $project = $payments->first()->project;
        $first = $payments->first();
        $days = (int) $today->diffInDays(CarbonImmutable::parse($first->due_date), false);
        $when = match (true) {
            $days < 0 => 'متأخرة '.abs($days).' يوم',
            $days === 0 => 'النهارده',
            $days === 1 => 'بكرة',
            default => "بعد {$days} أيام",
        };

        $title = $payments->count() === 1
            ? $first->kindLabel().' '.($first->craftsman?->name ?? 'صنايعي').' مستحق '.$when.': '.number_format((float) $first->due_amount, 0).' ج.م'
            : "{$payments->count()} دفعات صنايعية مستحقة، أولها {$when}";

        $body = $payments->take(6)
            ->map(fn (CraftsmanPayment $p) => $p->due_date->format('d/m').': '.($p->craftsman?->name ?? '—').' — '.$p->kindLabel().' '.number_format((float) $p->due_amount, 0).' ج.م')
            ->join("\n");

        Notifier::send(NotificationType::CraftsmanPaymentDue, Recipients::staff()->users($project?->project_manager_id),
            title: $title, body: $body, url: Links::project($project, 'accounts'), project: $project, actor: 0,
            level: $days < 0 ? NotificationLevel::Urgent : NotificationLevel::Action);

        CraftsmanPayment::whereKey($payments->pluck('id')->all())->update(['reminded_at' => now()]);
    }
}
