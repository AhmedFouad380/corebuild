<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Support\Excel\ExcelExport;
use Illuminate\Http\Request;

/**
 * A payroll on its own page for printing: the payroll sheet to sign, or one pay slip per
 * employee (?mode=slips). ?format=xlsx gives the sheet as Excel.
 */
class PayrollPrintController extends Controller
{
    public function __invoke(Request $request, Payroll $payroll)
    {
        abort_unless($request->user()?->can('view', $payroll), 403);

        $payroll->load(['items' => fn ($q) => $q->with('employee')->orderBy('id'), 'treasury', 'creator', 'approver']);
        $items = $payroll->items->sortBy(fn (PayrollItem $i) => $i->employee?->name)->values();

        if ($request->query('format') === 'xlsx') {
            return $this->excel($payroll, $items);
        }

        return view('payroll.print', [
            'payroll' => $payroll,
            'items' => $items,
            'mode' => $request->query('mode') === 'slips' ? 'slips' : 'sheet',
            'methods' => Employee::PAYMENT_METHODS,
        ]);
    }

    private function excel(Payroll $payroll, $items)
    {
        return ExcelExport::download($payroll->title, [[
            'title' => 'المسير',
            'meta' => [$payroll->title, 'رقم المسير: '.$payroll->reference_number],
            'headings' => ['م', 'الكود', 'الموظف', 'الوظيفة', 'الأساسي', 'البدلات', 'مكافآت', 'استقطاعات ثابتة', 'غياب وجزاءات', 'قسط سلفة', 'الصافي', 'طريقة القبض', 'الحساب'],
            'rows' => $items->map(fn (PayrollItem $i, int $n) => [
                $n + 1, $i->employee?->code, $i->employee?->name, $i->employee?->job_title,
                (float) $i->basic_salary, $i->allowancesTotal(), (float) $i->bonus_amount, (float) $i->fixed_deductions,
                (float) $i->penalties_amount, (float) $i->advance_deduction, (float) $i->net_salary,
                Employee::PAYMENT_METHODS[$i->employee?->payment_method] ?? null, $i->employee?->account_number,
            ])->all(),
            'totals' => ['الإجمالي', null, null, null,
                round($items->sum('basic_salary'), 2), round($items->sum(fn ($i) => $i->allowancesTotal()), 2), round($items->sum('bonus_amount'), 2),
                round($items->sum('fixed_deductions'), 2), round($items->sum('penalties_amount'), 2), round($items->sum('advance_deduction'), 2),
                round($items->sum('net_salary'), 2), null, null],
        ]]);
    }
}
