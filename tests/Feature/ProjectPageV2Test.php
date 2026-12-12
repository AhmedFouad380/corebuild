<?php

namespace Tests\Feature;

use App\Enums\DeliverableStatus;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ProjectAccounts;
use App\Filament\Resources\ProjectResource\Pages\ProjectDesign;
use App\Filament\Resources\ProjectResource\Pages\ProjectTakeoff;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectV2;
use App\Filament\Resources\ProjectResource\RelationManagers\CraftsmanAssignmentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\DesignDeliverablesStepperRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\TakeoffSpacesRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Services\Notifications\Links;
use App\Services\ProjectAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProjectPageV2Test extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->makeDesignProject();
    }

    public function test_the_project_opens_on_its_overview_with_a_side_menu_of_sections(): void
    {
        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertSee('نظرة عامة')
            ->assertSee('تنبيهات المشروع')
            ->assertSee('الحصر والمقايسة')
            ->assertSee('مراحل المشروع')
            ->assertSee('إحنا هنا')
            ->assertSee('pv-subnav-toggle', escape: false)
            ->assertDontSee('التوريد والميزانية', escape: false);
        $this->get(ProjectResource::getUrl('view-old', ['record' => $this->project]))->assertOk()->assertDontSee('نظرة عامة');

        $page = Livewire::test(ViewProjectV2::class, ['record' => $this->project->getRouteKey()]);
        $this->assertSame('design', $page->instance()->currentSection(), 'the client has not approved the design yet');
        $this->assertSame([], $page->instance()->getRelationManagers());
        $this->assertContains('design', array_column($page->instance()->sectionCards(), 'key'));

        $page->mountAction('details')
            ->assertActionMounted('details')
            ->assertSee('نطاق الخدمة')
            ->assertSee($this->project->client->name);
    }

    public function test_each_section_is_its_own_page_with_only_its_tabs(): void
    {
        foreach (['design', 'takeoff', 'execution', 'phases', 'accounts', 'activity'] as $section) {
            $this->get(ProjectResource::getUrl($section, ['record' => $this->project]))->assertOk();
        }

        $this->get(ProjectResource::getUrl('supply', ['record' => $this->project]))->assertForbidden();

        $design = Livewire::test(ProjectDesign::class, ['record' => $this->project->getRouteKey()]);
        $this->assertSame([DesignDeliverablesStepperRelationManager::class], $design->instance()->getRelationManagers());

        $takeoff = Livewire::test(ProjectTakeoff::class, ['record' => $this->project->getRouteKey()]);
        $this->assertContains(TakeoffSpacesRelationManager::class, $takeoff->instance()->getRelationManagers());

        $accounts = Livewire::test(ProjectAccounts::class, ['record' => $this->project->getRouteKey()]);
        $this->assertContains(CraftsmanAssignmentsRelationManager::class, $accounts->instance()->getRelationManagers(), 'craftsmen show in accounts too');

        $this->get(ProjectResource::getUrl('phases', ['record' => $this->project]))
            ->assertOk()
            ->assertSeeLivewire(ProjectPhasesCardsWidget::class);

        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project, 'showSummary' => false])
            ->assertSee($this->project->phases()->first()->name)
            ->assertDontSee('المرحلة الحالية');
    }

    public function test_alerts_show_what_waits_and_link_to_its_section(): void
    {
        $deliverable = $this->stage(1)->deliverables()->firstOrFail();
        $deliverable->update(['status' => DeliverableStatus::ChangesRequested]);

        $alerts = app(ProjectAlerts::class)->for($this->project, auth()->user());
        $alert = collect($alerts)->firstWhere('section', 'design');

        $this->assertNotNull($alert);
        $this->assertSame(ProjectAlerts::WARNING, $alert['level']);
        $this->assertSame(ProjectResource::getUrl('design', ['record' => $this->project]), $alert['url']);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertSee('العميل طلب تعديل على 1 تسليم');

        $this->assertSame(ProjectResource::getUrl('design', ['record' => $this->project]), Links::project($this->project, 'design'));
    }

    public function test_the_deliverables_show_as_steps_and_cards_with_one_main_button(): void
    {
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->stages[0]->markAsApproved(auth()->id());
        $deliverable = $this->stage(1)->deliverables()->firstOrFail();

        Livewire::test(DesignDeliverablesStepperRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProjectV2::class])
            ->assertSee('اتعتمدت')
            ->assertSee('لسه مفيش نسخة')
            ->assertTableActionVisible('upload_version', $deliverable)
            ->assertTableActionHidden('send', $deliverable)
            ->assertTableActionVisible('versions', $deliverable);
    }

    public function test_spaces_are_added_from_the_3d_step_and_groups_follow_the_stage_order(): void
    {
        $page = Livewire::test(DesignDeliverablesStepperRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProjectV2::class])
            ->assertSee('إضافة فراغات')
            ->call('mountTableAction', 'add_deliverables', null, ['stage_id' => $this->stage(2)->id])
            ->assertTableActionDataSet(['stage_id' => $this->stage(2)->id])
            ->setTableActionData(['titles' => ['ريسبشن', 'مطبخ']])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(['ريسبشن', 'مطبخ'], $this->stage(2)->deliverables()->pluck('title')->all());

        $stages = $page->instance()->getTableRecords()->pluck('project_sub_phase_id')->unique()->values()->all();
        $this->assertSame([$this->stage(1)->id, $this->stage(2)->id, $this->stage(3)->id], $stages, '2D, then 3D, then full 2D');
    }
}
