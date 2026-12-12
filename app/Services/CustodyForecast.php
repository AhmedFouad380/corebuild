<?php

namespace App\Services;

use App\Enums\MaterialRequestStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\CraftsmanPayment;
use App\Models\MaterialRequestItem;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use Carbon\CarbonImmutable;

/**
 * Will the client's custody cover the coming weeks? The balance (receipts less approved
 * expenses and fees) against what is about to be spent: materials needed soon, orders sent and
 * not invoiced yet, craftsman payments falling due, and expenses waiting for review, plus the
 * management fee on all of it. Fixed-price projects run on the company's money: no custody.
 */
class CustodyForecast
{
    public const DAYS = 14;

    /** Days between two notifications while the custody stays short. */
    public const REMIND_EVERY_DAYS = 3;

    public const OK = 'ok';

    public const SHORT = 'short';

    public const EMPTY = 'empty';

    public function applies(Project $project): bool
    {
        return ($project->contract?->pricing_model ?? 'cost_plus_percent') !== 'fixed_price'
            && ! in_array($project->status, ['completed', 'cancelled'], true);
    }

    /**
     * @return array{status: string, balance: float, needs: array<string, float>, need: float, shortfall: float, request: float, days: int, never_paid: bool}
     */
    public function for(Project $project, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $until = $today->addDays(self::DAYS)->toDateString();

        $materials = MaterialRequestItem::query()
            ->whereHas('request', fn ($query) => $query
                ->where('project_id', $project->id)
                ->whereIn('status', [MaterialRequestStatus::Draft, MaterialRequestStatus::Submitted, MaterialRequestStatus::Approved])
                ->whereNotNull('needed_by_date')
                ->whereDate('needed_by_date', '<=', $until))
            ->get()
            ->sum(fn (MaterialRequestItem $item) => $item->estimatedTotal());

        $needs = array_filter([
            'خامات مطلوبة خلال '.self::DAYS.' يوم' => round($materials, 2),
            'أوامر شراء اتبعتت ولسه متدفعتش' => round((float) app(ProjectBudgetService::class)->committed($project)->sum(), 2),
            'دفعات صنايعية مستحقة' => round((float) CraftsmanPayment::query()->where('project_id', $project->id)->due()
                ->whereDate('due_date', '<=', $until)->sum('due_amount'), 2),
            'مصروفات مستنية المراجعة' => round((float) ProjectExpense::query()->where('project_id', $project->id)
                ->where('status', 'pending_review')->sum('amount'), 2),
        ], fn (float $amount) => $amount > 0);

        $spend = array_sum($needs);
        $fee = round($spend * (float) $project->management_fee_percentage / 100, 2);

        if ($fee > 0) {
            $needs['أتعاب الإشراف عليهم'] = $fee;
        }

        $need = round($spend + $fee, 2);
        $balance = round((float) $project->client_balance, 2);
        $shortfall = round(max(0, $need - $balance), 2);

        return [
            'status' => match (true) {
                $need <= 0 && $balance >= 0 => self::OK,
                $balance <= 0 => self::EMPTY,
                $shortfall > 0 => self::SHORT,
                default => self::OK,
            },
            'balance' => $balance,
            'needs' => $needs,
            'need' => $need,
            'shortfall' => $shortfall,
            // What to ask the client for: the shortfall, rounded up to the thousand.
            'request' => $shortfall > 0 ? ceil($shortfall / 1000) * 1000 : 0.0,
            'days' => self::DAYS,
            'never_paid' => (float) $project->total_paid_by_client <= 0,
        ];
    }

    /**
     * Tells the project manager and the admins of projects whose custody will run out, every
     * few days while it stays short; a project that is covered again starts afresh.
     */
    public function notifyLow(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $sent = 0;

        $projects = Project::query()
            ->with('contract')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->get();

        foreach ($projects as $project) {
            if (! $this->applies($project)) {
                continue;
            }

            $forecast = $this->for($project, $today);

            if ($forecast['status'] === self::OK) {
                if ($project->custody_low_alerted_at !== null) {
                    $project->forceFill(['custody_low_alerted_at' => null])->saveQuietly();
                }

                continue;
            }

            if ($project->custody_low_alerted_at?->copy()->startOfDay()->gt($today->subDays(self::REMIND_EVERY_DAYS))) {
                continue;
            }

            Notifier::send(
                NotificationType::CustodyRunningLow,
                Recipients::staff()->users($project->project_manager_id),
                title: $this->headline($forecast).': '.$project->name,
                body: $this->detail($forecast),
                url: Links::project($project, 'accounts'),
                project: $project,
                actor: 0,
                level: $forecast['status'] === self::EMPTY ? NotificationLevel::Urgent : NotificationLevel::Action,
            );

            $project->forceFill(['custody_low_alerted_at' => now()])->saveQuietly();
            $sent++;
        }

        return $sent;
    }

    public function headline(array $forecast): string
    {
        return match ($forecast['status']) {
            self::EMPTY => match (true) {
                $forecast['balance'] < 0 => 'عهدة العميل بالسالب',
                $forecast['never_paid'] ?? false => 'لسه مفيش عهدة من العميل والشغل محتاج فلوس',
                default => 'عهدة العميل خلصت',
            },
            self::SHORT => 'عهدة العميل مش هتكفي الـ '.$forecast['days'].' يوم الجايين',
            default => 'العهدة كفاية',
        };
    }

    public function detail(array $forecast): string
    {
        $money = fn (float $amount) => number_format($amount, 0).' ج.م';

        return 'الرصيد '.$money($forecast['balance']).' والمطلوب '.$money($forecast['need'])
            .($forecast['request'] > 0 ? ': اطلب من العميل حوالي '.$money($forecast['request']).'.' : '.');
    }
}
