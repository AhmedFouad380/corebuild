<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ProjectResource;
use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\Treasury;
use App\Services\AccountStatementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class AccountStatementTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private Treasury $company;

    private AccountStatementService $statements;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->company = $this->makeTreasury(TreasuryPurpose::CompanyMain, 50_000);
        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->project = $this->makeProject(); // cost plus 10%
        $this->statements = app(AccountStatementService::class);

        $this->pay(10_000, '2027-01-05');
        $this->expense(4_000, '2027-01-10');
        $this->expense(999, '2027-01-11', 'pending_review');
        $this->project->paymentMilestones()->create(['title' => 'رسوم التصميم', 'amount' => 1_500])
            ->update(['paid_at' => '2027-01-02', 'treasury_id' => $this->company->id, 'payment_method' => 'cash', 'received_by' => auth()->id()]);
        $this->project->paymentMilestones()->create(['title' => 'الدفعة التانية', 'amount' => 3_000]);
    }

    private function pay(float $amount, string $date): void
    {
        ClientPayment::create([
            'project_id' => $this->project->id,
            'client_id' => $this->project->client_id,
            'payment_reference' => 'RCP-'.uniqid(),
            'amount' => $amount,
            'payment_date' => $date,
        ]);
    }

    private function expense(float $amount, string $date, string $status = 'approved'): void
    {
        ProjectExpense::create([
            'project_id' => $this->project->id,
            'title' => 'خامات',
            'expense_date' => $date,
            'amount' => $amount,
            'management_fee_rate' => 10,
            'payment_source' => 'client_custody',
            'status' => $status,
        ]);
    }

    public function test_client_statement_charges_expenses_fees_and_stage_payments_against_what_was_paid(): void
    {
        $statement = $this->statements->client($this->project->client);

        $this->assertSame([
            ['2027-01-02', 'رسوم مرحلة', 1500.0, 0.0, 1500.0],
            ['2027-01-02', 'تحصيل', 0.0, 1500.0, 0.0],
            ['2027-01-05', 'دفعة', 0.0, 10000.0, -10000.0],
            ['2027-01-10', 'مصروف', 4000.0, 0.0, -6000.0],
            ['2027-01-10', 'نسبة إشراف', 400.0, 0.0, -5600.0],
        ], array_map(fn (array $l) => [$l['date']->toDateString(), $l['kind'], $l['debit'], $l['credit'], $l['balance']], $statement['lines']));

        $this->assertSame(-5600.0, $statement['closing'], 'credit left with us; the pending expense is not in it');
        $this->assertSame([['project' => $this->project->name, 'title' => 'الدفعة التانية', 'amount' => 3000.0]], $statement['pending']);
    }

    public function test_project_statement_shows_money_in_and_out(): void
    {
        $statement = $this->statements->project($this->project);

        $this->assertSame(10000.0, $statement['debit'], 'the client\'s payments; the design fee is company revenue');
        $this->assertSame(4400.0, $statement['credit'], 'approved expenses and their fee');
        $this->assertSame(5600.0, $statement['closing']);
        $this->assertSame((float) $this->project->fresh()->client_balance, $statement['closing'], 'the custody balance');
        $this->assertSame(400.0, $statement['fees']);
        $this->assertSame(1500.0, $statement['design_fees']);
        $this->assertSame(1, $statement['pending_expenses']);
    }

    public function test_a_period_starts_from_the_balance_before_it(): void
    {
        $statement = $this->statements->client($this->project->client, from: CarbonImmutable::parse('2027-01-06'));

        $this->assertSame(-10000.0, $statement['opening']);
        $this->assertCount(2, $statement['lines']);
        $this->assertSame(-5600.0, $statement['closing']);
    }

    public function test_a_fixed_price_project_charges_the_contract_not_the_expenses(): void
    {
        $this->project->contract->update(['pricing_model' => 'fixed_price', 'total_amount' => 250_000, 'start_date' => '2027-01-01']);

        $statement = $this->statements->client($this->project->fresh()->client);

        $this->assertSame(250000.0 + 1500.0, $statement['debit']);
        $this->assertNotContains('مصروف', array_column($statement['lines'], 'kind'));
    }

    public function test_pages_open_for_finance_users_only(): void
    {
        $this->get(ClientResource::getUrl('statement', ['record' => $this->project->client_id]))
            ->assertOk()->assertSee('كشف حساب العميل')->assertSee('5,600.00')->assertSee('الدفعة التانية');
        $this->get(ProjectResource::getUrl('statement', ['record' => $this->project]))
            ->assertOk()->assertSee('كشف حساب المشروع')->assertSee('5,600.00')->assertSee('رسوم تصميم متحصّلة');

        $this->get(route('statements.project', ['project' => $this->project, 'from' => '2027-01-01']))
            ->assertOk()->assertSee('طباعة / حفظ PDF')->assertSee('5,600.00')->assertSee('المحاسب');
        $this->get(route('statements.client', ['client' => $this->project->client_id]))
            ->assertOk()->assertSee('5,600.00 له')->assertSee('الدفعة التانية');

        $excel = $this->get(route('statements.client', ['client' => $this->project->client_id, 'format' => 'xlsx']));
        $excel->assertOk()->assertDownload();
        $this->assertStringContainsString('spreadsheetml', $excel->headers->get('Content-Type'));

        $this->actingAs($this->userWithRole('supervisor'));
        $this->get(ProjectResource::getUrl('statement', ['record' => $this->project]))->assertNotFound(); // not their project
        $this->assertContains($this->get(ClientResource::getUrl('statement', ['record' => $this->project->client_id]))->status(), [403, 404]);

        $manager = $this->userWithRole('project_manager');
        $manager->revokePermissionTo('view_project_financials');
        $manager->roles->each(fn ($role) => $role->revokePermissionTo('view_project_financials'));
        $this->actingAs($manager->fresh());
        $this->get(ProjectResource::getUrl('statement', ['record' => $this->project]))->assertForbidden(); // sees the project, not its money
    }
}
