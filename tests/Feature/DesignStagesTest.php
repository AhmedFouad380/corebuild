<?php

namespace Tests\Feature;

use App\Enums\ServiceScope;
use App\Exceptions\BusinessRuleException;
use App\Filament\Client\Resources\ProjectResource\Pages\ViewProject as ClientViewProject;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Services\InitialScheduleService;
use App\Services\ProjectCloneService;
use Carbon\CarbonImmutable;
use Database\Seeders\DesignProjectTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class DesignStagesTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->seed(DesignProjectTemplateSeeder::class);

        $this->project = $this->makeProject();
        $this->project->update(['service_scope' => ServiceScope::Design, 'start_date' => '2027-01-01', 'status' => 'planned']);
        app(ProjectCloneService::class)->cloneTemplateToProject($this->project, $this->template());
    }

    private function template(): ProjectTemplate
    {
        return ProjectTemplate::where('name', DesignProjectTemplateSeeder::NAME)->firstOrFail();
    }

    /** @return list<ProjectSubPhase> */
    private function stages(): array
    {
        return ProjectSubPhase::sequentialChain($this->project->id)->all();
    }

    public function test_service_scope_defaults_to_execution(): void
    {
        $project = $this->makeProject();

        $this->assertSame(ServiceScope::Execution, $project->fresh()->service_scope);
        $this->assertTrue(ServiceScope::DesignExecution->includesDesign());
        $this->assertTrue(ServiceScope::DesignExecution->includesExecution());
        $this->assertFalse(ServiceScope::Design->includesExecution());
    }

    public function test_design_template_is_seeded_once_and_cloned_in_order(): void
    {
        $this->seed(DesignProjectTemplateSeeder::class);
        $this->assertSame(1, ProjectTemplate::where('name', DesignProjectTemplateSeeder::NAME)->count());

        $this->assertSame(ServiceScope::Design, $this->template()->service_scope);
        $this->assertTrue($this->project->phases()->get()->every->is_sequential);

        $names = array_map(fn ($s) => $s->name, $this->stages());
        $this->assertSame([
            'المعاينة ورفع المقاسات',
            'اعتماد 2D – البلان المعماري والفرش',
            'اعتماد فراغات 3D',
            'اعتماد 2D كامل – اللوحات التنفيذية',
            'حصر الكميات',
            'المقايسة التفصيلية',
            'الجدول الزمني التفصيلي',
        ], $names);
        $this->assertSame(7, $this->stages()[1]->duration_days);
        $this->assertSame(10, $this->stages()[0]->questions()->count());
    }

    public function test_a_stage_is_locked_until_the_one_before_it_is_approved(): void
    {
        [$visit, $plan2d, $renders] = $this->stages();

        $this->assertNull($visit->blockingStage());
        $this->assertSame($visit->id, $plan2d->blockingStage()?->id);
        $this->assertSame($visit->id, $renders->blockingStage()?->id, 'the earliest unapproved stage holds everything after it');

        try {
            $plan2d->startWork('2027-01-02', 7);
            $this->fail('Starting a locked stage should be refused.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString($visit->name, $e->getMessage());
        }
        $this->assertSame('pending', $plan2d->fresh()->status);

        $this->expectException(BusinessRuleException::class);
        $renders->markAsApproved(auth()->id());
    }

    public function test_approving_a_stage_unlocks_the_next_one_across_phases(): void
    {
        // Only the stage chain matters here; client approval of deliverables has its own tests.
        ProjectSubPhase::whereIn('id', array_map(fn ($s) => $s->id, $this->stages()))->update(['requires_client_approval' => false]);
        $stages = $this->stages();

        foreach (array_slice($stages, 0, 4) as $stage) {
            $stage->startWork('2027-01-02', 2);
            $stage->markAsApproved(auth()->id());
        }

        $locks = ProjectSubPhase::locksFor($this->project->id);
        $this->assertArrayNotHasKey($stages[4]->id, $locks, 'takeoff (first stage of the next phase) is open');
        $this->assertSame($stages[4]->id, $locks[$stages[5]->id]->id);

        $stages[4]->startWork('2027-02-01', 4);
        $this->assertSame('in_progress', $stages[4]->fresh()->status);
    }

    public function test_non_sequential_phases_are_never_locked(): void
    {
        $phase = $this->project->phases()->create(['name' => 'تنفيذ', 'order_index' => 9]);
        $first = $phase->subPhases()->create(['name' => 'سباكة', 'order_index' => 1]);
        $second = $phase->subPhases()->create(['name' => 'دهانات', 'order_index' => 2]);

        $second->startWork('2027-01-02', 3);

        $this->assertSame('in_progress', $second->fresh()->status);
        $this->assertNull($first->blockingStage());
    }

    public function test_initial_schedule_chains_design_stages_from_the_start_date(): void
    {
        $schedule = app(InitialScheduleService::class)->build($this->project, CarbonImmutable::parse('2026-12-20'));

        $rows = $schedule['rows'];
        $this->assertCount(7, $rows);
        $this->assertSame('2027-01-01', $rows[0]['start']->toDateString());
        $this->assertSame('2027-01-03', $rows[0]['end']->toDateString(), 'visit: 2 days');
        $this->assertSame('2027-01-10', $rows[1]['end']->toDateString(), '2D: 7 days after the visit');
        // 2 + 7 + 21 + 14 + 4 + 3 + 2 = 53 days.
        $this->assertSame('2027-02-23', $schedule['design_end']->toDateString());
        $this->assertNull($schedule['execution_end'], 'design only: no execution part');
        $this->assertFalse($schedule['needs_area']);
        $this->assertSame('planned', $rows[0]['state']);
    }

    public function test_a_late_stage_slides_everything_after_it(): void
    {
        [$visit, $plan2d] = $this->stages();
        $visit->startWork('2027-01-01', 2);
        $visit->markAsApproved(auth()->id());
        $visit->update(['approved_at' => '2027-01-02 12:00:00']);
        $plan2d->startWork('2027-01-02', 7); // due 2027-01-09

        $schedule = app(InitialScheduleService::class)->build($this->project, CarbonImmutable::parse('2027-01-15'));
        [$visitRow, $planRow, $rendersRow] = $schedule['rows'];

        $this->assertSame('done', $visitRow['state']);
        $this->assertSame('2027-01-02', $visitRow['end']->toDateString());
        $this->assertSame('late', $planRow['state']);
        $this->assertSame('2027-01-15', $planRow['end']->toDateString(), 'a late stage is drawn up to today');
        $this->assertSame('2027-01-15', $rendersRow['start']->toDateString());
        $this->assertSame('2027-02-05', $rendersRow['end']->toDateString());
    }

    public function test_execution_estimate_is_sized_by_area_after_design(): void
    {
        $this->project->update(['service_scope' => ServiceScope::DesignExecution, 'project_type' => 'finishing']);
        $builder = app(InitialScheduleService::class);

        $this->assertTrue($builder->build($this->project->fresh(), CarbonImmutable::parse('2026-12-20'))['needs_area']);

        $this->project->update(['area_m2' => 150]);
        $schedule = $builder->build($this->project->fresh(), CarbonImmutable::parse('2026-12-20'));

        $execution = array_values(array_filter($schedule['rows'], fn ($r) => $r['state'] === 'estimate'));
        $this->assertCount(8, $execution);
        $this->assertSame($schedule['design_end']->toDateString(), $execution[0]['start']->toDateString());
        $this->assertSame(6, $execution[0]['days'], 'demolition: 4 days per 100 m² × 1.5');
        $this->assertSame(18, $execution[1]['days'], 'rough-ins: 12 × 1.5');
        // 6 + 18 + 18 + 21 + 12 + 21 + 15 + 6 = 117 days after design.
        $this->assertSame($schedule['design_end']->addDays(117)->toDateString(), $schedule['execution_end']->toDateString());
    }

    public function test_execution_only_project_gets_an_estimate_from_its_start(): void
    {
        $project = $this->makeProject();
        $project->update(['start_date' => '2027-03-01', 'area_m2' => 50]);

        $schedule = app(InitialScheduleService::class)->build($project->fresh(), CarbonImmutable::parse('2027-02-01'));

        $this->assertNull($schedule['design_end']);
        $this->assertFalse($schedule['needs_design_stages']);
        $this->assertSame('2027-03-01', $schedule['rows'][0]['start']->toDateString());
        $this->assertSame(2, $schedule['rows'][0]['days'], 'small area: minimum days apply');
    }

    public function test_sub_phases_tab_shows_locks_and_hides_their_actions(): void
    {
        [$visit, $plan2d] = $this->stages();

        Livewire::test(SubPhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->assertSee('🔒 مقفولة')
            ->assertSee('مستنية اعتماد: '.$visit->name)
            ->assertTableActionVisible('start_single_work', $visit)
            ->assertTableActionHidden('start_single_work', $plan2d)
            ->assertTableActionHidden('approve_single', $plan2d)
            ->assertTableActionHidden('submit_single_work', $plan2d)
            ->callTableAction('approve_single', $visit)
            ->assertTableActionVisible('start_single_work', $plan2d);

        $this->assertSame('approved', $visit->fresh()->status);
    }

    public function test_initial_schedule_opens_in_admin_and_client_panels(): void
    {
        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->mountAction('initial_schedule')
            ->assertSee('تسليم التصميم المتوقع')
            ->assertSee('اعتماد فراغات 3D');

        $clientUser = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $clientUser->id]);
        $this->actingAs($clientUser);
        Filament::setCurrentPanel(Filament::getPanel('client'));

        Livewire::test(ClientViewProject::class, ['record' => $this->project->getRouteKey()])
            ->mountAction('initial_schedule')
            ->assertSee('تسليم التصميم المتوقع');
    }

    public function test_creating_a_project_with_a_template_clones_its_stages(): void
    {
        $contract = Contract::first();

        Livewire::test(CreateProject::class)
            ->fillForm([
                'contract_id' => $contract->id,
                'client_id' => $contract->client_id,
                'project_code' => 'PRJ-DESIGN-1',
                'name' => 'شقة تصميم',
                'project_type' => 'finishing',
                'service_scope' => ServiceScope::Design->value,
                'area_m2' => 120,
                'status' => 'planned',
            ])
            ->assertFormSet(['project_template_id' => null]) // no template to pick: design phases come on their own
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::where('project_code', 'PRJ-DESIGN-1')->firstOrFail();
        $this->assertSame(ServiceScope::Design, $project->service_scope);
        $this->assertSame($this->template()->id, $project->project_template_id);
        $this->assertSame('120.00', $project->area_m2);
        $this->assertCount(7, ProjectSubPhase::sequentialChain($project->id));
    }
}
