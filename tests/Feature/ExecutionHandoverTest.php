<?php

namespace Tests\Feature;

use App\Enums\ServiceScope;
use App\Enums\TreasuryPurpose;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Models\BudgetLine;
use App\Models\ProjectItem;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\WorkItem;
use App\Services\DetailedScheduleService;
use App\Services\ExecutionHandoverService;
use App\Services\PaymentPlanService;
use App\Services\ProjectCloneService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ExecutionHandoverTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private ProjectTemplate $executionTemplate;

    private ExecutionHandoverService $handover;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->handover = app(ExecutionHandoverService::class);

        $this->executionTemplate = ProjectTemplate::create(['name' => 'تشطيب شقة', 'is_active' => true]);
        $phase = $this->executionTemplate->phases()->create(['name' => 'التشطيبات', 'order_index' => 1, 'default_weight' => 100]);
        $phase->subPhases()->create(['name' => 'أرضيات', 'default_weight' => 50, 'order_index' => 1, 'duration_days' => 10]);
        $phase->subPhases()->create(['name' => 'دهانات', 'default_weight' => 50, 'order_index' => 2, 'duration_days' => 10]);
    }

    /** Design, takeoff, BOQ and schedule all approved: ready for execution. */
    private function finishDesign(): void
    {
        $this->makeDesignProject(ServiceScope::Design);
        $this->approveDesignStages();
        $this->addTakeoff();
        $this->approveTakeoff();

        // The floor item belongs to the "أرضيات" stage of the execution template.
        WorkItem::where('code', 'WI-TILE-FLOOR')->update([
            'sub_phase_template_id' => $this->executionTemplate->phases()->first()->subPhases()->where('name', 'أرضيات')->value('id'),
        ]);

        $this->approveEstimate();
        app(DetailedScheduleService::class)->generate($this->project, CarbonImmutable::parse('2027-04-01'));
        app(DetailedScheduleService::class)->approve($this->project->fresh(), auth()->user());
        $this->project->refresh();
    }

    public function test_blockers_list_what_is_missing(): void
    {
        $this->makeDesignProject();

        $blockers = $this->handover->blockers($this->project);

        $this->assertCount(3, $blockers);
        $this->assertStringContainsString('المعاينة ورفع المقاسات', $blockers[0]);
        $this->assertStringContainsString('المقايسة', $blockers[1]);
        $this->assertStringContainsString('الجدول', $blockers[2]);

        $this->expectException(BusinessRuleException::class);
        $this->handover->start($this->project, $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());
    }

    public function test_execution_only_projects_have_nothing_to_hand_over(): void
    {
        $project = $this->makeProject();

        $this->assertStringContainsString('تنفيذ من الأول', $this->handover->blockers($project)[0]);
    }

    public function test_starting_execution_adds_its_phases_after_design_and_links_the_boq(): void
    {
        $this->finishDesign();
        $designPhases = $this->project->phases()->count();
        $floor = ProjectItem::where('project_id', $this->project->id)->firstOrFail();
        $this->assertSame('2027-04-01', $floor->planned_start->toDateString());

        $this->handover->start($this->project, $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());
        $project = $this->project->fresh();

        $this->assertSame(ServiceScope::DesignExecution, $project->service_scope, 'a design-only client who goes on to execution');
        $this->assertSame('2027-05-01', $project->execution_started_at->toDateString());
        $this->assertSame('in_progress', $project->status);

        $execution = $project->phases()->where('name', 'التشطيبات')->firstOrFail();
        $this->assertSame($designPhases + 1, $execution->order_index, 'after the design phases');
        $this->assertFalse($execution->is_sequential);

        $floorStage = $execution->subPhases()->where('name', 'أرضيات')->firstOrFail();
        $this->assertSame($floorStage->id, $floor->fresh()->project_sub_phase_id);
        $this->assertSame($floorStage->id, BudgetLine::where('project_item_id', $floor->id)->value('project_sub_phase_id'));

        $this->assertSame('2027-05-01', $floor->fresh()->planned_start->toDateString(), 'the schedule moves to the real start');
        $this->assertNotNull($project->schedule_approved_at, 'and stays approved');
        $this->assertSame('2027-05-10', $project->expected_end_date->toDateString(), 'flooring default: 10 days');

        // Execution stages are not chained: any of them can start.
        $execution->subPhases()->where('name', 'دهانات')->first()->startWork('2027-05-01', 10);
        $this->assertSame([], ProjectSubPhase::locksFor($project->id));
    }

    public function test_execution_starts_once(): void
    {
        $this->finishDesign();
        $this->handover->start($this->project, $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());

        $this->expectExceptionMessage('التنفيذ بدأ خلاص');
        $this->handover->start($this->project->fresh(), $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());
    }

    public function test_a_design_template_cannot_be_used_for_execution(): void
    {
        $this->finishDesign();
        $design = ProjectTemplate::where('service_scope', ServiceScope::Design->value)->firstOrFail();

        $this->expectExceptionMessage('قالب تنفيذ');
        $this->handover->start($this->project, $design, CarbonImmutable::parse('2027-05-01'), auth()->user());
    }

    public function test_project_page_button_starts_execution(): void
    {
        $this->finishDesign();

        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->assertActionVisible('start_execution')
            ->callAction('start_execution', ['template_id' => $this->executionTemplate->id, 'start' => '2027-05-01'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('start_execution');

        $this->assertNotNull($this->project->fresh()->execution_started_at);

        $supervisor = $this->userWithRole('supervisor');
        $other = $this->makeDesignProjectRecord();
        $other->update(['project_manager_id' => $supervisor->id]);
        $this->actingAs($supervisor);
        Livewire::test(ViewProject::class, ['record' => $other->getRouteKey()])
            ->assertActionHidden('start_execution');
    }

    public function test_the_whole_design_journey_end_to_end(): void
    {
        $company = $this->makeTreasury(TreasuryPurpose::CompanyMain);
        $this->makeDesignProject(ServiceScope::Design);

        // Payment plan: the visit fee first, deducted from the design fee.
        $plans = app(PaymentPlanService::class);
        $plans->apply($this->project, 30000, $plans->suggest($this->project, 30000, 2000));
        $collect = fn ($m) => $m->update(['paid_at' => '2027-01-01', 'treasury_id' => $company->id]);

        try {
            $this->stages[0]->startWork('2027-01-01', 2);
            $this->fail('The visit waits for its fee.');
        } catch (BusinessRuleException) {
        }

        $this->project->paymentMilestones()->get()->each($collect);
        $this->approveDesignStages();
        $this->addTakeoff();
        $this->approveTakeoff();
        $this->approveEstimate();
        $schedule = app(DetailedScheduleService::class);
        $schedule->generate($this->project, CarbonImmutable::parse('2027-04-01'));
        $schedule->approve($this->project->fresh(), auth()->user());

        $chain = ProjectSubPhase::sequentialChain($this->project->id);
        $this->assertTrue($chain->every(fn ($stage) => $stage->status === 'approved'), 'every design stage is approved');
        $this->assertSame(30000.0, $this->balanceOf($company), 'the design fee is company revenue');
        $this->assertSame([], $this->handover->blockers($this->project->fresh()));

        $this->handover->start($this->project->fresh(), $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());
        $this->assertSame(ServiceScope::DesignExecution, $this->project->fresh()->service_scope);
    }

    private function makeDesignProjectRecord()
    {
        $project = $this->makeProject();
        $project->update(['service_scope' => ServiceScope::Design]);

        return $project;
    }
}
