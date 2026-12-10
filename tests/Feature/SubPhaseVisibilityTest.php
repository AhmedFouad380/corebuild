<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\PhasesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class SubPhaseVisibilityTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $worker;

    private User $otherWorker;

    private Project $project;

    private ProjectPhase $plumbing;

    private ProjectPhase $painting;

    private ProjectSubPhase $mine;

    private ProjectSubPhase $notMineSamePhase;

    private ProjectSubPhase $notMineOtherPhase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worker = $this->userWithRole('worker');
        $this->otherWorker = $this->userWithRole('worker');
        $this->project = $this->makeProject();

        $this->plumbing = $this->project->phases()->create(['name' => 'سباكة', 'order_index' => 1]);
        $this->painting = $this->project->phases()->create(['name' => 'دهانات', 'order_index' => 2]);

        $this->mine = $this->plumbing->subPhases()->create(['name' => 'تمديد مواسير', 'assigned_to' => $this->worker->id]);
        $this->notMineSamePhase = $this->plumbing->subPhases()->create(['name' => 'اختبار ضغط', 'assigned_to' => $this->otherWorker->id]);
        $this->notMineOtherPhase = $this->painting->subPhases()->create(['name' => 'معجون', 'assigned_to' => $this->otherWorker->id]);
    }

    public function test_worker_only_sees_own_sub_phases_and_their_phases(): void
    {
        $this->assertSame([$this->mine->id], ProjectSubPhase::visibleTo($this->worker)->pluck('id')->all());
        $this->assertSame([$this->plumbing->id], ProjectPhase::visibleTo($this->worker)->pluck('id')->all());
    }

    public function test_supervisors_and_managers_see_every_sub_phase(): void
    {
        foreach (['supervisor', 'project_manager', 'admin'] as $role) {
            $this->assertCount(3, ProjectSubPhase::visibleTo($this->userWithRole($role))->get(), $role);
        }
    }

    public function test_phase_supervisor_sees_all_sub_phases_of_that_phase(): void
    {
        $lead = $this->userWithRole('worker');
        $this->painting->update(['supervisor_id' => $lead->id]);

        $this->assertSame([$this->notMineOtherPhase->id], ProjectSubPhase::visibleTo($lead)->pluck('id')->all());
    }

    public function test_policies_block_other_sub_phases(): void
    {
        $this->assertTrue($this->worker->can('view', $this->mine));
        $this->assertFalse($this->worker->can('view', $this->notMineSamePhase));
        $this->assertFalse($this->worker->can('view', $this->painting));
    }

    public function test_project_page_lists_only_the_workers_items(): void
    {
        $this->actingAs($this->worker);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertOk();

        // Phase cards widget on the project page (lazy-loaded, so tested on its own).
        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertSee('تمديد مواسير')
            ->assertDontSee('اختبار ضغط')
            ->assertDontSee('معجون');

        Livewire::test(SubPhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$this->mine])
            ->assertCanNotSeeTableRecords([$this->notMineSamePhase, $this->notMineOtherPhase]);

        Livewire::test(PhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$this->plumbing])
            ->assertCanNotSeeTableRecords([$this->painting]);
    }
}
