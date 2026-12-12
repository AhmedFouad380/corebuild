<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Pages\FinancialReportPage;
use App\Filament\Resources\CompanyExpenseResource;
use App\Filament\Resources\EmployeeAdvanceResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\PayrollResource;
use App\Filament\Resources\ProjectExpenseResource;
use App\Filament\Resources\TreasuryResource;
use App\Filament\Widgets\StatsOverviewWidget;
use App\Models\CompanyExpense;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\ProjectExpense;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

/**
 * Opens every resource's list and create page as admin, so a broken form or table
 * (closures, permissions, relations) fails here instead of in the browser.
 */
class PanelSmokeTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    public function test_admin_can_open_every_resource_page(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        $this->get('/admin')->assertOk();

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            foreach (['index', 'create'] as $page) {
                if (! $resource::hasPage($page)) {
                    continue;
                }

                $this->get($resource::getUrl($page))
                    ->assertOk();
            }
        }
    }

    public function test_edit_pages_with_status_rules_render(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $treasury = $this->makeTreasury(TreasuryPurpose::CompanyMain, 100_000);
        $project = $this->makeProject();

        $records = [
            ProjectExpenseResource::class => ProjectExpense::create([
                'project_id' => $project->id, 'title' => 'خامات', 'expense_date' => now(),
                'amount' => 100, 'payment_source' => 'company_fund', 'status' => 'approved',
            ]),
            CompanyExpenseResource::class => CompanyExpense::create([
                'title' => 'إيجار', 'amount' => 100, 'expense_date' => now(), 'status' => 'approved',
            ]),
            PayrollResource::class => Payroll::create(['title' => 'رواتب', 'month' => 1, 'year' => 2026]),
            EmployeeAdvanceResource::class => EmployeeAdvance::create([
                'employee_id' => Employee::create(['name' => 'موظف', 'basic_salary' => 5_000])->id, 'amount' => 100, 'request_date' => now(),
            ]),
            TreasuryResource::class => $treasury,
            EmployeeResource::class => Employee::create(['name' => 'محاسب', 'basic_salary' => 6_000]),
        ];

        foreach ($records as $resource => $record) {
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }
    }

    public function test_financial_widgets_and_report_need_permission(): void
    {
        $this->actingAs($this->userWithRole('worker'));
        $this->assertFalse(StatsOverviewWidget::canView());
        $this->assertFalse(FinancialReportPage::canAccess());

        $this->actingAs($this->userWithRole('admin'));
        $this->assertTrue(StatsOverviewWidget::canView());
        $this->assertTrue(FinancialReportPage::canAccess());
    }
}
