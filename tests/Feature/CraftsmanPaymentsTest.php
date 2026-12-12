<?php

namespace Tests\Feature;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\CraftsmanRateType;
use App\Enums\CraftsmanTrade;
use App\Enums\NotificationType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\CraftsmanResource\Pages\EditCraftsman;
use App\Filament\Resources\CraftsmanResource\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\ProjectResource\Pages\ProjectAccounts;
use App\Filament\Resources\ProjectResource\RelationManagers\CraftsmanAssignmentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\CraftsmanPaymentsRelationManager;
use App\Models\BudgetLine;
use App\Models\Craftsman;
use App\Models\CraftsmanAssignment;
use App\Models\CraftsmanPayment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\User;
use App\Services\CraftsmanPaymentService;
use App\Services\ProjectAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class CraftsmanPaymentsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private ProjectPhase $phase;

    private Craftsman $painter;

    private User $admin;

    private CraftsmanPaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 10:00:00');

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->project = $this->makeProject();
        $this->phase = ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'التشطيب', 'order_index' => 1]);
        $this->painter = Craftsman::create(['name' => 'عم حسن', 'trade' => CraftsmanTrade::cases()[0], 'phone' => '0111']);
        $this->service = app(CraftsmanPaymentService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function assign(array $overrides = []): CraftsmanAssignment
    {
        return CraftsmanAssignment::create(array_merge([
            'project_id' => $this->project->id,
            'craftsman_id' => $this->painter->id,
            'project_phase_id' => $this->phase->id,
            'scope' => 'دهانات الشقة',
            'start_date' => '2026-12-11',
            'duration_days' => 20,
            'rate_type' => CraftsmanRateType::LumpSum,
            'agreed_amount' => 10_000,
            'advance_amount' => 3_000,
            'retention_percent' => 10,
        ], $overrides));
    }

    public function test_the_advance_falls_due_on_the_start_and_follows_the_booking_until_paid(): void
    {
        $assignment = $this->assign();

        $advance = $assignment->payments()->sole();
        $this->assertSame(CraftsmanPayment::ADVANCE, $advance->kind);
        $this->assertSame('3000.00', $advance->due_amount);
        $this->assertSame('2026-12-11', $advance->due_date->toDateString());

        $assignment->update(['advance_amount' => 2_500, 'start_date' => '2026-12-14']);
        $this->assertSame(['2500.00', '2026-12-14'], [$advance->fresh()->due_amount, $advance->fresh()->due_date->toDateString()]);

        $assignment->update(['advance_amount' => 0]);
        $this->assertSame(CraftsmanPayment::CANCELLED, $advance->fresh()->status);
    }

    public function test_progress_claims_deduct_retention_and_what_was_paid_so_a_difference_carries_over(): void
    {
        $line = BudgetLine::create(['project_id' => $this->project->id, 'name' => 'دهانات', 'labor_budget' => 10_000, 'cost_budget' => 10_000, 'craftsman_id' => $this->painter->id]);
        $assignment = $this->assign(['budget_line_id' => $line->id]);
        $today = CarbonImmutable::today();

        // He took 3,500 instead of the 3,000 advance.
        $expense = $this->service->pay($assignment->payments()->sole(), 3_500, $today, 'supervisor_pocket', $this->admin);
        $this->assertSame([$this->painter->id, $line->id, '3500.00'], [$expense->craftsman_id, $expense->budget_line_id, $expense->amount]);
        $this->assertSame('approved', $expense->status);

        // 50% done: 5,000 − 500 retention − 3,500 paid = 1,000.
        $claim = $this->service->certify($assignment, 50, null, $today);
        $this->assertSame(['5000.00', '1000.00'], [$claim->earned_amount, $claim->due_amount]);
        $this->assertSame(CraftsmanAssignmentStatus::Active, $assignment->fresh()->status);

        $this->service->pay($claim, 800, $today, 'supervisor_pocket', $this->admin);

        // 100% done: 10,000 − 1,000 retention − 4,300 paid = 4,700; the retention waits for handover.
        $this->assertSame('4700.00', $this->service->certify($assignment->fresh(), 100, null, $today)->due_amount);

        // Handover: 10,000 − 4,300 paid − 4,700 due = the 1,000 retention.
        $final = $this->service->settle($assignment->fresh(), null, null, $today, $today->addDays(3));
        $this->assertSame(['final', '1000.00'], [$final->kind, $final->due_amount]);
        $this->assertTrue($assignment->fresh()->isSettled());

        $this->assertSame(4_300.0, (float) ProjectExpense::where('craftsman_id', $this->painter->id)->sum('amount'));
    }

    public function test_by_the_unit_the_claims_and_the_settlement_use_the_measured_quantity(): void
    {
        $assignment = $this->assign(['rate_type' => CraftsmanRateType::PerUnit, 'unit_rate' => 100, 'agreed_quantity' => 100, 'agreed_amount' => null, 'advance_amount' => 0]);
        $this->assertSame('10000.00', $assignment->fresh()->agreed_amount, 'rate x quantity');

        $claim = $this->service->certify($assignment, null, 40, CarbonImmutable::today());
        $this->assertSame(['4000.00', '3600.00', '40.00'], [$claim->earned_amount, $claim->due_amount, $claim->progress_percent]);

        // The final measurement came out at 112 m².
        $final = $this->service->settle($assignment->fresh(), 112, null, CarbonImmutable::today(), CarbonImmutable::today());
        $this->assertSame('11200.00', $assignment->fresh()->final_amount);
        $this->assertSame('7600.00', $final->due_amount);
    }

    public function test_nothing_is_due_when_the_payments_already_cover_the_work(): void
    {
        $assignment = $this->assign();

        $this->expectException(BusinessRuleException::class);
        $this->service->certify($assignment, 20, null, CarbonImmutable::today()); // 2,000 − 200 < 3,000 advance due
    }

    public function test_approving_the_booked_sub_phase_makes_the_whole_work_due(): void
    {
        $sub = ProjectSubPhase::create(['project_phase_id' => $this->phase->id, 'name' => 'دهانات', 'weight' => 10, 'status' => 'submitted']);
        $assignment = $this->assign(['project_sub_phase_id' => $sub->id, 'advance_amount' => 0]);

        $sub->markAsApproved($this->admin->id);

        $claim = $assignment->payments()->where('kind', CraftsmanPayment::PROGRESS)->sole();
        $this->assertSame('9000.00', $claim->due_amount);
        $this->assertSame('2026-12-10', $claim->due_date->toDateString());
    }

    public function test_the_manager_and_admins_are_reminded_two_days_before_once(): void
    {
        $manager = $this->userWithRole('project_manager');
        $this->project->update(['project_manager_id' => $manager->id]);
        $assignment = $this->assign(['start_date' => '2026-12-20']); // advance due in 10 days

        $this->assertSame(0, $this->service->remind());

        $this->travelTo('2026-12-18 08:00:00');
        $this->assertSame(1, $this->service->remind(CarbonImmutable::today()));
        $this->assertSame(0, $this->service->remind(CarbonImmutable::today()), 'once');

        foreach ([$manager, $this->admin] as $user) {
            $this->assertSame(1, $user->notifications()->where('type', NotificationType::CraftsmanPaymentDue->value)->count());
        }

        $this->assertNotNull($assignment->payments()->sole()->reminded_at);
    }

    public function test_the_screens_claim_pay_and_alert(): void
    {
        $assignment = $this->assign(['start_date' => '2026-12-10']);

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectAccounts::class])
            ->callTableAction('certify', $assignment, ['percent' => 60, 'due_date' => '2026-12-12'])
            ->assertHasNoTableActionErrors();

        $claim = $assignment->payments()->where('kind', CraftsmanPayment::PROGRESS)->sole();
        $this->assertSame('2400.00', $claim->due_amount); // 6,000 − 600 − 3,000

        $alerts = collect(app(ProjectAlerts::class)->for($this->project, $this->admin))->where('section', 'accounts');
        $this->assertNotEmpty($alerts->where('level', ProjectAlerts::WARNING));

        $advance = $assignment->payments()->where('kind', CraftsmanPayment::ADVANCE)->sole();
        Livewire::test(CraftsmanPaymentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectAccounts::class])
            ->assertCanSeeTableRecords([$advance, $claim])
            ->callTableAction('pay', $advance, ['amount' => 2_800, 'date' => '2026-12-10', 'source' => 'supervisor_pocket'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(['paid', '2800.00', '-200.00'], [$advance->fresh()->status, $advance->fresh()->paid_amount, number_format($advance->fresh()->difference(), 2, '.', '')]);
        $this->assertSame(7_200.0, $assignment->fresh()->balance());

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectAccounts::class])
            ->mountTableAction('create')
            ->assertSee('خطة الصرف');

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ProjectAccounts::class])
            ->mountTableAction('statement', $assignment)
            ->assertSee('الباقي له');

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $this->painter, 'pageClass' => EditCraftsman::class])
            ->assertCanSeeTableRecords([$advance])
            ->assertSee('الباقي له 7,200');
    }
}
