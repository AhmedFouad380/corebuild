<?php

namespace Tests\Feature;

use App\Enums\DrawingAnalysisStatus;
use App\Enums\NotificationType;
use App\Filament\Pages\NotificationCenter;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Models\ProjectExpense;
use App\Models\User;
use App\Services\DesignDeliverableService;
use App\Services\TakeoffApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BuildsDesignProject;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use BuildsDesignProject, BuildsFinanceFixtures, RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->makeDesignProject();
        $this->manager = $this->userWithRole('project_manager');
    }

    /** @return list<string> notification types the user received */
    private function received(User $user): array
    {
        return $user->notifications()->pluck('type')->all();
    }

    public function test_an_expense_waiting_for_review_reaches_its_approvers_and_every_admin_but_not_its_author(): void
    {
        $worker = $this->userWithRole('worker');
        $this->project->update(['project_manager_id' => $worker->id]); // so the worker sees the project
        $this->actingAs($worker);

        ProjectExpense::create([
            'project_id' => $this->project->id,
            'title' => 'أسمنت',
            'amount' => 4200,
            'expense_date' => today(),
            'payment_source' => 'company_fund',
        ]);

        $this->assertContains(NotificationType::ExpensePendingReview->value, $this->received($this->manager), 'has approve_expenses');
        $this->assertContains(NotificationType::ExpensePendingReview->value, $this->received($this->admin), 'admins get everything');
        $this->assertSame([], $this->received($worker), 'not the person who did it');

        $data = $this->manager->notifications()->first()->data;
        $this->assertSame('filament', $data['format'], 'shows in the bell');
        $this->assertSame($this->project->id, $data['project_id']);
        $this->assertStringContainsString('4,200', $data['title']);
        $this->assertStringContainsString('/admin/project-expenses/', $data['url']);
    }

    public function test_staff_without_access_to_the_project_are_left_out(): void
    {
        $outsider = $this->userWithRole('supervisor'); // approve_takeoff_site, but not on this project
        $this->approveDesignStages();
        $this->addTakeoff();

        app(TakeoffApprovalService::class)->approve($this->project, 'office', $this->manager);

        $this->assertSame([], $this->received($outsider));
        $this->assertContains(NotificationType::TakeoffAwaitingOtherSide->value, $this->received($this->admin));
    }

    public function test_takeoff_approvals_notify_the_other_side_then_the_estimators(): void
    {
        $this->approveDesignStages();
        $this->addTakeoff();
        $site = $this->userWithRole('supervisor');
        $this->project->phases()->first()->update(['supervisor_id' => $site->id]);
        $approvals = app(TakeoffApprovalService::class);

        $approvals->approve($this->project, 'office', $this->manager);
        $this->assertContains(NotificationType::TakeoffAwaitingOtherSide->value, $this->received($site));

        $approvals->approve($this->project, 'site', $site);
        $this->assertContains(NotificationType::TakeoffApproved->value, $this->received($this->manager), 'create_estimates');
    }

    public function test_the_client_is_told_about_a_new_design_and_staff_about_the_answer(): void
    {
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->stages[0]->markAsApproved($this->admin->id);
        $plan = $this->stage(1)->deliverables()->first();
        $path = "design/{$this->project->id}/plan.pdf";
        Storage::disk('public')->put($path, '%PDF');
        $service = app(DesignDeliverableService::class);

        $service->addVersion($plan, [$path], [$path => 'plan.pdf'], null, $this->admin);

        $this->assertSame([NotificationType::DesignSentToClient->value], $this->received($this->client));
        $this->assertStringContainsString('/client/projects/', $this->client->notifications()->first()->data['url']);

        $service->decide($plan->refresh(), false, 'كبّر المطبخ', $this->client);

        $this->assertContains(NotificationType::DesignChangesRequested->value, $this->received($this->manager));
        $this->assertContains(NotificationType::DesignChangesRequested->value, $this->received($this->admin));
        $this->assertNotContains(NotificationType::DesignChangesRequested->value, $this->received($this->client));
        $this->assertStringContainsString('كبّر المطبخ', $this->admin->notifications()->where('type', NotificationType::DesignChangesRequested->value)->first()->data['body']);
    }

    public function test_a_failed_drawing_analysis_notifies_who_asked_for_it(): void
    {
        $analysis = DrawingAnalysis::create([
            'project_id' => $this->project->id,
            'kind' => array_key_first(DrawingAnalysis::KINDS),
            'files' => [],
            'status' => DrawingAnalysisStatus::Processing,
            'requested_by' => $this->manager->id,
        ]);

        (new AnalyzeDrawings($analysis))->failed(new RuntimeException('overloaded'));

        $notification = $this->manager->notifications()->sole();
        $this->assertSame(NotificationType::DrawingAnalysisFailed->value, $notification->type);
        $this->assertSame('urgent', $notification->data['level']);
        $this->assertContains(NotificationType::DrawingAnalysisFailed->value, $this->received($this->admin));
    }

    public function test_the_notification_centre_lists_filters_and_marks_read(): void
    {
        $this->test_an_expense_waiting_for_review_reaches_its_approvers_and_every_admin_but_not_its_author();
        $this->actingAs($this->admin);

        $this->get(NotificationCenter::getUrl())->assertOk()->assertSee('مركز الإشعارات');
        $this->assertSame('1', NotificationCenter::getNavigationBadge());

        Livewire::test(NotificationCenter::class)
            ->assertCanSeeTableRecords($this->admin->notifications()->get())
            ->filterTable('type', [NotificationType::DesignApproved->value])
            ->assertCountTableRecords(0)
            ->resetTableFilters()
            ->callTableAction('read_all');

        $this->assertSame(0, $this->admin->unreadNotifications()->count());
        $this->assertNull(NotificationCenter::getNavigationBadge());
        $this->assertSame(1, DatabaseNotification::whereMorphedTo('notifiable', $this->manager)->whereNull('read_at')->count(), 'only mine');
    }
}
