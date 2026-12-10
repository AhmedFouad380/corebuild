<?php

namespace Tests\Feature;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\CraftsmanTrade;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\CraftsmanResource\Pages\EditCraftsman;
use App\Filament\Resources\CraftsmanResource\RelationManagers\AssignmentsRelationManager;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\CraftsmanAssignmentsRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Filament\Resources\ProjectResource\Widgets\ProjectsOverviewWidget;
use App\Models\Craftsman;
use App\Models\CraftsmanAssignment;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class CraftsmanAssignmentsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private ProjectPhase $phase;

    private Craftsman $plumber;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 10:00:00');

        $this->project = $this->makeProject();
        $this->phase = ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'التأسيس', 'order_index' => 1]);
        $this->plumber = Craftsman::create(['name' => 'عم سيد', 'trade' => CraftsmanTrade::cases()[0], 'phone' => '0111']);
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
            'craftsman_id' => $this->plumber->id,
            'project_phase_id' => $this->phase->id,
            'start_date' => '2026-12-01',
            'duration_days' => 10,
        ], $overrides));
    }

    public function test_the_period_is_inclusive_and_end_date_follows_the_duration(): void
    {
        $assignment = $this->assign();

        $this->assertSame('2026-12-10', $assignment->end_date->toDateString());
        $this->assertSame(CraftsmanAssignmentStatus::Planned, $assignment->fresh()->status);

        $assignment->update(['duration_days' => 3]);
        $this->assertSame('2026-12-03', $assignment->fresh()->end_date->toDateString());
    }

    public function test_zero_duration_is_rejected(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->assign(['duration_days' => 0]);
    }

    public function test_sub_phase_decides_the_phase_and_must_belong_to_the_project(): void
    {
        $other = ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'التشطيب', 'order_index' => 2]);
        $sub = ProjectSubPhase::create(['project_phase_id' => $other->id, 'name' => 'سباكة', 'weight' => 10]);

        $assignment = $this->assign(['project_sub_phase_id' => $sub->id]);
        $this->assertSame($other->id, $assignment->project_phase_id);

        $foreignPhase = ProjectPhase::create(['project_id' => $this->makeProject()->id, 'name' => 'غريبة']);
        $this->expectException(BusinessRuleException::class);
        $this->assign(['project_phase_id' => $foreignPhase->id]);
    }

    public function test_overlaps_are_found_across_projects_but_not_for_closed_bookings(): void
    {
        $here = $this->assign();
        $otherProject = $this->makeProject();
        $there = CraftsmanAssignment::create([
            'project_id' => $otherProject->id,
            'craftsman_id' => $this->plumber->id,
            'start_date' => '2026-12-08',
            'duration_days' => 5,
        ]);
        $later = $this->assign(['start_date' => '2026-12-20', 'duration_days' => 2]);

        $this->assertSame([$there->id], $here->overlaps()->pluck('id')->all());
        $this->assertSame([$here->id], $there->overlaps()->pluck('id')->all());
        $this->assertTrue($later->overlaps()->isEmpty());

        $there->update(['status' => CraftsmanAssignmentStatus::Cancelled]);
        $this->assertTrue($here->fresh()->overlaps()->isEmpty());
    }

    public function test_status_changes_stamp_actual_dates_and_timing(): void
    {
        $assignment = $this->assign(['start_date' => '2026-12-05', 'duration_days' => 3]); // ends 12-07

        $this->assertTrue($assignment->isLate());
        $this->assertSame('متأخر 3 يوم', $assignment->timingLabel());

        $assignment->update(['status' => CraftsmanAssignmentStatus::Active]);
        $this->assertSame('2026-12-10', $assignment->fresh()->actual_start_date->toDateString());

        $assignment->update(['status' => CraftsmanAssignmentStatus::Completed]);
        $assignment->refresh();
        $this->assertSame('2026-12-10', $assignment->actual_end_date->toDateString());
        $this->assertFalse($assignment->isLate());
        $this->assertSame('خلّص متأخر 3 يوم', $assignment->timingLabel());

        $upcoming = $this->assign(['start_date' => '2026-12-15', 'duration_days' => 4]);
        $this->assertSame('يبدأ بعد 5 يوم', $upcoming->timingLabel());
        $this->assertSame(0, $upcoming->elapsedPercent());
    }

    public function test_project_manager_books_a_craftsman_and_is_warned_about_overlaps(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        CraftsmanAssignment::create([
            'project_id' => $this->makeProject()->id,
            'craftsman_id' => $this->plumber->id,
            'start_date' => '2026-12-12',
            'duration_days' => 3,
        ]);

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('create')
            ->setTableActionData([
                'craftsman_id' => $this->plumber->id,
                'project_phase_id' => $this->phase->id,
                'start_date' => '2026-12-11',
                'duration_days' => 7,
                'status' => 'planned',
                'agreed_amount' => 15000,
            ])
            ->assertSee('محجوز في نفس الفترة')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified('تنبيه: الصنايعي محجوز في نفس الفترة');

        $assignment = $this->project->craftsmanAssignments()->first();
        $this->assertSame('2026-12-17', $assignment->end_date->toDateString());
        $this->assertSame('15000.00', $assignment->agreed_amount);

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$assignment])
            ->callTableAction('start', $assignment, ['actual_start_date' => '2026-12-11'])
            ->assertHasNoTableActionErrors()
            ->mountTableAction('timeline')
            ->assertSee('الجدول الزمني')
            ->assertSee($this->plumber->name);

        $this->assertSame(CraftsmanAssignmentStatus::Active, $assignment->fresh()->status);
    }

    public function test_supervisor_sees_the_schedule_without_money_or_changes(): void
    {
        $supervisor = $this->userWithRole('supervisor');
        $this->phase->update(['supervisor_id' => $supervisor->id]);
        $assignment = $this->assign(['agreed_amount' => 9000]);
        $this->actingAs($supervisor);

        Livewire::test(CraftsmanAssignmentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$assignment])
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $assignment)
            ->assertTableActionHidden('start', $assignment)
            ->assertTableColumnHidden('agreed_amount');
    }

    public function test_worker_and_client_do_not_see_the_tab(): void
    {
        $this->actingAs($this->userWithRole('worker'));
        $this->assertFalse(CraftsmanAssignmentsRelationManager::canViewForRecord($this->project, ViewProject::class));

        $this->actingAs($this->userWithRole('client'));
        $this->assertFalse(CraftsmanAssignmentsRelationManager::canViewForRecord($this->project, ViewProject::class));
    }

    public function test_craftsman_page_lists_his_bookings_on_visible_projects(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $assignment = $this->assign();

        Livewire::test(AssignmentsRelationManager::class, ['ownerRecord' => $this->plumber, 'pageClass' => EditCraftsman::class])
            ->assertCanSeeTableRecords([$assignment])
            ->assertSee($this->project->name);
    }

    public function test_projects_list_has_tabs_search_and_cards(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $late = $this->makeProject();
        $late->update(['name' => 'فيلا التجمع', 'expected_end_date' => '2026-12-01']);
        $this->project->update(['name' => 'شقة المعادي', 'start_date' => '2026-11-01', 'expected_end_date' => '2027-01-01']);
        $this->assign(['status' => CraftsmanAssignmentStatus::Active]);

        $this->assertSame([$late->id], Project::delayed()->pluck('id')->all());

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->project, $late])
            ->assertSee('1 صنايعي في الموقع')
            ->searchTable('المعادي')
            ->assertCanSeeTableRecords([$this->project])
            ->assertCanNotSeeTableRecords([$late]);

        Livewire::test(ListProjects::class)
            ->set('activeTab', 'delayed')
            ->assertCanSeeTableRecords([$late])
            ->assertCanNotSeeTableRecords([$this->project]);

        Livewire::test(ProjectsOverviewWidget::class)
            ->assertSee('صنايعية في المواقع')
            ->assertSee('مشاريع متأخرة')
            ->assertSee('مصروف المشاريع الجارية');

        $this->get(ProjectResource::getUrl('index'))->assertOk();
    }

    public function test_project_page_shows_the_summary_and_craftsmen_per_phase(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $this->project->update(['start_date' => '2026-11-01', 'expected_end_date' => '2027-01-01']);
        $this->assign(['scope' => 'تأسيس سباكة', 'status' => CraftsmanAssignmentStatus::Active]);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertOk();

        // Header widgets load lazily, so render it directly.
        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertSee('الصنايعية في الموقع')
            ->assertSee('الوقت المستهلك')
            ->assertSee('تأسيس سباكة')
            ->assertSee('باقي 22 يوم');

        // The client portal reuses the widget: no craftsmen and no money there.
        $this->actingAs($this->userWithRole('client'));
        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertDontSee('الصنايعية في الموقع')
            ->assertDontSee('تأسيس سباكة')
            ->assertDontSee('رصيد العهدة');
    }
}
