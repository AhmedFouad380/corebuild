<?php

namespace Tests\Feature;

use App\Enums\MaterialUnit;
use App\Enums\ServiceScope;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\ScheduleRelationManager;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\WorkItem;
use App\Services\DetailedScheduleService;
use App\Services\InitialScheduleService;
use App\Services\ProjectItemsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class DetailedScheduleTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private DetailedScheduleService $schedule;

    private Project $execution;

    /** @var array<string, ProjectItem> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->schedule = app(DetailedScheduleService::class);

        // An execution project with one item per section we care about.
        $this->execution = $this->makeProject();
        $catalog = app(ProjectItemsService::class);
        foreach ([
            'plumbing' => [WorkSection::Plumbing, MaterialUnit::Piece, 4, null],          // default 7 days
            'electrical' => [WorkSection::Electrical, MaterialUnit::Piece, 30, 10],      // 3 days
            'plaster' => [WorkSection::Plastering, MaterialUnit::SquareMeter, 300, 40],  // 8 days
            'floor' => [WorkSection::Flooring, MaterialUnit::SquareMeter, 100, 20],      // 5 days
            'cladding' => [WorkSection::WallCladding, MaterialUnit::SquareMeter, 60, 15],// 4 days
            'paint' => [WorkSection::Painting, MaterialUnit::SquareMeter, 400, 100],     // 4 days
        ] as $key => [$section, $unit, $quantity, $output]) {
            $workItem = WorkItem::create(['name' => $key, 'unit' => $unit, 'section' => $section, 'daily_output' => $output]);
            $this->items[$key] = $catalog->addFromCatalog($this->execution, $workItem, $quantity);
        }
    }

    private function item(string $key): ProjectItem
    {
        return $this->items[$key]->fresh();
    }

    private function generate(string $start = '2027-03-01'): void
    {
        $this->schedule->generate($this->execution, CarbonImmutable::parse($start));
    }

    public function test_duration_comes_from_daily_output_or_the_section_default(): void
    {
        $this->assertSame(5, $this->schedule->durationFor($this->item('floor')), '100 m² ÷ 20 a day');
        $this->assertSame(8, $this->schedule->durationFor($this->item('plaster')), '300 ÷ 40 = 7.5, rounded up');
        $this->assertSame(7, $this->schedule->durationFor($this->item('plumbing')), 'no daily output: plumbing default');
    }

    public function test_sections_run_in_waves(): void
    {
        $this->generate();

        $this->assertSame('2027-03-01', $this->item('plumbing')->planned_start->toDateString());
        $this->assertSame('2027-03-01', $this->item('electrical')->planned_start->toDateString(), 'rough-ins run together');
        $this->assertNull($this->item('plumbing')->depends_on_id);

        $this->assertSame('2027-03-08', $this->item('plaster')->planned_start->toDateString(), 'after the longest rough-in (7 days)');
        $this->assertSame($this->items['plumbing']->id, $this->item('plaster')->depends_on_id);

        $this->assertSame('2027-03-16', $this->item('floor')->planned_start->toDateString());
        $this->assertSame('2027-03-16', $this->item('cladding')->planned_start->toDateString(), 'floors and wall cladding together');
        $this->assertSame('2027-03-21', $this->item('paint')->planned_start->toDateString(), 'after the floor (5 days)');
        $this->assertSame($this->items['floor']->id, $this->item('paint')->depends_on_id);

        $this->assertSame('2027-03-25', $this->schedule->end($this->execution)->toDateString());
    }

    public function test_moving_an_item_moves_what_waits_for_it(): void
    {
        $this->generate();

        $this->item('plumbing')->update(['duration_days' => 10]);
        $moved = $this->schedule->cascade($this->execution);

        $this->assertSame(4, $moved, 'plaster, then floor and cladding (both wait for the plaster), then paint');
        $this->assertSame('2027-03-11', $this->item('plaster')->planned_start->toDateString());
        $this->assertSame('2027-03-19', $this->item('floor')->planned_start->toDateString());
        $this->assertSame('2027-03-19', $this->item('cladding')->planned_start->toDateString());
        $this->assertSame('2027-03-24', $this->item('paint')->planned_start->toDateString());
        $this->assertSame('2027-03-01', $this->item('electrical')->planned_start->toDateString(), 'what does not wait stays');
    }

    public function test_approving_sets_the_delivery_date_and_any_change_unapproves(): void
    {
        $this->generate();
        $this->schedule->approve($this->execution, auth()->user());

        $project = $this->execution->fresh();
        $this->assertNotNull($project->schedule_approved_at);
        $this->assertSame('2027-03-24', $project->expected_end_date->toDateString(), 'last working day');

        $this->item('paint')->update(['duration_days' => 6]);
        $this->assertNull($this->execution->fresh()->schedule_approved_at);

        $this->schedule->approve($this->execution, auth()->user());
        $this->item('floor')->update(['quantity' => 120]);
        $this->assertNull($this->execution->fresh()->schedule_approved_at, 'a new quantity changes the schedule');
    }

    public function test_an_incomplete_schedule_cannot_be_approved(): void
    {
        $this->expectExceptionMessage('توليد الجدول');
        $this->schedule->approve($this->execution, auth()->user());
    }

    public function test_detailed_schedule_replaces_the_rough_estimate_in_the_timeline(): void
    {
        $this->execution->update(['area_m2' => 100, 'start_date' => '2027-03-01']);
        $before = app(InitialScheduleService::class)->build($this->execution->fresh(), CarbonImmutable::parse('2027-02-01'));
        $this->assertSame('estimate', $before['rows'][0]['state']);

        $this->generate();
        $after = app(InitialScheduleService::class)->build($this->execution->fresh(), CarbonImmutable::parse('2027-02-01'));

        $this->assertTrue($after['execution_detailed']);
        $this->assertCount(6, $after['rows']);
        $this->assertSame('التنفيذ – أعمال السباكة والصحي', $after['rows'][0]['group']);
        $this->assertSame('2027-03-25', $after['execution_end']->toDateString());
    }

    public function test_in_a_design_project_the_schedule_waits_for_the_approved_boq_then_completes_its_stage(): void
    {
        $this->makeDesignProject(ServiceScope::DesignExecution);
        $this->approveDesignStages();
        $this->addTakeoff();
        $this->approveTakeoff();
        $takeoff = app(\App\Services\TakeoffService::class);
        $takeoff->apply($this->project, $takeoff->comparison($this->project)->keys()->all());
        $this->schedule->generate($this->project, CarbonImmutable::parse('2027-04-01'));

        try {
            $this->schedule->approve($this->project, auth()->user());
            $this->fail('The schedule stage waits for the BOQ stage.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('المقايسة', $e->getMessage());
        }

        $this->approveEstimate();
        $this->schedule->approve($this->project->fresh(), auth()->user());

        $this->assertSame('approved', $this->stage(6)->status);
        $this->assertSame(100.0, (float) $this->project->fresh()->phases()->whereNull('source')->get()->avg('progress_percentage'), 'every design stage is done');
    }

    public function test_schedule_tab_generates_edits_and_approves(): void
    {
        $component = Livewire::test(ScheduleRelationManager::class, ['ownerRecord' => $this->execution, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->callTableAction('generate', data: ['start' => '2027-03-01'])
            ->assertHasNoTableActionErrors()
            ->assertSee('⏳ مش معتمد');

        $this->assertSame('2027-03-08', $this->item('plaster')->planned_start->toDateString());

        $component->callTableAction('reschedule', $this->item('plumbing'), ['planned_start' => '2027-03-01', 'duration_days' => 9, 'depends_on_id' => null])
            ->assertHasNoTableActionErrors();
        $this->assertSame('2027-03-10', $this->item('plaster')->planned_start->toDateString(), 'cascaded from the tab');

        $component->callTableAction('approve_schedule')
            ->assertHasNoTableActionErrors()
            ->assertSee('✅ معتمد');

        $this->actingAs($this->userWithRole('supervisor'));
        Livewire::test(ScheduleRelationManager::class, ['ownerRecord' => $this->execution, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('generate')
            ->assertTableActionHidden('reschedule', $this->item('plumbing'));
    }
}
