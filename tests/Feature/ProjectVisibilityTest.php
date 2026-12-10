<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectExpenseResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProjectVisibilityTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $supervisor;

    private User $worker;

    private Project $managed;   // supervisor is project manager

    private Project $supervised; // supervisor supervises a phase

    private Project $assigned;  // worker has a sub-phase

    private Project $other;     // nobody's

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->supervisor = $this->userWithRole('supervisor');
        $this->worker = $this->userWithRole('worker');

        $this->managed = $this->makeProject();
        $this->managed->update(['project_manager_id' => $this->supervisor->id]);

        $this->supervised = $this->makeProject();
        $this->supervised->phases()->create(['name' => 'تشطيب', 'supervisor_id' => $this->supervisor->id]);

        $this->assigned = $this->makeProject();
        $this->assigned->phases()->create(['name' => 'كهرباء'])
            ->subPhases()->create(['name' => 'تأسيس', 'assigned_to' => $this->worker->id]);

        $this->other = $this->makeProject();
    }

    private function visibleIds(User $user): array
    {
        return Project::visibleTo($user)->orderBy('id')->pluck('id')->all();
    }

    public function test_scope_matches_assignments(): void
    {
        $this->assertSame([$this->managed->id, $this->supervised->id], $this->visibleIds($this->supervisor));
        $this->assertSame([$this->assigned->id], $this->visibleIds($this->worker));
        $this->assertCount(4, $this->visibleIds($this->userWithRole('admin')));
        $this->assertCount(4, $this->visibleIds($this->userWithRole('project_manager')));
    }

    public function test_project_list_only_shows_own_projects(): void
    {
        $this->actingAs($this->supervisor);

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$this->managed, $this->supervised])
            ->assertCanNotSeeTableRecords([$this->assigned, $this->other]);
    }

    public function test_opening_another_project_by_url_is_forbidden(): void
    {
        $this->actingAs($this->supervisor);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->managed]))->assertOk();
        $this->get(ProjectResource::getUrl('view', ['record' => $this->other]))->assertNotFound();
        $this->assertFalse($this->supervisor->can('view', $this->other));
        $this->assertFalse($this->supervisor->can('update', $this->other));
    }

    public function test_expenses_follow_project_visibility(): void
    {
        $mine = ProjectExpense::create([
            'project_id' => $this->managed->id, 'title' => 'خامات', 'expense_date' => now(),
            'amount' => 100, 'payment_source' => 'supervisor_pocket', 'status' => 'pending_review',
        ]);
        $theirs = ProjectExpense::create([
            'project_id' => $this->other->id, 'title' => 'خامات', 'expense_date' => now(),
            'amount' => 100, 'payment_source' => 'supervisor_pocket', 'status' => 'pending_review',
        ]);

        $this->assertSame([$mine->id], ProjectExpense::visibleTo($this->supervisor)->pluck('id')->all());
        $this->assertTrue($this->supervisor->can('view', $mine));
        $this->assertFalse($this->supervisor->can('view', $theirs));

        $this->actingAs($this->supervisor)
            ->get(ProjectExpenseResource::getUrl('index'))
            ->assertOk()
            ->assertSee($this->managed->name);
    }

    public function test_cannot_record_an_expense_on_someone_elses_project(): void
    {
        $this->actingAs($this->worker);

        $this->assertThrows(fn () => ProjectExpense::create([
            'project_id' => $this->other->id, 'title' => 'خامات', 'expense_date' => now(),
            'amount' => 100, 'payment_source' => 'supervisor_pocket',
        ]), BusinessRuleException::class);

        $expense = ProjectExpense::create([
            'project_id' => $this->assigned->id, 'title' => 'خامات', 'expense_date' => now(),
            'amount' => 100, 'payment_source' => 'supervisor_pocket',
        ]);
        $this->assertSame('pending_review', $expense->status);
    }
}
