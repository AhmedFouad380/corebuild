<?php

namespace App\Filament\Widgets;

use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\ProjectExpense;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('view_financial_reports');
    }

    protected function getStats(): array
    {
        $activeProjectsCount = Project::whereIn('status', ['in_progress', 'planned'])->count();
        $avgProgress = Project::where('status', 'in_progress')->avg('progress_percentage') ?? 0;
        $totalProjectExpenses = ProjectExpense::where('status', 'approved')->sum('amount');
        $totalFeesEarned = ProjectExpense::where('status', 'approved')->sum('management_fee_amount');
        $totalClientAdvances = ClientPayment::sum('amount');
        
        $totalCompanyExpenses = \App\Models\CompanyExpense::where('status', 'approved')->sum('amount');
        $totalPayrollsPaid = \App\Models\Payroll::where('status', 'paid')->sum('net_total');
        $totalCompanyOutflow = $totalCompanyExpenses + $totalPayrollsPaid;
        $netCompanyProfit = $totalFeesEarned - $totalCompanyOutflow;

        // Treasury balances
        $companyTreasuryBalance = \App\Models\Treasury::where('purpose', \App\Enums\TreasuryPurpose::CompanyMain)->sum('current_balance');
        $custodyTreasuryBalance = \App\Models\Treasury::where('purpose', \App\Enums\TreasuryPurpose::ClientCustody)->sum('current_balance');

        return [
            Stat::make('رصيد خزينة الشركة وأرباحك', number_format($companyTreasuryBalance, 2) . ' ج.م')
                ->description('رأس المال والأرباح والسيولة المتاحة للشركة')
                ->descriptionIcon('heroicon-m-building-library')
                ->color('success'),

            Stat::make('رصيد خزائن عهد المشاريع', number_format($custodyTreasuryBalance, 2) . ' ج.م')
                ->description('أموال مخصصة لخامات ومصنعيات العملاء')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('warning'),

            Stat::make('أتعاب الإشراف (إيرادات الشركة)', number_format($totalFeesEarned, 2) . ' ج.م')
                ->description('أرباح الشركة المستحقة من المشاريع')
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('success'),

            Stat::make('المصروفات العامة والرواتب', number_format($totalCompanyOutflow, 2) . ' ج.م')
                ->description('عمومية: ' . number_format($totalCompanyExpenses, 0) . ' | رواتب: ' . number_format($totalPayrollsPaid, 0))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('danger'),

            Stat::make('صافي أرباح الشركة', number_format($netCompanyProfit, 2) . ' ج.م')
                ->description($netCompanyProfit >= 0 ? 'فائض أرباح تشغيلية' : 'عجز تشغيلي مؤقت')
                ->descriptionIcon($netCompanyProfit >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($netCompanyProfit >= 0 ? 'success' : 'danger'),

            Stat::make('المشاريع الجارية', $activeProjectsCount)
                ->description('متوسط الإنجاز: ' . number_format($avgProgress, 1) . '%')
                ->descriptionIcon('heroicon-m-building-office')
                ->color('primary'),
        ];
    }
}
