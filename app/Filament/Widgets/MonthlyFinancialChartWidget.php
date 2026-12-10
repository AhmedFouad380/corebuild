<?php

namespace App\Filament\Widgets;

use App\Models\ClientPayment;
use App\Models\ProjectExpense;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MonthlyFinancialChartWidget extends ChartWidget
{
    protected static ?string $heading = '📈 حركة التدفقات المالية الشهرية وأتعاب الإشراف (ج.م)';
    protected static ?int $sort = 2;
    protected static ?string $maxHeight = '300px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('view_financial_reports');
    }

    protected function getData(): array
    {
        $months = collect(range(5, 0))->map(function ($i) {
            return Carbon::now()->subMonths($i)->format('Y-m');
        });

        $driver = DB::connection()->getDriverName();
        $expenseMonthExpr = match ($driver) {
            'sqlite' => "strftime('%Y-%m', expense_date)",
            'pgsql' => "to_char(expense_date, 'YYYY-MM')",
            default => "DATE_FORMAT(expense_date, '%Y-%m')",
        };

        $paymentMonthExpr = match ($driver) {
            'sqlite' => "strftime('%Y-%m', payment_date)",
            'pgsql' => "to_char(payment_date, 'YYYY-MM')",
            default => "DATE_FORMAT(payment_date, '%Y-%m')",
        };

        $expensesPerMonth = ProjectExpense::where('status', 'approved')
            ->select(DB::raw("{$expenseMonthExpr} as period"), DB::raw('SUM(amount) as total_expenses'), DB::raw('SUM(management_fee_amount) as total_fees'))
            ->groupBy(DB::raw($expenseMonthExpr))
            ->pluck('total_expenses', 'period')
            ->toArray();

        $feesPerMonth = ProjectExpense::where('status', 'approved')
            ->select(DB::raw("{$expenseMonthExpr} as period"), DB::raw('SUM(management_fee_amount) as total_fees'))
            ->groupBy(DB::raw($expenseMonthExpr))
            ->pluck('total_fees', 'period')
            ->toArray();

        $paymentsPerMonth = ClientPayment::query()
            ->select(DB::raw("{$paymentMonthExpr} as period"), DB::raw('SUM(amount) as total_paid'))
            ->groupBy(DB::raw($paymentMonthExpr))
            ->pluck('total_paid', 'period')
            ->toArray();

        $companyExpensesPerMonth = \App\Models\CompanyExpense::where('status', 'approved')
            ->select(DB::raw("{$expenseMonthExpr} as period"), DB::raw('SUM(amount) as total_amount'))
            ->groupBy(DB::raw($expenseMonthExpr))
            ->pluck('total_amount', 'period')
            ->toArray();

        $payrollMonthExpr = match ($driver) {
            'sqlite' => "printf('%04d-%02d', year, month)",
            'pgsql' => "to_char(to_date(year || '-' || month || '-01', 'YYYY-MM-DD'), 'YYYY-MM')",
            default => "DATE_FORMAT(CONCAT(year, '-', LPAD(month, 2, '00'), '-01'), '%Y-%m')",
        };

        $payrollsPerMonth = \App\Models\Payroll::where('status', 'paid')
            ->select(DB::raw("{$payrollMonthExpr} as period"), DB::raw('SUM(net_total) as total_net'))
            ->groupBy(DB::raw($payrollMonthExpr))
            ->pluck('total_net', 'period')
            ->toArray();

        $labels = [];
        $expensesData = [];
        $paymentsData = [];
        $feesData = [];
        $companyOutflowData = [];

        foreach ($months as $month) {
            $carbonMonth = Carbon::createFromFormat('Y-m', $month);
            $labels[] = $carbonMonth->translatedFormat('F Y');
            $expensesData[] = (float) ($expensesPerMonth[$month] ?? 0);
            $paymentsData[] = (float) ($paymentsPerMonth[$month] ?? 0);
            $feesData[] = (float) ($feesPerMonth[$month] ?? 0);
            $compExp = (float) ($companyExpensesPerMonth[$month] ?? 0);
            $payr = (float) ($payrollsPerMonth[$month] ?? 0);
            $companyOutflowData[] = $compExp + $payr;
        }

        return [
            'datasets' => [
                [
                    'label' => 'سداد دفعات العملاء (وارد)',
                    'data' => $paymentsData,
                    'backgroundColor' => 'rgba(16, 185, 129, 0.2)',
                    'borderColor' => '#10b981',
                    'fill' => true,
                ],
                [
                    'label' => 'مصروفات المشاريع (منصرف)',
                    'data' => $expensesData,
                    'backgroundColor' => 'rgba(239, 68, 68, 0.2)',
                    'borderColor' => '#ef4444',
                    'fill' => true,
                ],
                [
                    'label' => 'أتعاب الإشراف (إيراد الشركة)',
                    'data' => $feesData,
                    'backgroundColor' => 'rgba(245, 158, 11, 0.2)',
                    'borderColor' => '#f59e0b',
                    'fill' => true,
                ],
                [
                    'label' => 'مصروفات الشركة والرواتب (تشغيلي)',
                    'data' => $companyOutflowData,
                    'backgroundColor' => 'rgba(99, 102, 241, 0.2)',
                    'borderColor' => '#6366f1',
                    'fill' => true,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
