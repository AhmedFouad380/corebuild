<?php

namespace Tests\Feature;

use App\Enums\EstimateStatus;
use App\Enums\MaterialUnit;
use App\Enums\ServiceScope;
use App\Enums\TakeoffBasis;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\DrawingAnalysesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PhasesRelationManager;
use App\Models\BudgetLine;
use App\Models\Material;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\WorkItem;
use App\Services\EstimateService;
use App\Services\ExecutionPhasesBuilder;
use App\Services\ProjectItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ExecutionPhasesBuilderTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private ExecutionPhasesBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->builder = app(ExecutionPhasesBuilder::class);
    }

    /** Floor tiles (flooring) and wall paint (painting) in the bedroom, the paint tied to a template stage with a question. */
    private function designWithTwoSections(): WorkItem
    {
        $this->makeDesignProject();
        $this->approveDesignStages();
        $space = $this->addTakeoff();

        $template = ProjectTemplate::create(['name' => 'تشطيب', 'is_active' => true]);
        $stage = $template->phases()->create(['name' => 'تشطيبات', 'order_index' => 1, 'default_weight' => 100])
            ->subPhases()->create(['name' => 'دهانات', 'default_weight' => 100, 'order_index' => 1, 'duration_days' => 5, 'action_type' => 'mixed']);
        $stage->questions()->create(['question_text' => 'المعجون متساوي؟', 'question_type' => 'boolean_yes_no', 'order_index' => 1]);

        $paint = Material::create(['name' => 'دهان', 'unit' => MaterialUnit::Liter, 'current_price' => 50]);
        $painting = WorkItem::create([
            'code' => 'WI-PAINT', 'name' => 'دهان حوائط', 'unit' => MaterialUnit::SquareMeter,
            'section' => WorkSection::Painting, 'labor_rate' => 20, 'sub_phase_template_id' => $stage->id,
        ]);
        $painting->materials()->create(['material_id' => $paint->id, 'quantity_per_unit' => 0.3, 'waste_percent' => 0]);
        $space->items()->create(['work_item_id' => $painting->id, 'basis' => TakeoffBasis::WallArea]);

        $this->approveTakeoff();
        $this->approveEstimate();
        $this->project->refresh();

        return $painting;
    }

    private function generated()
    {
        return $this->project->phases()->where('source', ExecutionPhasesBuilder::SOURCE)->orderBy('order_index')->with('subPhases')->get();
    }

    public function test_approving_the_estimate_builds_phases_in_execution_order_weighted_by_cost(): void
    {
        $this->designWithTwoSections();

        $phases = $this->generated();
        $this->assertSame(['_start', 'flooring', 'painting', '_handover'], $phases->pluck('section')->all());
        $this->assertSame('استلام الموقع والتجهيز', $phases->first()->name);
        $this->assertSame('التشطيب النهائي والتسليم', $phases->last()->name);

        // They come after the design phases.
        $designMax = $this->project->phases()->whereNull('source')->max('order_index');
        $this->assertGreaterThan($designMax, $phases->first()->order_index);

        // Design keeps 15%, everything adds up to 100.
        $this->assertEqualsWithDelta(15, (float) $this->project->phases()->whereNull('source')->sum('weight'), 0.001);
        $this->assertEqualsWithDelta(100, (float) $this->project->phases()->sum('weight'), 0.001);
        $this->assertEqualsWithDelta(85 * 0.02, (float) $phases->first()->weight, 0.001);
        $this->assertEqualsWithDelta(85 * 0.03, (float) $phases->last()->weight, 0.001);

        // Section weights follow the cost of their budget lines.
        $lines = BudgetLine::where('project_id', $this->project->id)->whereNotNull('estimate_item_id')->get();
        $floorCost = (float) $lines->where('section', WorkSection::Flooring)->sum('cost_budget');
        $paintCost = (float) $lines->where('section', WorkSection::Painting)->sum('cost_budget');
        [$flooring, $painting] = [$phases[1], $phases[2]];
        $this->assertEqualsWithDelta($floorCost / $paintCost, (float) $flooring->weight / (float) $painting->weight, 0.01);

        // One stage per item, 100% of its phase, linked to the item and its budget line.
        foreach ([$flooring, $painting] as $phase) {
            $this->assertCount(1, $phase->subPhases);
            $stage = $phase->subPhases->first();
            $this->assertEqualsWithDelta(100, (float) $stage->weight, 0.001);
            $this->assertSame('في: نوم', $stage->description);
            $this->assertSame($stage->id, $stage->projectItem->project_sub_phase_id);
            $this->assertSame($stage->id, BudgetLine::where('project_item_id', $stage->project_item_id)->value('project_sub_phase_id'));
            $this->assertGreaterThan(0, $stage->duration_days);
        }

        $this->assertCount(2, $phases->first()->subPhases);
        $this->assertCount(2, $phases->last()->subPhases);
        $this->assertDatabaseHas('project_activity_logs', ['project_id' => $this->project->id, 'event_type' => 'execution_phases_built']);
    }

    public function test_a_stage_takes_the_action_and_questions_of_its_template_stage(): void
    {
        $this->designWithTwoSections();

        [, $flooring, $painting] = $this->generated()->all();

        $paintStage = $painting->subPhases->first();
        $this->assertSame('mixed', $paintStage->action_type);
        $this->assertSame(['المعجون متساوي؟'], $paintStage->questions()->pluck('question_text')->all());

        $floorStage = $flooring->subPhases->first();
        $this->assertSame('attachment_only', $floorStage->action_type);
        $this->assertSame(0, $floorStage->questions()->count());
    }

    public function test_a_newer_estimate_updates_the_phases_in_place(): void
    {
        $painting = $this->designWithTwoSections();
        $before = $this->generated();
        $floorStage = $before[1]->subPhases->first();
        $paintStage = $before[2]->subPhases->first();

        // The client asks for a gypsum ceiling and drops the paint.
        $gypsum = WorkItem::create(['code' => 'WI-GYPSUM', 'name' => 'جبس بورد', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Gypsum, 'labor_rate' => 150]);
        $items = app(ProjectItemsService::class);
        $items->addFromCatalog($this->project, $gypsum, 20);
        $this->project->items()->where('work_item_id', $painting->id)->get()->each->delete();

        $estimates = app(EstimateService::class);
        $estimate = $estimates->issue($this->project->fresh(), ['duration_months' => 3]);
        $estimates->send($estimate->fresh());
        $estimates->decide($estimate->fresh(), EstimateStatus::Approved, $this->client, null, '10.0.0.1');

        $after = $this->generated();
        $this->assertSame(['_start', 'gypsum', 'flooring', '_handover'], $after->pluck('section')->all());
        $this->assertSame($before[0]->id, $after[0]->id);
        $this->assertSame($floorStage->id, $after[2]->subPhases->first()->id);
        $this->assertNull(ProjectSubPhase::withTrashed()->find($paintStage->id));
        $this->assertNull(ProjectPhase::withTrashed()->find($before[2]->id));
        $this->assertSame('جبس بورد', $after[1]->subPhases->first()->name);
        $this->assertEqualsWithDelta(100, (float) $this->project->phases()->sum('weight'), 0.001);
    }

    public function test_it_refuses_execution_only_projects_and_started_execution(): void
    {
        $this->makeDesignProject();
        $this->assertSame('العميل لسه موافقش على المقايسة.', $this->builder->blocker($this->project));

        $this->project->update(['service_scope' => ServiceScope::Execution]);
        $this->assertStringContainsString('تنفيذ بس', $this->builder->blocker($this->project->fresh()));

        $this->project->forceFill(['service_scope' => ServiceScope::Design, 'execution_started_at' => now()])->save();
        $this->assertStringContainsString('التنفيذ بدأ', $this->builder->blocker($this->project->fresh()));

        $this->expectException(BusinessRuleException::class);
        $this->builder->build($this->project->fresh());
    }

    public function test_the_phases_tab_rebuilds_them(): void
    {
        $this->designWithTwoSections();
        $this->generated()->each(fn (ProjectPhase $phase) => $phase->subPhases->each->forceDelete());
        $this->project->phases()->where('source', ExecutionPhasesBuilder::SOURCE)->forceDelete();

        Livewire::test(PhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionVisible('build_execution_phases')
            ->callTableAction('build_execution_phases')
            ->assertHasNoTableActionErrors();

        $this->assertSame(['_start', 'flooring', 'painting', '_handover'], $this->generated()->pluck('section')->all());

        $this->project->forceFill(['execution_started_at' => now()])->save();
        Livewire::test(PhasesRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('build_execution_phases');
    }

    public function test_claude_is_offered_the_approved_design_once_the_client_approves_it(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $this->makeDesignProject();

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('analyze_design')
            ->assertTableActionVisible('analyze');

        $this->approveDesignStages();

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->assertTableActionVisible('analyze_design')
            ->mountTableAction('analyze_design')
            ->assertTableActionDataSet(fn (array $data) => count($data['design_files']) === 3 && $data['kind'] === 'both');
    }
}
