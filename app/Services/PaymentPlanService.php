<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\ProjectSubPhase;
use Illuminate\Support\Facades\DB;

/**
 * Stage payments of a design project. The site visit fee is the first payment and is part
 * of the design fee (deducted from it), so the payments always add up to the design fee.
 */
class PaymentPlanService
{
    /**
     * A suggested plan: the visit fee before the first design stage, the rest of the fee split
     * over the stages after it (config scheduling.design_fee_split).
     *
     * @return list<array{title: string, project_sub_phase_id: ?int, amount: float, is_site_visit: bool}>
     */
    public function suggest(Project $project, float $designFee, float $visitFee): array
    {
        $designFee = round(max(0, $designFee), 2);
        $visitFee = round(min(max(0, $visitFee), $designFee), 2);
        $stages = ProjectSubPhase::sequentialChain($project->id)->values();
        $rows = [];

        if ($visitFee > 0) {
            $rows[] = [
                'title' => 'رسوم المعاينة',
                'project_sub_phase_id' => $stages->first()?->id,
                'amount' => $visitFee,
                'is_site_visit' => true,
            ];
        }

        $rest = round($designFee - $visitFee, 2);
        if ($rest <= 0) {
            return $rows;
        }

        $targets = $stages->slice(1)->values();
        $split = array_values(config('scheduling.design_fee_split', [100]));
        $split = array_slice($split, 0, max(1, min(count($split), $targets->count())));
        $total = array_sum($split) ?: 1;
        $left = $rest;

        foreach ($split as $i => $percent) {
            $stage = $targets->get($i);
            $amount = $i === array_key_last($split) ? $left : round($rest * $percent / $total, 2);
            $left = round($left - $amount, 2);

            $rows[] = [
                'title' => $stage ? "دفعة قبل: {$stage->name}" : 'رسوم التصميم',
                'project_sub_phase_id' => $stage?->id,
                'amount' => $amount,
                'is_site_visit' => false,
            ];
        }

        return $rows;
    }

    /**
     * Replaces the project's payments with the given plan and records the design fee.
     * Refused once a payment is collected: from then on payments are edited one by one.
     *
     * @param  array<int, array{title: string, project_sub_phase_id?: ?int, amount: float|string, is_site_visit?: bool}>  $rows
     */
    public function apply(Project $project, float $designFee, array $rows): void
    {
        $designFee = round($designFee, 2);
        $rows = array_values(array_filter($rows, fn ($row) => (float) ($row['amount'] ?? 0) > 0));
        $sum = round(array_sum(array_map(fn ($row) => (float) $row['amount'], $rows)), 2);

        if ($designFee <= 0) {
            throw BusinessRuleException::locked('اكتب رسوم التصميم.');
        }

        if (abs($sum - $designFee) > 0.009) {
            throw BusinessRuleException::locked(sprintf(
                'مجموع الدفعات (%s ج.م) لازم يساوي رسوم التصميم (%s ج.م). المعاينة جزء من الرسوم ومخصومة منها.',
                number_format($sum, 2),
                number_format($designFee, 2),
            ));
        }

        if ($project->paymentMilestones()->whereNotNull('paid_at')->exists()) {
            throw BusinessRuleException::locked('في دفعات اتحصّلت خلاص. عدّل الدفعات الباقية واحدة واحدة.');
        }

        DB::transaction(function () use ($project, $designFee, $rows) {
            $project->paymentMilestones()->get()->each->delete();

            foreach ($rows as $index => $row) {
                $project->paymentMilestones()->create([
                    'title' => $row['title'],
                    'project_sub_phase_id' => $row['project_sub_phase_id'] ?? null,
                    'amount' => $row['amount'],
                    'is_site_visit' => (bool) ($row['is_site_visit'] ?? false),
                    'sort_order' => $index + 1,
                ]);
            }

            $project->update(['design_fee' => $designFee]);
        });
    }
}
