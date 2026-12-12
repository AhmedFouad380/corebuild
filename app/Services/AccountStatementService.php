<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\ProjectExpense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Account statements (كشف حساب), as dated debit / credit lines with a running balance.
 *
 * Client statement: what the client owes (debit) against what they paid (credit), over all
 * their projects or one. A cost-plus or hybrid project charges every approved expense plus the
 * management fee on it; a fixed-price project charges the approved estimate (or the contract
 * amount). A collected stage payment (site visit, design fee) is a charge and its payment on
 * the same day. Balance > 0: the client owes; < 0: credit left with us.
 *
 * Project statement: the client's money in the project, in (debit: client payments) and out
 * (credit: approved expenses, whatever paid them, and the management fee on them). Its
 * balance is the custody balance (Project::client_balance). Design fees are company revenue
 * and shown apart.
 * Pending or rejected expenses are not in either statement.
 */
class AccountStatementService
{
    public const SOURCES = [
        'client_custody' => 'من عهدة العميل',
        'company_fund' => 'من خزينة الشركة',
        'supervisor_pocket' => 'من جيب المشرف',
    ];

    /**
     * @return array{opening: float, lines: list<array>, debit: float, credit: float, closing: float, pending: list<array>}
     */
    /** @param  ?list<int>  $projectIds  only these projects of the client (null: all) */
    public function client(Client $client, ?array $projectIds = null, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $projects = Project::query()
            ->where('client_id', $client->id)
            ->when($projectIds !== null, fn ($q) => $q->whereKey($projectIds))
            ->with(['contract', 'approvedEstimate'])
            ->get();

        $lines = collect();
        $pending = [];

        foreach ($projects as $project) {
            if ($this->isFixedPrice($project)) {
                $lines = $lines->merge($this->contractCharge($project));
            } else {
                foreach ($this->approvedExpenses($project) as $expense) {
                    $lines->push($this->line($expense->expense_date, 'مصروف', $expense->invoice_number, $expense->title, $project, debit: (float) $expense->amount));

                    if ((float) $expense->management_fee_amount > 0) {
                        $lines->push($this->line($expense->expense_date, 'نسبة إشراف',
                            null, 'إشراف '.$this->percent($expense->management_fee_rate).' على: '.$expense->title, $project,
                            debit: (float) $expense->management_fee_amount));
                    }
                }
            }

            foreach ($project->paymentMilestones()->orderBy('sort_order')->get() as $milestone) {
                if ($milestone->paid_at === null) {
                    $pending[] = ['project' => $project->name, 'title' => $milestone->title, 'amount' => (float) $milestone->amount];

                    continue;
                }

                $lines->push($this->line($milestone->paid_at, 'رسوم مرحلة', null, $milestone->title, $project, debit: (float) $milestone->amount));
                $lines->push($this->line($milestone->paid_at, 'تحصيل', $milestone->payment_reference, 'سداد: '.$milestone->title, $project, credit: (float) $milestone->amount));
            }

            foreach ($this->payments($project) as $payment) {
                $lines->push($this->line($payment->payment_date, 'دفعة', $payment->payment_reference,
                    'دفعة من العميل'.($payment->notes ? ' — '.$payment->notes : ''), $project, credit: (float) $payment->amount));
            }
        }

        return $this->ledger($lines, $from, $to) + ['pending' => $pending];
    }

    /**
     * @return array{opening: float, lines: list<array>, debit: float, credit: float, closing: float, fees: float, design_fees: float, pending_expenses: int}
     */
    public function project(Project $project, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $lines = collect();

        foreach ($this->payments($project) as $payment) {
            $lines->push($this->line($payment->payment_date, 'دفعة عميل', $payment->payment_reference,
                'دفعة من العميل'.($payment->notes ? ' — '.$payment->notes : ''), $project, debit: (float) $payment->amount));
        }

        $expenses = $this->approvedExpenses($project);
        foreach ($expenses as $expense) {
            $lines->push($this->line($expense->expense_date, 'مصروف', $expense->invoice_number,
                collect([$expense->title, $expense->vendor_name, self::SOURCES[$expense->payment_source] ?? null])->filter()->join(' — '),
                $project, credit: (float) $expense->amount));

            // The management fee comes out of the client's money too (as in the custody balance).
            if ((float) $expense->management_fee_amount > 0) {
                $lines->push($this->line($expense->expense_date, 'نسبة إشراف', null,
                    'إشراف '.$this->percent($expense->management_fee_rate).' على: '.$expense->title, $project,
                    credit: (float) $expense->management_fee_amount));
            }
        }

        // Design and visit fees are the company's revenue, not the project's money: shown apart.
        $designFees = $project->paymentMilestones()->whereNotNull('paid_at')
            ->when($from, fn ($q) => $q->whereDate('paid_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_at', '<=', $to))
            ->sum('amount');

        return $this->ledger($lines, $from, $to) + [
            'fees' => round((float) $expenses->sum('management_fee_amount'), 2),
            'design_fees' => round((float) $designFees, 2),
            'pending_expenses' => $project->expenses()->where('status', 'pending_review')->count(),
        ];
    }

    public function isFixedPrice(Project $project): bool
    {
        return ($project->approvedEstimate?->pricing_model ?? $project->contract?->pricing_model) === 'fixed_price';
    }

    /** @param  Collection<int, array>  $lines */
    private function ledger(Collection $lines, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $sorted = $lines->sortBy([['date', 'asc'], ['seq', 'asc']])->values();

        $before = $from ? $sorted->filter(fn (array $line) => $line['date']->lt($from)) : collect();
        $opening = round($before->sum('debit') - $before->sum('credit'), 2);

        $balance = $opening;
        $shown = $sorted
            ->filter(fn (array $line) => (! $from || $line['date']->gte($from)) && (! $to || $line['date']->lte($to)))
            ->map(function (array $line) use (&$balance) {
                $balance = round($balance + $line['debit'] - $line['credit'], 2);

                return $line + ['balance' => $balance];
            })
            ->values();

        return [
            'opening' => $opening,
            'lines' => $shown->all(),
            'debit' => round($shown->sum('debit'), 2),
            'credit' => round($shown->sum('credit'), 2),
            'closing' => $balance,
        ];
    }

    /** @return Collection<int, array> */
    private function contractCharge(Project $project): Collection
    {
        $estimate = $project->approvedEstimate;

        if ($estimate !== null) {
            return collect([$this->line(CarbonImmutable::parse($estimate->decided_at ?? $estimate->created_at), 'قيمة التعاقد',
                $estimate->number, 'المقايسة المعتمدة (سعر ثابت)', $project, debit: (float) $estimate->grand_total)]);
        }

        if ($project->contract && (float) $project->contract->total_amount > 0) {
            return collect([$this->line(CarbonImmutable::parse($project->contract->start_date ?? $project->contract->created_at), 'قيمة التعاقد',
                $project->contract->contract_number, $project->contract->title ?: 'قيمة العقد', $project, debit: (float) $project->contract->total_amount)]);
        }

        return collect();
    }

    /** @return Collection<int, ProjectExpense> */
    private function approvedExpenses(Project $project): Collection
    {
        return $project->expenses()->where('status', 'approved')->orderBy('expense_date')->orderBy('id')->get();
    }

    /** @return Collection<int, ClientPayment> */
    private function payments(Project $project): Collection
    {
        return $project->clientPayments()->orderBy('payment_date')->orderBy('id')->get();
    }

    private function line($date, string $kind, ?string $reference, string $description, Project $project, float $debit = 0, float $credit = 0): array
    {
        static $seq = 0;

        return [
            'date' => CarbonImmutable::parse($date)->startOfDay(),
            'seq' => ++$seq,
            'kind' => $kind,
            'reference' => $reference,
            'description' => $description,
            'project' => $project->name,
            'project_id' => $project->id,
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
        ];
    }

    private function percent($rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 2), '0'), '.').'%';
    }
}
