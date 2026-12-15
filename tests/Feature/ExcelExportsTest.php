<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Pages\FinancialReportPage;
use App\Filament\Resources\ProjectExpenseResource\Pages\ListProjectExpenses;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Resources\ProjectResource\Pages\ProjectAccounts;
use App\Filament\Resources\ProjectResource\Pages\ProjectSupply;
use App\Filament\Resources\ProjectResource\RelationManagers\ClientPaymentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Filament\Widgets\StatsOverviewWidget;
use App\Models\ClientPayment;
use App\Models\ExpenseType;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\Treasury;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ExcelExportsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $admin;

    private Project $project;

    private Treasury $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->company = $this->makeTreasury(TreasuryPurpose::CompanyMain, 50_000);
        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->project = $this->makeProject();

        $this->pay($this->project, 10_000);
        $this->expense($this->project, 4_000);
        $this->project->paymentMilestones()->create(['title' => 'رسوم التصميم', 'amount' => 1_500])
            ->update(['paid_at' => '2026-12-01', 'treasury_id' => $this->company->id, 'payment_method' => 'cash', 'received_by' => $this->admin->id]);
    }

    private function pay(Project $project, float $amount): void
    {
        ClientPayment::create([
            'project_id' => $project->id,
            'client_id' => $project->client_id,
            'payment_reference' => 'RCP-'.uniqid(),
            'amount' => $amount,
            'payment_date' => '2026-12-05',
        ]);
    }

    private function expense(Project $project, float $amount, ?int $typeId = null): ProjectExpense
    {
        return ProjectExpense::create([
            'project_id' => $project->id,
            'title' => 'خامات',
            'expense_date' => '2026-12-06',
            'amount' => $amount,
            'management_fee_rate' => 10,
            'payment_source' => 'client_custody',
            'status' => 'approved',
            'expense_type_id' => $typeId,
        ]);
    }

    /** @return array<string, list<list<mixed>>> sheet name => rows of the file the component downloaded */
    private function downloaded(Testable $component): array
    {
        $download = $component->effects['download'] ?? null;
        $this->assertNotNull($download, 'nothing was downloaded');
        $this->assertStringEndsWith('.xlsx', $download['name']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, base64_decode($download['content']));

        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        return $sheets;
    }

    public function test_money_of_a_deleted_project_is_left_out_of_the_report_and_dashboard(): void
    {
        $deleted = $this->makeProject();
        $this->pay($deleted, 8_000);
        $this->expense($deleted, 2_000);
        $deleted->paymentMilestones()->create(['title' => 'رسوم التصميم', 'amount' => 20_000])
            ->update(['paid_at' => '2026-12-07', 'treasury_id' => $this->company->id, 'payment_method' => 'cash', 'received_by' => $this->admin->id]);

        $this->assertSame(21_500.0, Livewire::test(FinancialReportPage::class)->instance()->getSummaryStats()['design_fees']);

        $deleted->delete();

        $stats = Livewire::test(FinancialReportPage::class)->instance()->getSummaryStats();
        $this->assertSame(4000.0, $stats['total_expenses']);
        $this->assertSame(1500.0, $stats['design_fees']);
        $this->assertSame(1900.0, $stats['revenue']);
        $this->assertSame(10_000.0, $stats['total_paid']);

        Livewire::test(StatsOverviewWidget::class)
            ->assertSee('1,900.00')
            ->assertSee('رسوم تصميم: 1,500')
            ->assertDontSee('21,900.00');

        // Restoring the project brings its money back.
        $deleted->restore();
        $this->assertSame(21_500.0, Livewire::test(FinancialReportPage::class)->instance()->getSummaryStats()['design_fees']);
    }

    public function test_the_financial_report_counts_design_fees_as_revenue_and_exports_every_sheet(): void
    {
        $report = Livewire::test(FinancialReportPage::class);

        $stats = $report->instance()->getSummaryStats();
        $this->assertSame(4000.0, $stats['total_expenses']);
        $this->assertSame(400.0, $stats['total_fees']);
        $this->assertSame(1500.0, $stats['design_fees']);
        $this->assertSame(1900.0, $stats['revenue']);
        $this->assertSame(5600.0, $stats['net_balance']); // the custody balance, design fees left out

        $sheets = $this->downloaded($report->call('exportExcel'));

        $this->assertSame(['الملخص', 'المشاريع', 'المصروفات', 'دفعات العملاء', 'رسوم التصميم'], array_keys($sheets));
        $this->assertContains(['إيرادات الشركة (إشراف + تصميم)', 1900], $sheets['الملخص']);
        $this->assertContains(['رسوم التصميم', 1500], array_map(fn ($row) => [$row[3] ?? null, $row[4] ?? null], $sheets['رسوم التصميم']));
    }

    public function test_the_report_has_no_balance_while_filtered_by_expense_type(): void
    {
        $type = ExpenseType::create(['name' => 'سباكة']);
        $this->expense($this->project, 1_000, $type->id);

        $report = Livewire::test(FinancialReportPage::class)->set('expense_type_id', $type->id);
        $stats = $report->instance()->getSummaryStats();

        $this->assertSame(1000.0, $stats['total_expenses']);
        $this->assertNull($stats['net_balance']);
        $this->assertNull($report->instance()->getProjectsSummary()->first()->display_balance);
        $report->assertSee('الرصيد مش بيتحسب');
    }

    public function test_the_report_only_covers_projects_the_user_can_see(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo('view_financial_reports');
        $mine = $this->makeProject();
        $mine->update(['project_manager_id' => $manager->id, 'name' => 'مشروعي']);
        $this->expense($mine, 700);

        $this->actingAs($manager);
        $report = Livewire::test(FinancialReportPage::class);

        $this->assertSame(700.0, $report->instance()->getSummaryStats()['total_expenses']);
        $this->assertSame(0.0, $report->instance()->getSummaryStats()['design_fees']);
        $this->assertSame([$mine->id], $report->instance()->getProjectsSummary()->pluck('id')->all());
    }

    public function test_tables_export_what_they_show(): void
    {
        $sheets = $this->downloaded(Livewire::test(ListProjectExpenses::class)->callTableAction('export_excel'));
        $rows = reset($sheets);
        $headings = $rows[0];
        $this->assertContains('أتعاب الإشراف', $headings);
        $this->assertSame('خامات', $rows[1][array_search('البيان', $headings)]);
        $this->assertEquals(4000, $rows[1][array_search('المبلغ', $headings)]);
        $this->assertSame('الإجمالي', end($rows)[0]);

        $sheets = $this->downloaded(Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectSupply::class])
            ->callTableAction('export_excel'));
        $this->assertNotContains('المشروع', reset($sheets)[0]);

        $sheets = $this->downloaded(Livewire::test(ClientPaymentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectAccounts::class])
            ->callTableAction('export_excel'));
        $rows = reset($sheets);
        $this->assertEquals(10000, $rows[1][array_search('المبلغ', $rows[0])]);

        $sheets = $this->downloaded(Livewire::test(ListProjects::class)->callTableAction('export_excel'));
        $this->assertContains('رصيد العهدة', reset($sheets)[0]);
    }

    public function test_statement_print_and_excel_need_the_finance_permissions(): void
    {
        $this->get(route('statements.project', $this->project))->assertOk()->assertSee('كشف حساب');

        $this->actingAs(User::factory()->create());
        $this->get(route('statements.project', $this->project))->assertForbidden();
        $this->get(route('statements.project', ['project' => $this->project, 'format' => 'xlsx']))->assertForbidden();
        $this->get(route('statements.client', $this->project->client_id))->assertForbidden();
    }
}
