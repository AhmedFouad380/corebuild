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

    public function test_the_approved_estimate_builds_the_execution_phases_and_starting_moves_them(): void
    {
        $this->finishDesign();
        $floor = ProjectItem::where('project_id', $this->project->id)->firstOrFail();
        $designPhases = $this->project->phases()->whereNull('source')->count();

        // Built when the client approved the estimate: opening, flooring, closing.
        $built = $this->project->phases()->where('source', 'estimate')->orderBy('order_index')->get();
        $this->assertSame(['استلام الموقع والتجهيز', 'أعمال الأرضيات', 'التشطيب النهائي والتسليم'], $built->pluck('name')->all());
        $this->assertSame($designPhases + 1, $built->first()->order_index, 'after the design phases');
        $this->assertFalse($built->first()->is_sequential);

        $floorStage = $floor->fresh()->subPhase;
        $this->assertSame($floor->id, $floorStage->project_item_id);
        $this->assertSame($floorStage->id, BudgetLine::where('project_item_id', $floor->id)->value('project_sub_phase_id'));
        $this->assertSame('2027-04-01', $floorStage->start_date->toDateString(), 'dates from the approved schedule');
        $this->assertSame('2027-04-10', $floorStage->expected_end_date->toDateString());

        $this->handover->start($this->project, null, CarbonImmutable::parse('2027-05-01'), auth()->user());
        $project = $this->project->fresh();

        $this->assertSame(ServiceScope::DesignExecution, $project->service_scope, 'a design-only client who goes on to execution');
        $this->assertSame('2027-05-01', $project->execution_started_at->toDateString());
        $this->assertSame('in_progress', $project->status);
        $this->assertSame($built->count(), $project->phases()->where('source', 'estimate')->count(), 'no template phases added');
        $this->assertSame(0, $project->phases()->where('name', 'التشطيبات')->count());

        $this->assertSame('2027-05-01', $floor->fresh()->planned_start->toDateString(), 'the schedule moves to the real start');
        $this->assertSame('2027-05-01', $floorStage->fresh()->start_date->toDateString(), 'and the stage with it');
        $this->assertSame('2027-05-01', $built[1]->fresh()->start_date->toDateString());
        $this->assertNotNull($project->schedule_approved_at, 'and stays approved');
        $this->assertSame('2027-05-10', $project->expected_end_date->toDateString(), 'flooring default: 10 days');

        // Execution stages are not chained: any of them can start.
        $built->last()->subPhases()->first()->startWork('2027-05-01', 2);
        $this->assertSame([], ProjectSubPhase::locksFor($project->id));
    }

    public function test_projects_without_built_phases_still_start_from_a_template(): void
    {
        $this->finishDesign();
        $this->project->phases()->where('source', 'estimate')->get()->each->forceDelete();
        $designPhases = $this->project->phases()->count();
        $floor = ProjectItem::where('project_id', $this->project->id)->firstOrFail();

        $this->expectExceptionMessage('مراحل التنفيذ لسه ما اتبنتش');
        try {
            $this->handover->start($this->project->fresh(), null, CarbonImmutable::parse('2027-05-01'), auth()->user());
        } finally {
            $this->handover->start($this->project->fresh(), $this->executionTemplate, CarbonImmutable::parse('2027-05-01'), auth()->user());

            $execution = $this->project->fresh()->phases()->where('name', 'التشطيبات')->firstOrFail();
            $this->assertSame($designPhases + 1, $execution->order_index);
            $floorStage = $execution->subPhases()->where('name', 'أرضيات')->firstOrFail();
            $this->assertSame($floorStage->id, $floor->fresh()->project_sub_phase_id);
            $this->assertSame($floorStage->id, BudgetLine::where('project_item_id', $floor->id)->value('project_sub_phase_id'));
        }
    }

    public function test_execution_starts_once(): void
    {
        $this->finishDesign();
        $this->handover->start($this->project, null, CarbonImmutable::parse('2027-05-01'), auth()->user());

        $this->expectExceptionMessage('التنفيذ بدأ خلاص');
        $this->handover->start($this->project->fresh(), null, CarbonImmutable::parse('2027-05-01'), auth()->user());
    }

    public function test_a_design_template_cannot_be_used_for_execution(): void
    {
        $this->finishDesign();
        $this->project->phases()->where('source', 'estimate')->get()->each->forceDelete();
        $design = ProjectTemplate::where('service_scope', ServiceScope::Design->value)->firstOrFail();

        $this->expectExceptionMessage('قالب تنفيذ');
        $this->handover->start($this->project->fresh(), $design, CarbonImmutable::parse('2027-05-01'), auth()->user());
    }

    public function test_project_page_button_starts_execution(): void
    {
        $this->finishDesign();

        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->assertActionVisible('start_execution')
            ->callAction('start_execution', ['start' => '2027-05-01']) // no template: phases built from the estimate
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

        $this->handover->start($this->project->fresh(), null, CarbonImmutable::parse('2027-05-01'), auth()->user());
        $this->assertSame(ServiceScope::DesignExecution, $this->project->fresh()->service_scope);
        $this->assertSame(100.0, round((float) $this->project->fresh()->phases()->sum('weight'), 2), 'design and execution share the project');
    }

    private function makeDesignProjectRecord()
    {
        $project = $this->makeProject();
        $project->update(['service_scope' => ServiceScope::Design]);

        return $project;
    }
}
