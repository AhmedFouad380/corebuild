<?php

namespace Tests\Feature;

use App\Enums\DrawingAnalysisStatus;
use App\Enums\ServiceScope;
use App\Enums\TakeoffBasis;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\DrawingAnalysesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\TakeoffSpacesRelationManager;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Models\ProjectActivityLog;
use App\Models\ProjectSubPhase;
use App\Models\TakeoffApproval;
use App\Models\User;
use App\Services\EstimateService;
use App\Services\TakeoffApprovalService;
use App\Services\TakeoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class TakeoffApprovalTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private TakeoffApprovalService $approvals;

    private User $site;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->makeDesignProject();
        $this->approvals = app(TakeoffApprovalService::class);
        $this->site = $this->userWithRole('supervisor');
        $this->office = $this->userWithRole('project_manager');
    }

    public function test_two_approvals_complete_the_takeoff_stage_and_open_the_boq(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();

        $this->approvals->approve($this->project, 'site', $this->site);
        $this->assertFalse($this->approvals->isApproved($this->project));
        $this->assertSame('pending', $this->stage(4)->status, 'one side is not enough');

        $this->approvals->approve($this->project, 'office', $this->office);

        $this->assertTrue($this->approvals->isApproved($this->project));
        $this->assertSame('approved', $this->stage(4)->status);
        $this->assertArrayNotHasKey($this->stages[5]->id, ProjectSubPhase::locksFor($this->project->id));
    }

    public function test_approving_the_takeoff_fills_the_project_items_for_the_estimate(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();

        $this->approvals->approve($this->project, 'site', $this->site);
        $this->assertSame(0, $this->project->items()->count(), 'one side is not enough');

        $this->approvals->approve($this->project, 'office', $this->office);

        $item = $this->project->items()->sole();
        $this->assertSame('بورسلين أرضيات', $item->name);
        $this->assertEqualsWithDelta(20.0, (float) $item->quantity, 0.001, '4 × 5 m bedroom floor');
        $this->assertSame('same', app(TakeoffService::class)->comparison($this->project)->first()['status']);
    }

    public function test_one_person_with_both_permissions_can_approve_both_sides(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();
        $this->approvals->approve($this->project, 'site', $this->office);
        $this->approvals->approve($this->project, 'office', $this->office);

        $this->assertTrue($this->approvals->isApproved($this->project));
        $this->assertSame('approved', $this->stage(4)->status);
    }

    public function test_each_side_needs_its_permission(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();

        try {
            $this->approvals->approve($this->project, 'office', $this->site);
            $this->fail('A site engineer is not the technical office.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('المكتب الفني', $e->getMessage());
        }

        $this->expectException(BusinessRuleException::class);
        $this->approvals->approve($this->project, 'site', $this->userWithRole('worker'));
    }

    public function test_any_change_to_the_takeoff_cancels_both_approvals(): void
    {
        $this->approveDesignStages();
        $space = $this->addTakeoff();
        $this->approveTakeoff();

        $space->update(['length' => 4.5]);

        $this->assertFalse($this->approvals->isApproved($this->project));
        $this->assertSame(0, TakeoffApproval::count());
        $this->assertTrue(ProjectActivityLog::where('project_id', $this->project->id)->where('title', 'إلغاء اعتماد الحصر')->exists());

        $this->approveTakeoff();
        $space->items()->first()->update(['basis' => TakeoffBasis::CeilingArea]);
        $this->assertFalse($this->approvals->isApproved($this->project), 'changing a line counts too');

        $this->approveTakeoff();
        $space->openings()->create(['code' => 'D1', 'kind' => 'door', 'width' => 0.9, 'height' => 2.1, 'count' => 1]);
        $this->assertFalse($this->approvals->isApproved($this->project), 'adding an opening counts too');
    }

    public function test_an_empty_takeoff_or_unreviewed_ai_drafts_cannot_be_approved(): void
    {
        $this->approveDesignStages();

        try {
            $this->approvals->approve($this->project, 'site', $this->site);
            $this->fail('An empty takeoff cannot be approved.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('فاضية', $e->getMessage());
        }

        $this->addTakeoff();
        $this->project->takeoffSpaces()->create(['name' => 'مطبخ', 'type' => 'kitchen', 'length' => 3, 'width' => 3, 'source' => 'ai']);

        $this->expectExceptionMessage('مسودة من الذكاء الاصطناعي');
        $this->approvals->approve($this->project, 'site', $this->site);
    }

    public function test_takeoff_cannot_be_approved_before_the_drawings_are(): void
    {
        $this->addTakeoff();

        $this->expectExceptionMessage('لسه مقفولة');
        $this->approvals->approve($this->project, 'site', $this->site);
    }

    public function test_the_takeoff_stage_cannot_be_approved_by_hand(): void
    {
        $this->approveDesignStages();
        $this->stages[4]->fresh()->startWork('2027-02-01', 4);

        $this->expectExceptionMessage('بتتعتمد أوتوماتيك');
        $this->stage(4)->markAsApproved(auth()->id());
    }

    public function test_the_boq_waits_for_the_takeoff_and_its_approval_completes_the_boq_stage(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();
        $takeoff = app(TakeoffService::class);
        $takeoff->apply($this->project, $takeoff->comparison($this->project)->keys()->all());

        try {
            app(EstimateService::class)->issue($this->project->fresh(), ['duration_months' => 3]);
            $this->fail('No BOQ before the takeoff is approved.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('الحصر لازم يتعتمد', $e->getMessage());
        }

        $this->approveTakeoff();
        $estimate = $this->approveEstimate();

        $this->assertSame($estimate->id, $this->project->fresh()->approved_estimate_id);
        $this->assertSame('approved', $this->stage(5)->status, 'the client\'s approval completes the BOQ stage');
    }

    public function test_execution_projects_issue_estimates_without_takeoff_approval(): void
    {
        $this->project->update(['service_scope' => ServiceScope::Execution]);
        $this->addTakeoff();
        $takeoff = app(TakeoffService::class);
        $takeoff->apply($this->project, $takeoff->comparison($this->project)->keys()->all());

        $estimate = app(EstimateService::class)->issue($this->project->fresh(), ['duration_months' => 3]);

        $this->assertNotNull($estimate->id);
    }

    public function test_takeoff_tab_shows_and_records_the_approvals(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();

        $this->actingAs($this->site);
        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertSee('⏳ المهندس التنفيذي: لسه')
            ->assertTableActionHidden('approve_takeoff_office')
            ->callTableAction('approve_takeoff_site')
            ->assertSee('✅ المهندس التنفيذي: '.$this->site->name)
            ->assertTableActionHidden('approve_takeoff_site');

        $this->actingAs($this->office);
        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('approve_takeoff_office');

        $this->assertSame('approved', $this->stage(4)->status);
    }

    public function test_drawing_analysis_can_use_the_approved_designs(): void
    {
        Storage::fake('local');
        Bus::fake();
        config(['services.anthropic.key' => 'test-key']);
        $this->approveDesignStages();

        $component = Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('analyze');

        $options = array_keys($component->instance()->getMountedTableActionForm()->getComponent('mountedTableActionsData.0.design_files')->getOptions());
        $this->assertCount(3, $options, '2D, one 3D space and the full 2D');

        $component->setTableActionData(['design_files' => $options, 'kind' => '2d'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $analysis = DrawingAnalysis::firstOrFail();
        $this->assertSame(DrawingAnalysisStatus::Pending, $analysis->status);
        $this->assertCount(3, $analysis->files);
        foreach ($analysis->files as $path) {
            Storage::disk('local')->assertExists($path);
            $this->assertStringContainsString('drawing.pdf', $analysis->file_names[$path]);
        }
        Bus::assertDispatched(AnalyzeDrawings::class);
    }
}
