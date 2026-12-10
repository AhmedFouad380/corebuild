<?php

namespace Tests\Feature;

use App\Enums\EstimateStatus;
use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use App\Filament\Client\Resources\EstimateResource as ClientEstimateResource;
use App\Filament\Client\Resources\EstimateResource\Pages\ListEstimates as ClientListEstimates;
use App\Filament\Client\Resources\EstimateResource\Pages\ViewEstimate as ClientViewEstimate;
use App\Filament\Resources\EstimateResource;
use App\Filament\Resources\EstimateResource\Pages\ViewEstimate;
use App\Filament\Resources\EstimateResource\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\EstimatesRelationManager;
use App\Models\Estimate;
use App\Models\Material;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\EstimateService;
use App\Services\ProjectItemsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class EstimateScreensTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private User $manager;

    private Material $pipe;

    private array $settings = [
        'expected_start_date' => '2026-12-01',
        'duration_months' => 4,
        'material_risk_percent' => 5,
        'labor_risk_percent' => 3,
        'monthly_escalation_percent' => 2,
        'fee_percent' => 10,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->userWithRole('project_manager');
        $this->project = $this->makeProject();
        $this->pipe = Material::create(['name' => 'ماسورة', 'unit' => MaterialUnit::LinearMeter, 'current_price' => 100]);

        $plumbing = WorkItem::create(['name' => 'تأسيس سباكة', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Plumbing, 'labor_rate' => 100]);
        $plumbing->materials()->create(['material_id' => $this->pipe->id, 'quantity_per_unit' => 10, 'waste_percent' => 0]);

        app(ProjectItemsService::class)->addFromCatalog($this->project, $plumbing, 2); // materials 2,000 · labor 200

        $this->actingAs($this->manager);
    }

    private function issue(): Estimate
    {
        return app(EstimateService::class)->issue($this->project, $this->settings);
    }

    public function test_project_manager_issues_an_estimate_from_the_project(): void
    {
        Livewire::test(EstimatesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('issue')
            ->assertSee('1</strong> بند بكميات', escape: false)
            ->assertTableActionDataSet(['fee_percent' => 10.0, 'pricing_model' => 'cost_plus_percent', 'refresh_prices' => true])
            ->setTableActionData($this->settings)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertRedirect();

        $estimate = $this->project->estimates()->first();
        $this->assertSame(EstimateStatus::Issued, $estimate->status);
        $this->assertSame('2200.00', $estimate->cost_total);
        $this->assertSame('220.00', $estimate->fee_total);
    }

    public function test_stale_prices_need_a_confirmation(): void
    {
        $this->pipe->forceFill(['current_price_at' => now()->subDays(90)])->saveQuietly();

        Livewire::test(EstimatesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('issue')
            ->assertSee('خامات سعرها قديم')
            ->setTableActionData($this->settings)
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['confirm_stale']);

        $this->assertSame(0, $this->project->estimates()->count());
    }

    public function test_supervisor_and_client_do_not_get_the_tab(): void
    {
        $this->actingAs($this->userWithRole('supervisor'));
        $this->assertFalse(EstimatesRelationManager::canViewForRecord($this->project, ViewProject::class));

        $this->actingAs($this->userWithRole('client'));
        $this->assertFalse(EstimatesRelationManager::canViewForRecord($this->project, ViewProject::class));
    }

    public function test_risk_is_overridden_before_sending_and_locked_after(): void
    {
        $estimate = $this->issue();
        $item = $estimate->items->first();

        $this->get(EstimateResource::getUrl('view', ['record' => $estimate]))->assertOk();

        Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $estimate, 'pageClass' => ViewEstimate::class])
            ->assertCanSeeTableRecords([$item])
            ->callTableAction('override_risk', $item, ['risk_percent' => 20, 'reason' => 'سعر النحاس بيزيد'])
            ->assertHasNoTableActionErrors()
            ->mountTableAction('materials', $item)
            ->assertSee('آخر فاتورة');

        $this->assertSame('440.00', $item->fresh()->risk_amount);  // 20% of 2,200
        $this->assertSame('440.00', $estimate->fresh()->risk_total);

        Livewire::test(ViewEstimate::class, ['record' => $estimate->getKey()])
            ->callAction('send')
            ->assertActionHidden('send')
            ->assertActionVisible('decide');

        $this->assertSame(EstimateStatus::Sent, $estimate->fresh()->status);

        Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $estimate->fresh(), 'pageClass' => ViewEstimate::class])
            ->assertTableActionHidden('override_risk', $item);
    }

    public function test_staff_records_the_clients_decision(): void
    {
        $estimate = $this->issue();
        app(EstimateService::class)->send($estimate);

        Livewire::test(ViewEstimate::class, ['record' => $estimate->getKey()])
            ->callAction('decide', ['decision' => 'revision_requested'])
            ->assertHasActionErrors(['note' => 'required']);

        Livewire::test(ViewEstimate::class, ['record' => $estimate->getKey()])
            ->callAction('decide', ['decision' => 'approved'])
            ->assertHasNoActionErrors();

        $this->assertSame(EstimateStatus::Approved, $estimate->fresh()->status);
        $this->assertSame($estimate->id, $this->project->fresh()->approved_estimate_id);
        $this->assertSame($this->manager->id, $estimate->fresh()->decided_by);
    }

    public function test_client_sees_only_sent_estimates_and_approves_one(): void
    {
        $client = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $client->id]);

        $draft = $this->issue();           // v1, superseded by v2
        $sent = $this->issue();            // v2
        app(EstimateService::class)->send($sent);
        $this->issue();                    // v3 issued: v2 is superseded
        $sent->refresh();
        $this->assertSame(EstimateStatus::Superseded, $sent->status);

        $current = $this->project->estimates()->first(); // v3
        app(EstimateService::class)->send($current);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($client);

        Livewire::test(ClientListEstimates::class)
            ->assertCanSeeTableRecords([$current])
            ->assertCanNotSeeTableRecords([$draft, $sent]);

        $this->assertSame('1', ClientEstimateResource::getNavigationBadge());

        $this->get(ClientEstimateResource::getUrl('view', ['record' => $current]))
            ->assertOk()
            ->assertSee('احتياطي تقلب الأسعار')
            ->assertDontSee('المخاطرة');
        $this->get(ClientEstimateResource::getUrl('view', ['record' => $draft]))->assertNotFound();

        Livewire::test(ClientViewEstimate::class, ['record' => $current->getKey()])
            ->callAction('request_revision', ['note' => ''])
            ->assertHasActionErrors(['note' => 'required']);

        Livewire::test(ClientViewEstimate::class, ['record' => $current->getKey()])
            ->callAction('approve', ['agree' => true])
            ->assertHasNoActionErrors()
            ->assertActionHidden('approve');

        $current->refresh();
        $this->assertSame(EstimateStatus::Approved, $current->status);
        $this->assertSame($client->id, $current->decided_by);
        $this->assertNotNull($current->decision_ip);
        $this->assertSame($current->id, $this->project->fresh()->approved_estimate_id);
    }

    public function test_client_cannot_open_another_clients_estimate(): void
    {
        $client = $this->userWithRole('client');
        $other = $this->makeProject();
        $other->client->update(['user_id' => $this->userWithRole('client')->id]);
        $this->project->client->update(['user_id' => $client->id]);

        $estimate = $this->issue();
        app(EstimateService::class)->send($estimate);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($other->client->user);

        $this->get(ClientEstimateResource::getUrl('view', ['record' => $estimate]))->assertNotFound();
    }
}
