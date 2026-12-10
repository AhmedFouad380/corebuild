<?php

namespace Tests\Feature;

use App\Enums\ServiceScope;
use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Client\Resources\ProjectResource\Pages\ViewProject as ClientViewProject;
use App\Filament\Client\Resources\ProjectResource\RelationManagers\PaymentMilestonesRelationManager as ClientMilestones;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\PaymentMilestonesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Models\Project;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\Treasury;
use App\Services\PaymentPlanService;
use App\Services\ProjectCloneService;
use Database\Seeders\DesignProjectTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class StagePaymentsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private Treasury $company;

    private Treasury $custody;

    /** @var list<ProjectSubPhase> */
    private array $stages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->company = $this->makeTreasury(TreasuryPurpose::CompanyMain);
        $this->custody = $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->seed(DesignProjectTemplateSeeder::class);

        $this->project = $this->makeProject();
        $this->project->update(['service_scope' => ServiceScope::Design, 'status' => 'planned']);
        app(ProjectCloneService::class)->cloneTemplateToProject(
            $this->project,
            ProjectTemplate::where('name', DesignProjectTemplateSeeder::NAME)->firstOrFail(),
        );
        $this->stages = ProjectSubPhase::sequentialChain($this->project->id)->all();
    }

    private function plan(float $fee = 30000, float $visit = 2000): void
    {
        $service = app(PaymentPlanService::class);
        $service->apply($this->project, $fee, $service->suggest($this->project, $fee, $visit));
    }

    private function collect(ProjectPaymentMilestone $milestone): void
    {
        $milestone->update(['paid_at' => '2027-01-01', 'treasury_id' => $this->company->id, 'payment_method' => 'cash', 'received_by' => auth()->id()]);
    }

    public function test_suggested_plan_puts_the_visit_first_and_splits_the_rest(): void
    {
        $rows = app(PaymentPlanService::class)->suggest($this->project, 30000, 2000);

        $this->assertSame([2000.0, 14000.0, 8400.0, 5600.0], array_column($rows, 'amount'));
        $this->assertSame(30000.0, array_sum(array_column($rows, 'amount')), 'the visit fee is deducted from the design fee');
        $this->assertTrue($rows[0]['is_site_visit']);
        $this->assertSame([$this->stages[0]->id, $this->stages[1]->id, $this->stages[2]->id, $this->stages[3]->id], array_column($rows, 'project_sub_phase_id'));
    }

    public function test_rounding_leftovers_go_to_the_last_payment(): void
    {
        $rows = app(PaymentPlanService::class)->suggest($this->project, 10000.01, 1000);

        $this->assertEqualsWithDelta(10000.01, array_sum(array_column($rows, 'amount')), 0.001);
    }

    public function test_plan_must_add_up_to_the_design_fee(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('لازم يساوي رسوم التصميم');

        app(PaymentPlanService::class)->apply($this->project, 30000, [
            ['title' => 'المعاينة', 'amount' => 2000, 'project_sub_phase_id' => $this->stages[0]->id],
            ['title' => 'الباقي', 'amount' => 20000],
        ]);
    }

    public function test_applying_a_plan_records_the_fee_and_replaces_the_previous_plan(): void
    {
        $this->plan();
        $this->plan(40000, 3000);

        $this->assertSame('40000.00', $this->project->fresh()->design_fee);
        $this->assertSame(4, $this->project->paymentMilestones()->count());
        $this->assertSame('3000.00', $this->project->paymentMilestones()->first()->amount);
    }

    public function test_a_plan_cannot_be_replaced_once_a_payment_is_collected(): void
    {
        $this->plan();
        $this->collect($this->project->paymentMilestones()->first());

        $this->expectException(BusinessRuleException::class);
        $this->plan(50000, 2000);
    }

    public function test_a_stage_waits_for_its_payment_and_collecting_it_posts_company_revenue(): void
    {
        $this->plan();
        $visitFee = $this->project->paymentMilestones()->first();

        try {
            $this->stages[0]->startWork('2027-01-01', 2);
            $this->fail('A stage with an unpaid payment should not start.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('رسوم المعاينة', $e->getMessage());
        }
        $this->assertSame('pending', $this->stages[0]->fresh()->status);

        $this->collect($visitFee);
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->assertSame('in_progress', $this->stages[0]->fresh()->status);

        $this->assertSame(2000.0, $this->balanceOf($this->company));
        $this->assertSame(0.0, $this->balanceOf($this->custody), 'design fees are not client custody');
        $this->assertSame('0.00', $this->project->fresh()->total_paid_by_client);
        $this->assertSame(TreasuryTransactionType::DesignFeeReceipt, $visitFee->treasuryTransactions()->first()->transaction_type);
    }

    public function test_the_next_stage_needs_both_the_previous_approval_and_its_own_payment(): void
    {
        $this->plan();
        [$visitFee, $designDeposit] = $this->project->paymentMilestones()->get()->all();
        $this->collect($visitFee);
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->stages[0]->markAsApproved(auth()->id());

        $this->assertSame($designDeposit->id, $this->stages[1]->duePayment()?->id);
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('مستنية تحصيل دفعة');
        $this->stages[1]->startWork('2027-01-03', 7);
    }

    public function test_an_override_opens_the_stage_but_the_payment_stays_due(): void
    {
        $this->plan();
        $visitFee = $this->project->paymentMilestones()->first();
        $visitFee->update(['override_by' => auth()->id(), 'override_at' => now(), 'override_reason' => 'عميل قديم، هيدفع في الموقع']);

        $this->stages[0]->startWork('2027-01-01', 2);

        $this->assertSame('in_progress', $this->stages[0]->fresh()->status);
        $this->assertFalse($visitFee->fresh()->isPaid());
        $this->assertTrue($visitFee->fresh()->isOverridden());
    }

    public function test_cancelling_a_collection_reverses_the_treasury_and_paid_payments_cannot_be_deleted(): void
    {
        $this->plan();
        $visitFee = $this->project->paymentMilestones()->first();
        $this->collect($visitFee);

        try {
            $visitFee->delete();
            $this->fail('A collected payment should not be deleted.');
        } catch (BusinessRuleException) {
            $this->assertNotNull($visitFee->fresh());
        }

        $visitFee->update(['paid_at' => null, 'treasury_id' => null]);
        $this->assertSame(0.0, $this->balanceOf($this->company));
        $visitFee->delete();
        $this->assertSoftDeleted($visitFee);
    }

    public function test_a_payment_cannot_point_to_another_projects_stage(): void
    {
        $other = $this->makeProject();
        $foreign = $other->phases()->create(['name' => 'x'])->subPhases()->create(['name' => 'y']);

        $this->expectException(BusinessRuleException::class);
        $this->project->paymentMilestones()->create(['title' => 'غلط', 'amount' => 100, 'project_sub_phase_id' => $foreign->id]);
    }

    public function test_a_payment_added_to_a_started_stage_does_not_block_it(): void
    {
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->project->paymentMilestones()->create(['title' => 'متأخرة', 'amount' => 500, 'project_sub_phase_id' => $this->stages[0]->id]);

        $this->stages[0]->markAsApproved(auth()->id());

        $this->assertSame('approved', $this->stages[0]->fresh()->status);
        $this->assertSame([], ProjectSubPhase::paymentLocksFor($this->project->id));
    }

    public function test_payments_tab_builds_the_plan_and_collects(): void
    {
        $component = Livewire::test(PaymentMilestonesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->mountTableAction('payment_plan')
            ->setTableActionData(['design_fee' => 30000, 'visit_fee' => 2000])
            ->assertTableActionDataSet(fn (array $data) => count($data['rows']) === 4)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(4, $this->project->paymentMilestones()->count());
        $visitFee = $this->project->paymentMilestones()->first();

        $component->callTableAction('collect', $visitFee, ['paid_at' => '2027-01-01', 'treasury_id' => $this->company->id, 'payment_method' => 'bank_transfer'])
            ->assertHasNoTableActionErrors()
            ->assertSee('2,000.00')
            ->assertTableActionHidden('payment_plan');

        $this->assertTrue($visitFee->fresh()->isPaid());
        $this->assertSame(auth()->id(), $visitFee->fresh()->received_by);
    }

    public function test_stages_tab_marks_stages_waiting_for_a_payment(): void
    {
        $this->plan();

        Livewire::test(SubPhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertSee('💰 مستنية دفعة')
            ->assertSee('مستنية تحصيل: رسوم المعاينة')
            ->assertTableActionHidden('start_single_work', $this->stages[0]);
    }

    public function test_only_override_permission_can_open_a_stage_before_payment(): void
    {
        $this->plan();
        $visitFee = $this->project->paymentMilestones()->first();

        $this->actingAs($this->userWithRole('project_manager'));
        Livewire::test(PaymentMilestonesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionVisible('collect', $visitFee)
            ->assertTableActionHidden('override', $visitFee);

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(PaymentMilestonesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('override', $visitFee, ['override_reason' => 'اتفاق مع المدير'])
            ->assertHasNoTableActionErrors();

        $this->assertTrue($visitFee->fresh()->isOverridden());

        $this->actingAs($this->userWithRole('supervisor'));
        $this->assertFalse(PaymentMilestonesRelationManager::canViewForRecord($this->project, ViewProject::class));
    }

    public function test_client_sees_the_stage_payments_of_their_project(): void
    {
        $this->plan();
        $clientUser = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $clientUser->id]);
        $this->actingAs($clientUser);
        Filament::setCurrentPanel(Filament::getPanel('client'));

        Livewire::test(ClientMilestones::class, ['ownerRecord' => $this->project, 'pageClass' => ClientViewProject::class])
            ->assertOk()
            ->assertSee('رسوم المعاينة')
            ->assertSee('مخصومة من رسوم التصميم')
            ->assertCanSeeTableRecords($this->project->paymentMilestones()->get());
    }
}
