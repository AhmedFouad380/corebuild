<?php

namespace Tests\Feature;

use App\Enums\DeliverableStatus;
use App\Enums\ServiceScope;
use App\Exceptions\BusinessRuleException;
use App\Filament\Client\Resources\ProjectResource\Pages\ViewProject as ClientViewProject;
use App\Filament\Client\Resources\ProjectResource\RelationManagers\DesignDeliverablesRelationManager as ClientDeliverables;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectV2;
use App\Filament\Resources\ProjectResource\RelationManagers\DesignDeliverablesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\DesignDeliverablesStepperRelationManager;
use App\Models\DesignDeliverable;
use App\Models\Project;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\User;
use App\Services\DesignDeliverableService;
use App\Services\ProjectCloneService;
use Database\Seeders\DesignProjectTemplateSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class DesignDeliverablesTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private User $admin;

    private User $client;

    private DesignDeliverableService $service;

    /** @var list<ProjectSubPhase> visit, 2D, 3D, full 2D, takeoff, BOQ, schedule */
    private array $stages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->seed(DesignProjectTemplateSeeder::class);

        $this->project = $this->makeProject();
        $this->project->update(['service_scope' => ServiceScope::Design, 'status' => 'planned']);
        app(ProjectCloneService::class)->cloneTemplateToProject(
            $this->project,
            ProjectTemplate::where('name', DesignProjectTemplateSeeder::NAME)->firstOrFail(),
        );
        $this->stages = ProjectSubPhase::sequentialChain($this->project->id)->all();

        $this->client = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $this->client->id]);
        $this->service = app(DesignDeliverableService::class);
    }

    private function finishVisit(): void
    {
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->stages[0]->markAsApproved($this->admin->id);
    }

    private function upload(DesignDeliverable $deliverable, string $name = 'plan.pdf'): void
    {
        $path = "design/{$this->project->id}/".uniqid().'.pdf';
        Storage::disk('public')->put($path, 'pdf');
        $this->service->addVersion($deliverable->refresh(), [$path], [$path => $name], 'نسخة', $this->admin);
    }

    private function requestChanges(DesignDeliverable $deliverable, string $comment = 'غيّر لون الحيطة'): void
    {
        $this->service->decide($deliverable->refresh(), false, $comment, $this->client, '10.0.0.1');
    }

    /** @return list<DesignDeliverable> */
    private function addSpaces(): array
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();
        $this->upload($plan);
        $this->service->decide($plan->refresh(), true, null, $this->client);

        return $this->service->addDeliverables($this->stages[2]->fresh(), ['ريسبشن', 'نوم ماستر']);
    }

    public function test_cloning_sets_up_client_approval_stages(): void
    {
        [, $plan2d, $renders, $full2d, $takeoff] = $this->stages;

        $this->assertTrue($plan2d->requires_client_approval);
        $this->assertNull($plan2d->free_revisions);
        $this->assertTrue($renders->per_space);
        $this->assertSame(2, $renders->free_revisions);
        $this->assertFalse($takeoff->requires_client_approval);

        $this->assertSame(1, $plan2d->deliverables()->count(), 'whole-stage approval gets its deliverable at once');
        $this->assertSame(1, $full2d->deliverables()->count());
        $this->assertSame(0, $renders->deliverables()->count(), 'the 3D gets one deliverable per space, added by the designer');
    }

    public function test_uploading_to_a_locked_stage_is_refused_and_leaves_nothing(): void
    {
        $plan = $this->stages[1]->deliverables()->first();

        try {
            $this->upload($plan);
            $this->fail('A locked stage should refuse uploads.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('مقفولة', $e->getMessage());
        }

        $this->assertSame(0, $plan->versions()->count());
        $this->assertSame(DeliverableStatus::Draft, $plan->fresh()->status);
    }

    public function test_client_approval_of_every_deliverable_approves_the_stage_and_opens_the_next(): void
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();

        $this->upload($plan);
        $this->assertSame('in_progress', $this->stages[1]->fresh()->status, 'the first upload starts the stage');
        $this->assertSame(DeliverableStatus::WithClient, $plan->fresh()->status);

        $this->service->decide($plan->refresh(), true, null, $this->client, '10.0.0.1');

        $version = $plan->versions()->first();
        $this->assertSame('approved', $version->client_decision);
        $this->assertSame($this->client->id, $version->decided_by);
        $this->assertSame('10.0.0.1', $version->decided_ip);
        $this->assertSame('approved', $this->stages[1]->fresh()->status);
        $this->assertArrayNotHasKey($this->stages[2]->id, ProjectSubPhase::locksFor($this->project->id), '3D opens');
    }

    public function test_a_client_approval_stage_cannot_be_approved_by_hand(): void
    {
        $this->finishVisit();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('بموافقة العميل');
        $this->stages[1]->markAsApproved($this->admin->id);
    }

    public function test_the_3d_stage_needs_every_space_approved(): void
    {
        [$reception, $bedroom] = $this->addSpaces();
        $this->upload($reception);
        $this->upload($bedroom);

        $this->service->decide($reception->refresh(), true, null, $this->client);
        $this->assertSame('in_progress', $this->stages[2]->fresh()->status);

        $this->service->decide($bedroom->refresh(), true, null, $this->client);
        $this->assertSame('approved', $this->stages[2]->fresh()->status);
    }

    public function test_two_free_revisions_then_a_manager_must_approve(): void
    {
        [$reception] = $this->addSpaces();

        $this->upload($reception);                 // v1
        $this->requestChanges($reception);
        $this->assertSame(DeliverableStatus::ChangesRequested, $reception->fresh()->status);
        $this->upload($reception);                 // v2 = revision 1
        $this->requestChanges($reception);
        $this->upload($reception);                 // v3 = revision 2
        $this->assertSame(0, $reception->fresh()->revisionsLeft());

        $this->requestChanges($reception, 'عايز رخام بدل البورسلين');
        $this->assertSame(DeliverableStatus::AwaitingExtraApproval, $reception->fresh()->status);

        try {
            $this->upload($reception);
            $this->fail('No upload while the extra revision waits for a manager.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('موافقة المدير', $e->getMessage());
        }

        $pm = $this->userWithRole('project_manager');
        try {
            $this->service->approveExtraRevision($reception->fresh(), $pm);
            $this->fail('A project manager has no approve_extra_revision by default.');
        } catch (BusinessRuleException) {
            $this->assertSame(DeliverableStatus::AwaitingExtraApproval, $reception->fresh()->status);
        }

        $this->service->approveExtraRevision($reception->fresh(), $this->admin);
        $this->assertSame(DeliverableStatus::ChangesRequested, $reception->fresh()->status);
        $this->assertSame($this->admin->id, $reception->latestVersion()->first()->extra_approved_by);

        $this->upload($reception);                 // v4 = extra revision
        $reception->refresh();
        $this->assertTrue($reception->latestVersion()->first()->is_extra_revision);
        $this->assertSame('3 من 2 + 1 زيادة', $reception->revisionsLabel());
        $this->assertSame(DeliverableStatus::WithClient, $reception->status);
    }

    public function test_refusing_an_extra_revision_sends_the_version_back_to_the_client(): void
    {
        [$reception] = $this->addSpaces();
        $this->upload($reception);
        foreach ([1, 2] as $i) {
            $this->requestChanges($reception);
            $this->upload($reception);
        }
        $this->requestChanges($reception);

        $this->service->rejectExtraRevision($reception->fresh(), $this->admin, 'التعديل ده تغيير في الفكرة، محتاج عرض سعر');

        $reception->refresh();
        $this->assertSame(DeliverableStatus::WithClient, $reception->status);
        $this->assertSame('التعديل ده تغيير في الفكرة، محتاج عرض سعر', $reception->staff_note);
        $this->assertNull($reception->latestVersion()->first()->client_decision);

        $this->service->decide($reception, true, null, $this->client);
        $this->assertSame(DeliverableStatus::Approved, $reception->fresh()->status);
    }

    public function test_only_the_projects_client_or_staff_can_decide(): void
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();
        $this->upload($plan);

        try {
            $this->service->decide($plan->refresh(), true, null, $this->userWithRole('client'));
            $this->fail('Another client cannot decide.');
        } catch (BusinessRuleException) {
            $this->assertSame(DeliverableStatus::WithClient, $plan->fresh()->status);
        }

        $this->expectExceptionMessage('اكتب التعديلات المطلوبة');
        $this->service->decide($plan->refresh(), false, '  ', $this->client);
    }

    public function test_designer_tab_adds_spaces_uploads_and_sends(): void
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();
        $this->upload($plan);
        $this->service->decide($plan->refresh(), true, null, $this->client);

        $component = Livewire::test(DesignDeliverablesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->callTableAction('add_deliverables', data: ['stage_id' => $this->stages[2]->id, 'titles' => ['ريسبشن', 'مطبخ']])
            ->assertHasNoTableActionErrors();

        $kitchen = DesignDeliverable::where('title', 'مطبخ')->firstOrFail();
        $this->assertSame(2, $kitchen->free_revisions);

        $component
            ->callTableAction('upload_version', $kitchen, [
                'files' => [UploadedFile::fake()->create('kitchen.pdf', 200, 'application/pdf')],
                'notes' => 'أول تصور',
                'send' => true,
            ])
            ->assertHasNoTableActionErrors();

        $version = $kitchen->versions()->firstOrFail();
        $this->assertSame(DeliverableStatus::WithClient, $kitchen->fresh()->status);
        $this->assertNotNull($version->sent_at);
        Storage::disk('public')->assertExists($version->files[0]);
        $this->assertSame('kitchen.pdf', $version->file_names[$version->files[0]]);

        $component
            ->callTableAction('record_decision', $kitchen->fresh(), ['decision' => 'changes', 'comment' => 'جزيرة في النص'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(DeliverableStatus::ChangesRequested, $kitchen->fresh()->status);
        $this->assertSame($this->admin->id, $kitchen->versions()->first()->decided_by, 'recorded on the client\'s behalf');
    }

    public function test_extra_revision_buttons_follow_the_permission(): void
    {
        [$reception] = $this->addSpaces();
        $this->upload($reception);
        foreach ([1, 2] as $i) {
            $this->requestChanges($reception);
            $this->upload($reception);
        }
        $this->requestChanges($reception);

        $this->actingAs($this->userWithRole('project_manager'));
        Livewire::test(DesignDeliverablesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('approve_extra', $reception)
            ->assertTableActionHidden('upload_version', $reception);

        $this->actingAs($this->admin);
        Livewire::test(DesignDeliverablesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('approve_extra', $reception)
            ->assertTableActionVisible('upload_version', $reception->fresh());
    }

    public function test_client_portal_shows_sent_designs_and_takes_the_decision(): void
    {
        [$reception, $bedroom] = $this->addSpaces();
        $this->upload($reception);

        $this->actingAs($this->client);
        Filament::setCurrentPanel(Filament::getPanel('client'));

        Livewire::test(ClientDeliverables::class, ['ownerRecord' => $this->project, 'pageClass' => ClientViewProject::class])
            ->assertOk()
            ->assertCanSeeTableRecords([$reception])
            ->assertCanNotSeeTableRecords([$bedroom])
            ->assertSee('مستني رأيك')
            ->mountTableAction('view', $reception)
            ->assertSee('plan.pdf');

        Livewire::test(ClientDeliverables::class, ['ownerRecord' => $this->project, 'pageClass' => ClientViewProject::class])
            ->callTableAction('request_changes', $reception, ['comment' => 'إضاءة أدفى'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(DeliverableStatus::ChangesRequested, $reception->fresh()->status);
        $this->assertSame($this->client->id, $reception->latestVersion()->first()->decided_by);
    }

    public function test_someone_elses_client_cannot_decide_from_the_portal(): void
    {
        [$reception] = $this->addSpaces();
        $this->upload($reception);

        $this->actingAs($this->userWithRole('client'));
        Filament::setCurrentPanel(Filament::getPanel('client'));

        $this->assertFalse(ClientDeliverables::canViewForRecord($this->project, ClientViewProject::class)
            && auth()->user()->canAccessProject($this->project));
    }

    public function test_client_approval_stages_run_in_parallel_but_the_takeoff_waits_for_all(): void
    {
        $this->finishVisit();
        [$reception] = $this->service->addDeliverables($this->stages[2]->fresh(), ['ريسبشن']);
        $full = $this->stages[3]->deliverables()->first();

        $this->upload($reception);
        $this->upload($full);

        $this->assertSame('in_progress', $this->stages[2]->fresh()->status, '3D starts before 2D is approved');
        $this->assertSame('in_progress', $this->stages[3]->fresh()->status, 'full 2D starts before 3D is approved');

        $locks = ProjectSubPhase::locksFor($this->project->id);
        $this->assertArrayNotHasKey($this->stages[2]->id, $locks);
        $this->assertArrayNotHasKey($this->stages[3]->id, $locks);
        $this->assertSame($this->stages[1]->id, $locks[$this->stages[4]->id]->id, 'the takeoff waits for 2D');
    }

    public function test_staff_approve_a_draft_on_the_clients_behalf(): void
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();
        $path = "design/{$this->project->id}/plan.pdf";
        Storage::disk('public')->put($path, 'pdf');
        $this->service->addVersion($plan, [$path], [$path => 'plan.pdf'], null, $this->admin, send: false);

        $this->service->approveOnBehalf($plan->refresh(), $this->admin, 'وافق في الاجتماع');

        $version = $plan->latestVersion()->first();
        $this->assertNotNull($version->sent_at, 'sent first, so the client sees it');
        $this->assertSame('approved', $version->client_decision);
        $this->assertSame($this->admin->id, $version->decided_by);
        $this->assertSame(DeliverableStatus::Approved, $plan->fresh()->status);
    }

    public function test_approve_button_on_the_stepper_tab(): void
    {
        $this->finishVisit();
        $plan = $this->stages[1]->deliverables()->first();
        $this->upload($plan);

        Livewire::test(DesignDeliverablesStepperRelationManager::class, [
            'ownerRecord' => $this->project,
            'pageClass' => ViewProjectV2::class,
        ])
            ->assertTableActionVisible('approve_now', $plan)
            ->callTableAction('approve_now', $plan, data: ['note' => null])
            ->assertHasNoTableActionErrors();

        $this->assertSame(DeliverableStatus::Approved, $plan->fresh()->status);
    }
}
