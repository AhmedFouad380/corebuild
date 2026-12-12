<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AdvanceInstallment;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Works out a monthly payroll.
 *
 * Every active employee on staff that month gets a line with the salary set on the employee
 * (basic, allowances, fixed deductions). Advance installments due by the end of the month are
 * deducted on their own, oldest first, as long as they fit in what the month pays; one that
 * doesn't fit waits for the next payroll. Bonuses and penalties typed on a line are kept.
 */
class PayrollService
{
    /** Adds missing employees and recomputes every line from the employees' current salary. */
    public function sync(Payroll $payroll): void
    {
        $this->assertOpen($payroll);

        DB::transaction(function () use ($payroll) {
            $items = $payroll->items()->with('employee')->get()->keyBy('employee_id');

            $employees = Employee::query()->payableIn($payroll->period())->orderBy('name')->get();
            foreach ($employees as $employee) {
                if (! $items->has($employee->id)) {
                    $items->put($employee->id, $payroll->items()->create([
                        'employee_id' => $employee->id,
                        'status' => 'pending',
                    ])->setRelation('employee', $employee));
                }
            }

            foreach ($items as $item) {
                $this->syncItem($item, refreshSalary: true);
            }

            $payroll->recalculateTotals();
        });
    }

    /**
     * Recomputes one line. With $refreshSalary the salary comes again from the employee;
     * without it (after the line was edited by hand) only the advances and the net change.
     */
    public function syncItem(PayrollItem $item, bool $refreshSalary = false): void
    {
        $payroll = $item->payroll;
        $this->assertOpen($payroll);
        $employee = $item->employee;

        if ($refreshSalary && $employee) {
            $item->fill([
                'basic_salary' => (float) $employee->basic_salary,
                'housing_allowance' => 0,
                'transportation_allowance' => 0,
                'other_allowances' => (float) $employee->allowances,
                'fixed_deductions' => (float) $employee->fixed_deductions,
            ]);
        }

        $gross = round((float) $item->basic_salary + $item->allowancesTotal(), 2);
        $available = $gross + (float) $item->bonus_amount - (float) $item->fixed_deductions - (float) $item->penalties_amount;

        // Start again from nothing: installments this line held go back to the pool first.
        AdvanceInstallment::where('payroll_item_id', $item->id)->where('status', 'pending')->update(['payroll_item_id' => null]);

        $deducted = 0.0;
        if ($employee) {
            foreach ($this->fittingInstallments($employee->id, $payroll->period(), $available) as $installment) {
                $installment->update(['payroll_item_id' => $item->id]);
                $deducted += (float) $installment->amount;
            }
        }

        $item->total_gross_salary = $gross;
        $item->advance_deduction = round($deducted, 2);
        $item->net_salary = round(max(0, $available - $deducted), 2);
        $item->save();
    }

    /**
     * What the payroll of a month would pay, worked out without saving anything: one row per
     * employee on staff, with the installments that would be deducted.
     *
     * @return list<array{employee: Employee, gross: float, fixed: float, advance: float, postponed: float, net: float}>
     */
    public function preview(int $month, int $year): array
    {
        $period = CarbonImmutable::create($year, $month, 1);
        $rows = [];

        foreach (Employee::query()->payableIn($period)->orderBy('name')->get() as $employee) {
            $gross = $employee->grossSalary();
            $available = $gross - (float) $employee->fixed_deductions;
            $advance = round($this->fittingInstallments($employee->id, $period, $available)->sum('amount'), 2);
            $due = round($this->dueInstallments($employee->id, $period)->sum('amount'), 2);

            $rows[] = [
                'employee' => $employee,
                'gross' => $gross,
                'fixed' => (float) $employee->fixed_deductions,
                'advance' => $advance,
                'postponed' => round($due - $advance, 2),
                'net' => round(max(0, $available - $advance), 2),
            ];
        }

        return $rows;
    }

    /** Pending installments of the employee due by the end of the month and not on a payroll yet. */
    private function dueInstallments(int $employeeId, CarbonImmutable $period)
    {
        return AdvanceInstallment::query()
            ->where('status', 'pending')
            ->whereNull('payroll_item_id')
            ->whereDate('due_date', '<=', $period->endOfMonth())
            ->whereHas('advance', fn ($q) => $q->where('employee_id', $employeeId)->where('status', 'disbursed'))
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    /** The due installments, oldest first, as long as together they fit in what the month pays. */
    private function fittingInstallments(int $employeeId, CarbonImmutable $period, float $available)
    {
        $total = 0.0;

        return $this->dueInstallments($employeeId, $period)->takeWhile(function (AdvanceInstallment $installment) use (&$total, $available) {
            $total += (float) $installment->amount;

            return $total <= $available + 0.001;
        })->values();
    }

    /**
     * Installments of this employee that are due by the end of the payroll's month but did not
     * fit in this month's salary: they wait for the next payroll.
     */
    public function postponed(PayrollItem $item): float
    {
        if (! $item->employee_id) {
            return 0.0;
        }

        return round((float) AdvanceInstallment::query()
            ->where('status', 'pending')
            ->whereNull('payroll_item_id')
            ->whereDate('due_date', '<=', $item->payroll->period()->endOfMonth())
            ->whereHas('advance', fn ($q) => $q->where('employee_id', $item->employee_id)->where('status', 'disbursed'))
            ->sum('amount'), 2);
    }

    private function assertOpen(Payroll $payroll): void
    {
        if ($payroll->status === 'paid') {
            throw BusinessRuleException::locked('المسير ده اتصرف خلاص، ومينفعش يتحسب تاني.');
        }
    }
}
