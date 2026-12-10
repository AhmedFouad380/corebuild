<?php

namespace Tests\Feature;

use App\Filament\Pages\ProjectProgressReportPage;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\PhasesRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Filament\Widgets\LatestProjectsTableWidget;
use App\Filament\Widgets\ProjectProgressComparisonWidget;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProgressVisibilityTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $worker;

    private User $supervisor;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worker = $this->userWithRole('worker');
        $this->supervisor = $this->userWithRole('supervisor');
        $this->project = $this->makeProject();
        $this->project->update(['project_manager_id' => $this->supervisor->id, 'progress_percentage' => 37]);

        $this->project->phases()->create(['name' => 'سباكة', 'progress_percentage' => 64])
            ->subPhases()->create(['name' => 'تمديد', 'assigned_to' => $this->worker->id]);
    }

    public function test_worker_does_not_see_project_or_phase_progress(): void
    {
        $this->actingAs($this->worker);

        $this->assertFalse($this->worker->canSeeProjectProgress());
        $this->assertFalse(ProjectProgressReportPage::canAccess());
        $this->assertFalse(ProjectProgressComparisonWidget::canView());

        Livewire::test(ListProjects::class)->assertDontSee('37%');
        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertSee('تمديد')
            ->assertDontSee('نسبة الإنجاز الكلية')
            ->assertDontSee('نسبة إنجاز المرحلة');
        Livewire::test(PhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableColumnHidden('progress_percentage');
        Livewire::test(LatestProjectsTableWidget::class)
            ->assertTableColumnHidden('progress_percentage');
    }

    public function test_supervisor_still_sees_progress(): void
    {
        $this->actingAs($this->supervisor);

        $this->assertTrue(ProjectProgressReportPage::canAccess());
        $this->assertTrue(ProjectProgressComparisonWidget::canView());

        Livewire::test(ListProjects::class)->assertSee('37%');
        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertSee('نسبة الإنجاز الكلية')
            ->assertSee('64%');
        Livewire::test(PhasesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableColumnVisible('progress_percentage');
    }

    public function test_progress_follows_its_own_permission(): void
    {
        // Granting only view_project_progress shows progress without widening item visibility.
        $this->worker->givePermissionTo('view_project_progress');
        $this->actingAs($this->worker);

        $this->assertTrue($this->worker->canSeeProjectProgress());
        $this->assertFalse($this->worker->can('view_all_subphases'));
        Livewire::test(ListProjects::class)->assertSee('37%');

        $this->supervisor->roles->first()->revokePermissionTo('view_project_progress');
        $this->assertFalse($this->supervisor->fresh()->canSeeProjectProgress());
    }
}
