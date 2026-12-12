<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\NotificationType;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectV2;
use App\Filament\Resources\ProjectResource\RelationManagers\MaterialRequestsRelationManager;
use App\Models\MaterialRequest;
use App\Models\User;
use App\Services\DetailedScheduleService;
use App\Services\MaterialSupplyService;
use App\Services\SupplyPlanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class SupplyPlanTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private User $admin;

    private User $engineer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->makeDesignProject();
        $this->engineer = $this->userWithRole('supervisor');
        $this->project->phases()->first()->update(['supervisor_id' => $this->engineer->id]);

        $this->approveDesignStages();
        $this->addTakeoff();
        $this->approveTakeoff();
        $this->approveEstimate();
    }

    private function approveSchedule(string $start = '2027-02-01'): void
    {
        $schedule = app(DetailedScheduleService::class);
        $schedule->generate($this->project->fresh(), CarbonImmutable::parse($start));
        $schedule->approve($this->project->fresh(), $this->admin);
    }

    private function request(): MaterialRequest
    {
        return MaterialRequest::where('project_id', $this->project->id)->where('auto_generated', true)->sole();
    }

    /** @return list<string> */
    private function received(User $user): array
    {
        return $user->fresh()->notifications()->pluck('type')->all();
    }

    public function test_approving_the_schedule_drafts_a_request_per_item_due_the_day_it_starts(): void
    {
        $this->approveSchedule();

        $request = $this->request();
        $this->assertSame(MaterialRequestStatus::Draft, $request->status);
        $this->assertSame('2027-02-01', $request->needed_by_date->toDateString());
        $this->assertSame('بورسلين', $request->items()->sole()->description);
        $this->assertGreaterThan(0, (float) $request->items()->sole()->quantity);
        $this->assertContains(NotificationType::SupplyRequestsGenerated->value, $this->received($this->engineer));
    }

    public function test_running_again_moves_drafts_and_leaves_sent_requests_alone(): void
    {
        $this->approveSchedule();
        $this->approveSchedule('2027-03-01');
        $this->assertSame('2027-03-01', $this->request()->needed_by_date->toDateString(), 'the draft follows the schedule');

        app(MaterialSupplyService::class)->submit($this->request(), $this->engineer);
        $result = app(SupplyPlanService::class)->generate($this->project->fresh(), $this->admin);

        $this->assertSame(['created' => 0, 'updated' => 0, 'removed' => 0], $result, 'what the engineer sent is not touched or duplicated');
        $this->assertSame(MaterialRequestStatus::Submitted, $this->request()->status);
    }

    public function test_any_engineer_of_the_project_confirms_a_draft_from_the_supply_tab(): void
    {
        $this->approveSchedule();
        $this->actingAs($this->engineer);

        Livewire::test(MaterialRequestsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProjectV2::class])
            ->assertSee('من الجدول')
            ->assertTableActionVisible('submit', $this->request())
            ->callTableAction('submit', $this->request());

        $this->assertSame(MaterialRequestStatus::Submitted, $this->request()->status);
        $this->assertSame($this->admin->id, $this->request()->requested_by, 'drafted when the admin approved the schedule');
    }

    public function test_engineers_are_reminded_five_days_before_and_admins_three_days_before(): void
    {
        $this->approveSchedule('2027-02-10');
        $plan = app(SupplyPlanService::class);
        $reminders = fn (User $user) => array_values(array_filter($this->received($user), fn ($type) => $type === NotificationType::SupplyPurchaseDue->value));

        $plan->purchaseReminders(CarbonImmutable::parse('2027-02-04'));
        $this->assertSame([], $reminders($this->engineer), '6 days before: nothing yet');

        $plan->purchaseReminders(CarbonImmutable::parse('2027-02-05'));
        $this->assertCount(1, $reminders($this->engineer));
        $this->assertSame([], $reminders($this->admin), 'the admin is told later');

        $plan->purchaseReminders(CarbonImmutable::parse('2027-02-06'));
        $plan->purchaseReminders(CarbonImmutable::parse('2027-02-07'));
        $this->assertCount(1, $reminders($this->engineer), 'once per date');
        $this->assertCount(1, $reminders($this->admin));
        $this->assertSame('urgent', $this->admin->notifications()->where('type', NotificationType::SupplyPurchaseDue->value)->first()->data['level']);
    }

    public function test_an_ordered_request_is_not_reminded(): void
    {
        $this->approveSchedule('2027-02-10');
        $this->request()->forceFill(['status' => MaterialRequestStatus::Ordered])->saveQuietly();

        $this->assertSame(['engineers' => 0, 'admins' => 0], app(SupplyPlanService::class)->purchaseReminders(CarbonImmutable::parse('2027-02-09')));
    }
}
