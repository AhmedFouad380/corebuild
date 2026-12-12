<?php

namespace App\Services;

use App\Enums\EstimateStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use App\Support\StageCompletion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Issues estimates from a project's items and runs their approval workflow.
 *
 * Risk reserve, per material line of every item:
 *
 *   risk % = max(estimate material risk, material's own risk)
 *          + max(estimate monthly escalation, material's 6-month price trend / 6) x months until the item starts
 *
 * capped at MAX_RISK_PERCENT; labor gets the estimate's labor risk. Months until start come
 * from the linked execution sub-phase's start date, or else from the item's section position
 * across the project duration (first section = month 0).
 *
 * The company fee is charged on the cost only, never on the reserve. The reserve is collected
 * with the payments and its unused part is refunded at the end.
 */
class EstimateService
{
    public const MAX_RISK_PERCENT = 50;

    public function __construct(
        private readonly MaterialPriceBook $priceBook,
        private readonly ProjectItemsService $projectItems,
    ) {}

    /**
     * Default settings for a project's next estimate.
     */
    public function defaults(Project $project): array
    {
        $start = $project->start_date ? Carbon::parse($project->start_date) : now();
        $months = $project->start_date && $project->expected_end_date
            ? max(1, round(Carbon::parse($project->start_date)->diffInDays(Carbon::parse($project->expected_end_date)) / 30, 1))
            : 3;

        return [
            'expected_start_date' => $start->toDateString(),
            'duration_months' => $months,
            'material_risk_percent' => 5,
            'labor_risk_percent' => 0,
            'monthly_escalation_percent' => 1.5,
            'fee_percent' => (float) $project->management_fee_percentage,
            'pricing_model' => $project->contract?->pricing_model ?? 'cost_plus_percent',
            'valid_until' => now()->addDays(14)->toDateString(),
        ];
    }

    /**
     * What issuing would use right now: priced items, missing and stale prices.
     *
     * @return array{items: int, missing: list<string>, stale: list<string>}
     */
    public function readiness(Project $project): array
    {
        $lines = $project->items()->where('quantity', '>', 0)->with('materials.material')->get()
            ->flatMap(fn (ProjectItem $item) => $item->materials);

        return [
            'items' => $project->items()->where('quantity', '>', 0)->count(),
            'missing' => $lines->filter(fn ($line) => $line->unit_price === null && $line->material?->current_price === null)
                ->map(fn ($line) => $line->material?->name)->filter()->unique()->values()->all(),
            'stale' => $lines->filter(fn ($line) => $line->material?->current_price !== null && $line->material->isPriceStale())
                ->map(fn ($line) => $line->material->name)->unique()->values()->all(),
        ];
    }

    /**
     * Locks the project's current items (with a quantity) into a new estimate version.
     *
     * @param  array<string, mixed>  $settings  see defaults()
     */
    public function issue(Project $project, array $settings, bool $refreshPrices = true): Estimate
    {
        return DB::transaction(function () use ($project, $settings, $refreshPrices) {
            if ($refreshPrices) {
                $this->projectItems->refreshPrices($project);
            }

            $items = $project->items()
                ->where('quantity', '>', 0)
                ->with(['materials.material', 'subPhase', 'craftsman'])
                ->get();

            if ($items->isEmpty()) {
                throw BusinessRuleException::locked('لا توجد بنود بكميات في المشروع. ضيف البنود واكتب كمياتها قبل إصدار المقايسة.');
            }

            // In a design project the BOQ comes from the approved takeoff.
            if ($project->service_scope?->includesDesign() && ! app(TakeoffApprovalService::class)->isApproved($project)) {
                throw BusinessRuleException::locked('الحصر لازم يتعتمد من المهندس التنفيذي والمكتب الفني قبل إصدار المقايسة التفصيلية.');
            }

            $missing = $items->flatMap->materials->filter(fn ($line) => $line->unit_price === null)
                ->map(fn ($line) => $line->material?->name)->unique()->values();

            if ($missing->isNotEmpty()) {
                throw BusinessRuleException::locked('خامات بدون سعر: '.$missing->join('، ').'. سجّل أسعارها قبل إصدار المقايسة.');
            }

            $settings = array_merge($this->defaults($project), array_filter($settings, fn ($value) => $value !== null));
            $version = (int) $project->estimates()->max('version') + 1;

            $estimate = Estimate::create([
                'project_id' => $project->id,
                'client_id' => $project->client_id,
                'number' => 'EST-'.$project->project_code.'-V'.$version,
                'version' => $version,
                'status' => EstimateStatus::Issued,
                'pricing_model' => $settings['pricing_model'],
                'expected_start_date' => $settings['expected_start_date'],
                'duration_months' => $settings['duration_months'],
                'material_risk_percent' => $settings['material_risk_percent'],
                'labor_risk_percent' => $settings['labor_risk_percent'],
                'monthly_escalation_percent' => $settings['monthly_escalation_percent'],
                'fee_percent' => $settings['fee_percent'],
                'valid_until' => $settings['valid_until'] ?? null,
                'terms' => $settings['terms'] ?? $this->defaultTerms($settings['pricing_model']),
                'notes' => $settings['notes'] ?? null,
                'issued_by' => auth()->id(),
                'issued_at' => now(),
            ]);

            $start = Carbon::parse($estimate->expected_start_date);
            $positions = $this->sectionPositions($items);
            $stale = 0;
            $order = 1;

            foreach ($items->sortBy(fn (ProjectItem $item) => [$item->section?->order() ?? 999, $item->sort_order]) as $projectItem) {
                $months = $this->monthsUntilStart($projectItem, $start, (float) $estimate->duration_months, $positions);
                $stale += $this->snapshotItem($estimate, $projectItem, $months, $order++);
            }

            $estimate->forceFill(['stale_prices_count' => $stale])->save();
            $this->recalculate($estimate);

            $project->estimates()
                ->whereKeyNot($estimate->id)
                ->whereIn('status', EstimateStatus::replaceableByNewVersion())
                ->update(['status' => EstimateStatus::Superseded, 'superseded_at' => now()]);

            Notifier::send(NotificationType::EstimateIssued, Recipients::staff()->permission('approve_estimates')->projectTeam(),
                title: "مقايسة {$estimate->number} اتصدرت ومستنية مراجعة وإرسال للعميل",
                body: 'الإجمالي للعميل: '.number_format((float) $estimate->grand_total, 0).' ج.م',
                url: Links::project($project, 'takeoff'), project: $project);

            return $estimate->fresh('items');
        });
    }

    /**
     * Sets an item's risk % by hand (or back to the suggested one with null) while the
     * estimate has not been sent.
     */
    public function overrideRisk(EstimateItem $item, ?float $percent, ?string $reason = null): void
    {
        $estimate = $item->estimate;

        if (! $estimate->isEditable()) {
            throw BusinessRuleException::locked('نسبة المخاطرة تتعدل قبل إرسال المقايسة للعميل فقط.');
        }

        if ($percent !== null && ($percent < 0 || $percent > 100)) {
            throw BusinessRuleException::locked('نسبة المخاطرة يجب أن تكون بين 0 و 100%.');
        }

        DB::transaction(function () use ($item, $percent, $reason, $estimate) {
            if ($percent === null) {
                $item->risk_percent = $item->suggested_risk_percent;
                $item->risk_overridden = false;
                $item->risk_override_reason = null;
                $item->risk_amount = $item->materials()->get()->sum(fn ($line) => $this->cents($line->risk_amount)) / 100
                    + $this->percentOf((float) $item->labor_total, (float) $estimate->labor_risk_percent);
            } else {
                $item->risk_percent = $percent;
                $item->risk_overridden = true;
                $item->risk_override_reason = $reason;
                $item->risk_amount = $this->percentOf((float) $item->cost_total, $percent);
            }

            $item->client_total = $this->clientTotal($estimate, $item);
            $item->save();

            $this->recalculate($estimate);
        });
    }

    public function send(Estimate $estimate): void
    {
        if ($estimate->status !== EstimateStatus::Issued) {
            throw BusinessRuleException::locked('المقايسة دي مش في حالة تسمح بإرسالها.');
        }

        $estimate->forceFill(['status' => EstimateStatus::Sent, 'sent_at' => now()])->save();

        $project = $estimate->project;
        Notifier::send(NotificationType::EstimateSentToClient, Recipients::client(),
            title: "عندك مقايسة جديدة مستنية موافقتك ({$estimate->number})",
            body: $estimate->valid_until ? 'العرض ساري لحد '.$estimate->valid_until->format('d/m/Y') : null,
            url: Links::clientProject($project), project: $project);
        Notifier::send(NotificationType::EstimateSentToClient, Recipients::staff()->projectTeam(),
            title: "المقايسة {$estimate->number} اتبعتت للعميل",
            url: Links::project($project, 'takeoff'), project: $project, level: NotificationLevel::Info);
    }

    /**
     * Records the client's answer (from the portal, or by staff on the client's behalf).
     */
    public function decide(Estimate $estimate, EstimateStatus $decision, ?User $by, ?string $note = null, ?string $ip = null): void
    {
        if (! in_array($decision, [EstimateStatus::Approved, EstimateStatus::RevisionRequested, EstimateStatus::Rejected], true)) {
            throw BusinessRuleException::locked('قرار غير صالح للمقايسة.');
        }

        if ($estimate->status !== EstimateStatus::Sent) {
            throw BusinessRuleException::locked('المقايسة دي مش بانتظار قرار العميل.');
        }

        if ($decision !== EstimateStatus::Approved && blank($note)) {
            throw BusinessRuleException::locked('اكتب سبب الرفض أو التعديلات المطلوبة.');
        }

        DB::transaction(function () use ($estimate, $decision, $by, $note, $ip) {
            $estimate->forceFill([
                'status' => $decision,
                'decided_at' => now(),
                'decided_by' => $by?->id,
                'decision_ip' => $ip,
                'decision_note' => $note,
            ])->save();

            if ($decision === EstimateStatus::Approved) {
                $estimate->project->estimates()
                    ->whereKeyNot($estimate->id)
                    ->where('status', EstimateStatus::Approved)
                    ->update(['status' => EstimateStatus::Superseded, 'superseded_at' => now()]);

                $estimate->project->forceFill(['approved_estimate_id' => $estimate->id])->saveQuietly();

                // The approved estimate becomes the project budget.
                app(ProjectBudgetService::class)->generateFromEstimate($estimate);

                // The design "BOQ" stage completes with the client's approval.
                StageCompletion::complete($estimate->project->refresh(), StageCompletion::ESTIMATE_APPROVED, $by);

                // A project with design gets its execution phases from the approved items.
                ExecutionPhasesBuilder::buildQuietly($estimate->project->refresh(), $by);
            }

            [$type, $verb] = match ($decision) {
                EstimateStatus::Approved => [NotificationType::EstimateApproved, 'وافق على'],
                EstimateStatus::RevisionRequested => [NotificationType::EstimateRevisionRequested, 'طلب تعديل على'],
                default => [NotificationType::EstimateRejected, 'رفض'],
            };
            Notifier::send($type, Recipients::staff()->permission('create_estimates')->projectTeam(),
                title: "العميل {$verb} المقايسة {$estimate->number}",
                body: $note, url: Links::project($estimate->project, 'takeoff'), project: $estimate->project, actor: $by);
        });
    }

    /**
     * Re-sums the items into the estimate totals.
     */
    public function recalculate(Estimate $estimate): void
    {
        $items = $estimate->items()->get();
        $sum = fn (string $column) => $items->sum(fn ($item) => $this->cents($item->{$column})) / 100;

        $cost = $sum('cost_total');
        $risk = $sum('risk_amount');
        $fee = $sum('fee_amount');

        $estimate->forceFill([
            'materials_total' => $sum('materials_total'),
            'labor_total' => $sum('labor_total'),
            'cost_total' => $cost,
            'risk_total' => $risk,
            'fee_total' => $fee,
            'grand_total' => ($this->cents($cost) + $this->cents($risk) + $this->cents($fee)) / 100,
        ])->save();
    }

    /**
     * Copies a project item and its materials into the estimate, with the risk per line.
     * Returns how many of its materials have a stale price.
     */
    private function snapshotItem(Estimate $estimate, ProjectItem $projectItem, float $months, int $order): int
    {
        $item = $estimate->items()->create([
            'project_item_id' => $projectItem->id,
            'section' => $projectItem->section,
            'name' => $projectItem->name,
            'unit' => $projectItem->unit,
            'quantity' => $projectItem->quantity,
            'craftsman_name' => $projectItem->craftsman?->name,
            'materials_total' => $projectItem->materials_total,
            'labor_total' => $projectItem->labor_total,
            'cost_total' => $projectItem->total,
            'months_until_start' => $months,
            'sort_order' => $order,
        ]);

        $riskCents = 0;
        $stale = 0;

        foreach ($projectItem->materials as $line) {
            $material = $line->material;
            $stats = $material ? $this->priceBook->stats($material) : null;
            $stale += ($stats['is_stale'] ?? false) ? 1 : 0;

            $base = max((float) $estimate->material_risk_percent, (float) ($material?->price_risk_percent ?? 0));
            $monthly = max((float) $estimate->monthly_escalation_percent, max(0, (float) ($stats['trend_percent'] ?? 0)) / 6);
            $percent = min(self::MAX_RISK_PERCENT, round($base + $monthly * $months, 2));
            $amount = $this->percentOf((float) $line->total, $percent);
            $riskCents += $this->cents($amount);

            $item->materials()->create([
                'material_id' => $line->material_id,
                'name' => $material?->name ?? '—',
                'unit' => $material?->unit?->value,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'total' => $line->total,
                'last_invoice_price' => $stats['last_invoice_price'] ?? null,
                'avg_invoice_price' => $stats['avg_invoice_price'] ?? null,
                'trend_percent' => $stats['trend_percent'] ?? null,
                'risk_percent' => $percent,
                'risk_amount' => $amount,
            ]);
        }

        $riskCents += $this->cents($this->percentOf((float) $projectItem->labor_total, (float) $estimate->labor_risk_percent));
        $cost = (float) $projectItem->total;

        $item->risk_amount = $riskCents / 100;
        $item->suggested_risk_percent = $cost > 0 ? min(100, round($riskCents / 100 / $cost * 100, 2)) : 0;
        $item->risk_percent = $item->suggested_risk_percent;
        $item->fee_amount = $this->percentOf($cost, (float) $estimate->fee_percent);
        $item->client_total = $this->clientTotal($estimate, $item);
        $item->save();

        return $stale;
    }

    private function defaultTerms(string $pricingModel): string
    {
        $lines = ['الأسعار محسوبة بأسعار الخامات وقت إصدار المقايسة، والكميات تقديرية حسب المعاينة.'];

        if ($pricingModel === 'fixed_price') {
            $lines[] = 'السعر ثابت للبنود والكميات الموضحة، وأي بند أو كمية إضافية تتم بأمر تغيير يوافق عليه العميل.';
        } else {
            $lines[] = 'الحساب النهائي بالمصروف الفعلي بالفواتير، ونسبة الإشراف تُحسب على المصروف الفعلي فقط وليس على الاحتياطي.';
            $lines[] = 'احتياطي تقلب الأسعار يُحصّل مع الدفعات، وأي جزء لم يُستخدم يُرد للعميل في التسوية النهائية.';
            $lines[] = 'في حالة استنفاد الاحتياطي، أي زيادة تتم بأمر تغيير يوافق عليه العميل قبل الصرف.';
        }

        return implode("\n", array_map(fn ($line) => '- '.$line, $lines));
    }

    private function clientTotal(Estimate $estimate, EstimateItem $item): float
    {
        if ($estimate->isTransparent()) {
            return (float) $item->cost_total;
        }

        return ($this->cents($item->cost_total) + $this->cents($item->risk_amount) + $this->cents($item->fee_amount)) / 100;
    }

    /**
     * @return array<string, float> section => position from 0 (first) to < 1 (last)
     */
    private function sectionPositions($items): array
    {
        $sections = $items->map(fn (ProjectItem $item) => $item->section?->value ?? 'other')->unique()
            ->sortBy(fn (string $section) => WorkSection::tryFrom($section)?->order() ?? 999)
            ->values();

        return $sections->mapWithKeys(fn (string $section, int $index) => [$section => $index / max(1, $sections->count())])->all();
    }

    private function monthsUntilStart(ProjectItem $item, Carbon $start, float $duration, array $positions): float
    {
        if ($item->subPhase?->start_date) {
            return round(max(0, $start->diffInDays(Carbon::parse($item->subPhase->start_date), false)) / 30, 1);
        }

        return round($duration * ($positions[$item->section?->value ?? 'other'] ?? 0), 1);
    }

    private function percentOf(float $amount, float $percent): float
    {
        return round($amount * $percent / 100, 2);
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
