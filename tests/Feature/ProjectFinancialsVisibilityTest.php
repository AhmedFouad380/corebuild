<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Resources\ProjectExpenseResource\Pages\ListProjectExpenses;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\Pages\ViewProjectV2;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use App\Filament\Widgets\LatestProjectsTableWidget;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProjectFinancialsVisibilityTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $supervisor;

    private User $manager;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $this->supervisor = $this->userWithRole('supervisor');
        $this->manager = $this->userWithRole('project_manager');
        $this->project = $this->makeProject();
        $this->project->update(['project_manager_id' => $this->supervisor->id, 'management_fee_percentage' => 12]);
    }

    public function test_supervisor_does_not_see_project_money_figures(): void
    {
        $this->actingAs($this->supervisor);
        $this->assertFalse($this->supervisor->canSeeProjectFinancials());

        Livewire::test(ListProjects::class)
            ->assertDontSee('أتعاب الإشراف')
            ->assertDontSee('رصيد العهدة')
            ->assertDontSee('نسبة إشراف');

        Livewire::test(ProjectPhasesCardsWidget::class, ['record' => $this->project])
            ->assertDontSee('عقد نسبة إشراف');

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertDontSee('رصيد العهدة');

        Livewire::test(ViewProjectV2::class, ['record' => $this->project->getRouteKey()])
            ->mountAction('details')
            ->assertDontSee('أتعاب الإشراف المستحقة')
            ->assertDontSee('رصيد العهدة المتبقي');

        Livewire::test(LatestProjectsTableWidget::class)
            ->assertTableColumnHidden('total_management_fees')
            ->assertTableColumnHidden('client_balance');

        Livewire::test(ListProjectExpenses::class)
            ->assertTableColumnHidden('management_fee_amount')
            ->assertTableColumnHidden('total_amount_billed');

        Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableColumnHidden('management_fee_rate');
    }

    public function test_project_manager_still_sees_them(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(ListProjects::class)
            ->assertSee('أتعاب الإشراف')
            ->assertSee('نسبة إشراف 12%');

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertSee('رصيد العهدة');

        Livewire::test(ViewProjectV2::class, ['record' => $this->project->getRouteKey()])
            ->mountAction('details')
            ->assertSee('أتعاب الإشراف المستحقة');

        Livewire::test(ListProjectExpenses::class)
            ->assertTableColumnVisible('management_fee_amount');
    }

    public function test_expense_without_fee_field_takes_the_project_rate(): void
    {
        $this->actingAs($this->supervisor);

        $expense = ProjectExpense::create([
            'project_id' => $this->project->id, 'title' => 'خامات', 'expense_date' => now(),
            'amount' => 1_000, 'payment_source' => 'supervisor_pocket',
        ]);

        $this->assertSame('12.00', $expense->management_fee_rate);
        $this->assertSame('120.00', $expense->management_fee_amount);
    }
}
