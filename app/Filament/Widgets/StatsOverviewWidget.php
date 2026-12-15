<?php

namespace App\Filament\Widgets;

use App\Enums\TreasuryPurpose;
use App\Models\CompanyExpense;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectPaymentMilestone;
use App\Models\Treasury;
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
        // Money of deleted projects is left out (inLiveProjects).
        $totalFeesEarned = (float) ProjectExpense::query()->inLiveProjects()->where('status', 'approved')->sum('management_fee_amount');
        $designFees = (float) ProjectPaymentMilestone::query()->inLiveProjects()->whereNotNull('paid_at')->sum('amount');
        $revenue = $totalFeesEarned + $designFees;

        $totalCompanyExpenses = (float) CompanyExpense::where('status', 'approved')->sum('amount');
        $totalPayrollsPaid = (float) Payroll::where('status', 'paid')->sum('net_total');
        $totalCompanyOutflow = $totalCompanyExpenses + $totalPayrollsPaid;
        $netCompanyProfit = $revenue - $totalCompanyOutflow;

        // Treasury balances. Without a custody treasury, the clients' money sits in the company's.
        $companyTreasuryBalance = (float) Treasury::where('purpose', TreasuryPurpose::CompanyMain)->sum('current_balance');
        $hasCustodyTreasury = Treasury::where('purpose', TreasuryPurpose::ClientCustody)->exists();
        $custodyTreasuryBalance = (float) Treasury::where('purpose', TreasuryPurpose::ClientCustody)->sum('current_balance');

        // What the clients' custody should hold, from the books: receipts less approved spend and fees.
        $custodyOnBooks = (float) Project::whereNotIn('status', ['cancelled'])->sum('client_balance');

        return [
            Stat::make('رصيد خزينة الشركة', number_format($companyTreasuryBalance, 2).' ج.م')
                ->description($hasCustodyTreasury
                    ? 'السيولة المتاحة للشركة'
                    : '⚠ فيها كمان فلوس عهد العملاء ('.number_format($custodyOnBooks, 0).'): مفيش خزينة عهد')
                ->descriptionIcon($hasCustodyTreasury ? 'heroicon-m-building-library' : 'heroicon-m-exclamation-triangle')
                ->color($hasCustodyTreasury ? 'success' : 'warning'),

            Stat::make('عهد العملاء (دفترياً)', number_format($custodyOnBooks, 2).' ج.م')
                ->description($hasCustodyTreasury
                    ? 'في خزائن العهد: '.number_format($custodyTreasuryBalance, 0)
                    : 'دفعات العملاء ناقص المصروفات والإشراف')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('warning'),

            Stat::make('إيرادات الشركة', number_format($revenue, 2).' ج.م')
                ->description('إشراف: '.number_format($totalFeesEarned, 0).' | رسوم تصميم: '.number_format($designFees, 0))
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('success'),

            Stat::make('المصروفات العامة والرواتب', number_format($totalCompanyOutflow, 2).' ج.م')
                ->description('عمومية: '.number_format($totalCompanyExpenses, 0).' | رواتب: '.number_format($totalPayrollsPaid, 0))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('danger'),

            Stat::make('صافي أرباح الشركة', number_format($netCompanyProfit, 2).' ج.م')
                ->description($netCompanyProfit >= 0 ? 'فائض أرباح تشغيلية' : 'عجز تشغيلي مؤقت')
                ->descriptionIcon($netCompanyProfit >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($netCompanyProfit >= 0 ? 'success' : 'danger'),

            Stat::make('المشاريع الجارية', $activeProjectsCount)
                ->description('متوسط الإنجاز: '.number_format($avgProgress, 1).'%')
                ->descriptionIcon('heroicon-m-building-office')
                ->color('primary'),
        ];
    }
}
