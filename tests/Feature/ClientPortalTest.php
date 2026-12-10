<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Client\Resources\ProjectResource as ClientProjectResource;
use App\Filament\Client\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Client\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Client\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Filament\Client\Resources\ProjectResource\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\ClientResource\Pages\ListClients;
use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $clientUser;

    private Project $mine;

    private Project $someoneElses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->mine = $this->makeProject();
        $this->someoneElses = $this->makeProject();

        $this->clientUser = $this->userWithRole('client');
        $this->mine->client->update(['user_id' => $this->clientUser->id]);

        $this->mine->phases()->create(['name' => 'سباكة'])
            ->subPhases()->create(['name' => 'تمديد مواسير', 'assigned_to' => $this->userWithRole('worker')->id]);

        Filament::setCurrentPanel(Filament::getPanel('client'));
    }

    private function expense(Project $project, string $status, string $title): ProjectExpense
    {
        return ProjectExpense::create([
            'project_id' => $project->id, 'title' => $title, 'expense_date' => now(),
            'amount' => 1_000, 'payment_source' => 'supervisor_pocket', 'status' => $status,
        ]);
    }

    public function test_panel_access_rules(): void
    {
        $client = Filament::getPanel('client');
        $admin = Filament::getPanel('admin');

        $this->assertTrue($this->clientUser->canAccessPanel($client));
        $this->assertFalse($this->clientUser->canAccessPanel($admin));
        // A client role without a linked client record has nothing to see.
        $this->assertFalse($this->userWithRole('client')->canAccessPanel($client));
        $this->assertFalse($this->userWithRole('admin')->canAccessPanel($client));

        $this->actingAs($this->clientUser)->get('/client')->assertOk();
        $this->actingAs($this->clientUser)->get('/admin')->assertForbidden();
    }

    public function test_client_only_sees_own_projects(): void
    {
        $this->actingAs($this->clientUser);

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->mine])
            ->assertCanNotSeeTableRecords([$this->someoneElses]);

        $this->get(ClientProjectResource::getUrl('view', ['record' => $this->mine]))
            ->assertOk()
            ->assertSee('الملخص المالي');
        $this->get(ClientProjectResource::getUrl('view', ['record' => $this->someoneElses]))
            ->assertNotFound();
    }

    public function test_client_sees_approved_expenses_and_payments_only(): void
    {
        $approved = $this->expense($this->mine, 'approved', 'خامات معتمدة');
        $pending = $this->expense($this->mine, 'pending_review', 'خامات قيد المراجعة');
        $payment = ClientPayment::create([
            'project_id' => $this->mine->id, 'client_id' => $this->mine->client_id,
            'payment_reference' => 'RCP-1', 'amount' => 5_000, 'payment_date' => now(),
        ]);

        $this->actingAs($this->clientUser);
        $args = ['ownerRecord' => $this->mine, 'pageClass' => ViewProject::class];

        Livewire::test(ExpensesRelationManager::class, $args)
            ->assertCanSeeTableRecords([$approved])
            ->assertCanNotSeeTableRecords([$pending]);

        Livewire::test(PaymentsRelationManager::class, $args)
            ->assertCanSeeTableRecords([$payment]);
    }

    public function test_portal_is_read_only(): void
    {
        $this->actingAs($this->clientUser);

        $this->assertFalse(ClientProjectResource::canCreate());
        $this->assertFalse(ClientProjectResource::hasPage('edit'));
        $this->assertFalse($this->clientUser->can('update', $this->mine));
        $this->assertFalse($this->clientUser->can('create', ProjectExpense::class));
    }

    public function test_dashboard_and_phase_cards_render_for_the_client(): void
    {
        $this->actingAs($this->clientUser);

        $this->get('/client')->assertOk()->assertSee('متابعة مشاريعي');

        Livewire::test(ClientProjectResource\Widgets\ProjectPhasesWidget::class, ['record' => $this->mine])
            ->assertSee('تمديد مواسير')
            ->assertSee('نسبة الإنجاز الكلية');
    }

    public function test_staff_can_create_a_portal_login_for_a_client(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->userWithRole('admin'));
        $client = $this->someoneElses->client;

        Livewire::test(ListClients::class)
            ->callTableAction('portal_access', $client, data: [
                'email' => 'new-client@example.com',
                'password' => 'secret-pass-123',
            ])
            ->assertHasNoTableActionErrors();

        $user = $client->fresh()->user;
        $this->assertSame('new-client@example.com', $user->email);
        $this->assertTrue($user->hasRole('client'));
        $this->assertTrue(Hash::check('secret-pass-123', $user->password));
        $this->assertTrue($user->canAccessPanel(Filament::getPanel('client')));
    }

    public function test_gallery_groups_phase_photos_and_invoice_images(): void
    {
        $phase = $this->mine->phases()->first();
        $subPhase = $phase->subPhases()->first();
        $worker = $subPhase->assigned_to;

        $submit = function (string $status, string $file) use ($subPhase, $worker) {
            $subPhase->submissions()->create(['submitted_by' => $worker, 'review_status' => $status])
                ->attachments()->create(['file_path' => "inspections/{$file}", 'file_name' => $file]);
        };
        $submit('approved', 'approved.jpg');
        $submit('pending', 'pending.jpg');
        $submit('rejected', 'rejected.jpg');

        $invoice = fn (array $attributes) => ProjectExpense::create($attributes + [
            'project_id' => $this->mine->id, 'expense_date' => now(), 'amount' => 500,
            'payment_source' => 'supervisor_pocket', 'status' => 'approved',
        ]);
        $invoice(['title' => 'مواسير', 'project_phase_id' => $phase->id, 'invoice_receipt_file' => 'expenses/phase.jpg']);
        $invoice(['title' => 'كوع', 'project_sub_phase_id' => $subPhase->id, 'invoice_receipt_file' => 'expenses/subphase.jpg']);
        $invoice(['title' => 'نقل', 'invoice_receipt_file' => 'expenses/general.jpg']);
        $invoice(['title' => 'مرفوض', 'project_phase_id' => $phase->id, 'invoice_receipt_file' => 'expenses/draft.jpg', 'status' => 'draft']);

        $groups = ClientProjectResource::galleryFor($this->mine);
        $this->assertSame(['سباكة', 'فواتير عامة للمشروع'], array_column($groups, 'title'));
        // Linked directly to the phase, or through one of its sub-phases.
        $this->assertEqualsCanonicalizing(['مواسير', 'كوع'], $groups[0]['invoices']->pluck('title')->all());
        $this->assertCount(1, $groups[0]['submissions']);

        $this->actingAs($this->clientUser)
            ->get(ClientProjectResource::getUrl('view', ['record' => $this->mine]))
            ->assertOk()
            ->assertSee('inspections/approved.jpg')
            ->assertDontSee('inspections/pending.jpg')
            ->assertDontSee('inspections/rejected.jpg')
            ->assertSee('expenses/phase.jpg')
            ->assertSee('expenses/subphase.jpg')
            ->assertSee('expenses/general.jpg')
            ->assertDontSee('expenses/draft.jpg');
    }
}
