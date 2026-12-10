<?php

namespace Tests\Feature;

use App\Enums\EstimateStatus;
use App\Enums\MaterialUnit;
use App\Enums\TreasuryPurpose;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\BudgetRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Models\BudgetLine;
use App\Models\Estimate;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectItem;
use App\Models\WorkItem;
use App\Services\EstimateService;
use App\Services\ProjectBudgetService;
use App\Services\ProjectItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProjectBudgetTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private Material $pipe;

    private Material $paint;

    private ProjectItem $plumbingItem;

    private ProjectItem $paintingItem;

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

        $this->actingAs($this->userWithRole('admin'));
        $this->makeTreasury(TreasuryPurpose::CompanyMain, 1_000_000);
        $this->project = $this->makeProject();

        $this->pipe = Material::create(['name' => 'ماسورة', 'unit' => MaterialUnit::LinearMeter, 'current_price' => 100]);
        $this->paint = Material::create(['name' => 'دهان', 'unit' => MaterialUnit::Liter, 'current_price' => 50]);

        $plumbing = WorkItem::create(['name' => 'تأسيس سباكة', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Plumbing, 'labor_rate' => 100]);
        $plumbing->materials()->create(['material_id' => $this->pipe->id, 'quantity_per_unit' => 10, 'waste_percent' => 0]);
        $painting = WorkItem::create(['name' => 'دهانات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting, 'labor_rate' => 10]);
        $painting->materials()->create(['material_id' => $this->paint->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 0]);

        $items = app(ProjectItemsService::class);
        $this->plumbingItem = $items->addFromCatalog($this->project, $plumbing, 2);    // 2,000 + 200 = 2,200 · risk 106
        $this->paintingItem = $items->addFromCatalog($this->project, $painting, 100);  // 1,000 + 1,000 = 2,000 · risk 120
    }

    private function approveNewVersion(): Estimate
    {
        $service = app(EstimateService::class);
        $estimate = $service->issue($this->project, $this->settings);
        $service->send($estimate);
        $service->decide($estimate, EstimateStatus::Approved, auth()->user());

        return $estimate->fresh();
    }

    private function line(ProjectItem $item): BudgetLine
    {
        return BudgetLine::where('project_id', $this->project->id)->where('project_item_id', $item->id)->firstOrFail();
    }

    private function expense(array $attributes = [], array $lines = []): ProjectExpense
    {
        $expense = ProjectExpense::create($attributes + [
            'project_id' => $this->project->id,
            'title' => 'مصروف',
            'expense_date' => now()->toDateString(),
            'amount' => 1, // replaced by the lines' sum when there are lines
            'payment_source' => 'company_fund',
            'status' => 'approved',
        ]);

        foreach ($lines as $line) {
            $expense->items()->create($line);
        }

        if ($lines !== []) {
            $expense->syncAmountFromItems();
        }

        return $expense->fresh();
    }

    public function test_approving_an_estimate_builds_the_budget(): void
    {
        $this->assertFalse($this->project->hasBudget());

        $estimate = $this->approveNewVersion();
        $this->project->refresh();

        $this->assertTrue($this->project->hasBudget());
        $this->assertSame('4200.00', $this->project->budget_total);
        $this->assertSame('226.00', $this->project->contingency_total);
        $this->assertCount(2, $this->project->budgetLines);

        $plumbing = $this->line($this->plumbingItem);
        $this->assertSame($estimate->id, $plumbing->estimate_id);
        $this->assertSame('2200.00', $plumbing->cost_budget);
        $this->assertSame('2000.00', $plumbing->materials_budget);
        $this->assertSame('106.00', $plumbing->contingency_budget);
        $this->assertSame(WorkSection::Plumbing, $plumbing->section);
    }

    public function test_spending_is_counted_per_line_from_invoice_lines_and_whole_expenses(): void
    {
        $this->approveNewVersion();
        $plumbing = $this->line($this->plumbingItem);
        $painting = $this->line($this->paintingItem);

        // One invoice for both items: lines point at their own budget line, or follow the invoice.
        $this->expense(['budget_line_id' => $plumbing->id], [
            ['material_id' => $this->pipe->id, 'description' => 'ماسورة', 'quantity' => 15, 'unit_price' => 110],   // 1,650 → plumbing
            ['material_id' => $this->paint->id, 'description' => 'دهان', 'quantity' => 10, 'unit_price' => 55, 'budget_line_id' => $painting->id], // 550 → painting
        ]);
        $this->expense(['budget_line_id' => $plumbing->id, 'amount' => 300, 'title' => 'مصنعية سباك']);  // labor, no lines
        $this->expense(['amount' => 200, 'title' => 'نقل مخلفات']);                                         // unassigned
        $this->expense(['budget_line_id' => $painting->id, 'amount' => 5000, 'status' => 'pending_review']); // not approved

        $actuals = app(ProjectBudgetService::class)->actuals($this->project);
        $this->assertSame(['total' => 1950.0, 'materials' => 1650.0, 'other' => 300.0], $actuals[(string) $plumbing->id]);
        $this->assertSame(550.0, $actuals[(string) $painting->id]['total']);
        $this->assertSame(200.0, $actuals['']['total']);

        $summary = app(ProjectBudgetService::class)->summary($this->project->fresh());
        $this->assertSame(2700.0, $summary['totals']['spent']);
        $this->assertSame(1500.0, $summary['totals']['remaining']);
        $this->assertSame('warning', $summary['lines']->firstWhere('line.id', $plumbing->id)['status']); // 1,950 of 2,200 = 88.6%
        $this->assertSame('ok', $summary['lines']->firstWhere('line.id', $painting->id)['status']);
    }

    public function test_overruns_draw_on_the_reserve_then_go_past_it(): void
    {
        $this->approveNewVersion();
        $plumbing = $this->line($this->plumbingItem);

        $this->expense(['budget_line_id' => $plumbing->id, 'amount' => 2250]); // 50 over, reserve 106
        $summary = app(ProjectBudgetService::class)->summary($this->project->fresh());
        $this->assertSame('over', $summary['lines']->firstWhere('line.id', $plumbing->id)['status']);
        $this->assertSame(50.0, $summary['totals']['contingency_used']);
        $this->assertSame(176.0, $summary['totals']['contingency_left']);

        $this->expense(['budget_line_id' => $plumbing->id, 'amount' => 100]); // 150 over > 106
        $summary = app(ProjectBudgetService::class)->summary($this->project->fresh());
        $this->assertSame('over_reserve', $summary['lines']->firstWhere('line.id', $plumbing->id)['status']);
        $this->assertSame(1, $summary['totals']['over_lines']);
    }

    public function test_a_newer_approved_version_keeps_the_spending_links(): void
    {
        $this->approveNewVersion();
        $oldPlumbing = $this->line($this->plumbingItem);
        $oldPainting = $this->line($this->paintingItem);
        $labor = $this->expense(['budget_line_id' => $oldPlumbing->id, 'amount' => 300]);
        $this->expense(['budget_line_id' => $oldPainting->id, 'amount' => 400]);

        // Painting is dropped from the project, plumbing doubles.
        $this->paintingItem->delete();
        $this->plumbingItem->update(['quantity' => 4]);
        $v2 = $this->approveNewVersion();

        $lines = $this->project->budgetLines()->get();
        $this->assertCount(2, $lines);

        $newPlumbing = $this->line($this->plumbingItem);
        $this->assertSame($v2->id, $newPlumbing->estimate_id);
        $this->assertSame('4400.00', $newPlumbing->cost_budget);
        $this->assertSame($newPlumbing->id, $labor->fresh()->budget_line_id);

        $orphan = $lines->firstWhere('id', $oldPainting->id);
        $this->assertSame('0.00', $orphan->cost_budget);
        $this->assertStringContainsString('خارج المقايسة', $orphan->name);
        $this->assertSame('4400.00', $this->project->fresh()->budget_total);
    }

    public function test_a_budget_line_must_belong_to_the_expenses_project(): void
    {
        $this->approveNewVersion();
        $other = $this->makeProject();

        $this->expectException(BusinessRuleException::class);
        ProjectExpense::create([
            'project_id' => $other->id, 'title' => 'غلط', 'expense_date' => now(), 'amount' => 10,
            'payment_source' => 'company_fund', 'status' => 'approved',
            'budget_line_id' => $this->line($this->plumbingItem)->id,
        ]);
    }

    public function test_material_suggests_its_budget_line(): void
    {
        $this->approveNewVersion();
        $service = app(ProjectBudgetService::class);

        $this->assertSame($this->line($this->paintingItem)->id, $service->suggestLineForMaterial($this->project->id, $this->paint->id));
        $this->assertNull($service->suggestLineForMaterial($this->project->id, Material::create(['name' => 'جبس', 'unit' => MaterialUnit::Bag])->id));
    }

    public function test_expense_form_links_lines_to_the_budget(): void
    {
        $this->approveNewVersion();
        $painting = $this->line($this->paintingItem);

        Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => EditProject::class])
            ->mountTableAction('create')
            ->assertSee('بند الميزانية')
            ->setTableActionData([
                'title' => 'دهان',
                'expense_date' => now()->toDateString(),
                'payment_source' => 'company_fund',
                'status' => 'approved',
                'amount' => 1,
            ])
            ->set('mountedTableActionsData.0.items', [
                ['material_id' => $this->paint->id, 'description' => 'دهان', 'quantity' => 4, 'unit' => 'liter', 'unit_price' => 50, 'budget_line_id' => $painting->id],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame($painting->id, ProjectExpense::latest('id')->first()->items->first()->budget_line_id);
        $this->assertSame(200.0, app(ProjectBudgetService::class)->actuals($this->project)[(string) $painting->id]['total']);
    }

    public function test_budget_tab_shows_lines_and_spending(): void
    {
        $this->approveNewVersion();
        $plumbing = $this->line($this->plumbingItem);
        $this->expense(['budget_line_id' => $plumbing->id, 'amount' => 2250, 'title' => 'مواسير زيادة']);
        $this->expense(['amount' => 200, 'title' => 'نقل مخلفات']);

        Livewire::test(BudgetRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords($this->project->budgetLines)
            ->assertSee('الميزانية (التكلفة المعتمدة)')
            ->assertSee('بيسحب من الاحتياطي')
            ->assertSee('منهم 200 مش مربوط ببند')
            ->mountTableAction('spending', $plumbing)
            ->assertSee('مواسير زيادة');

        Livewire::test(BudgetRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->mountTableAction('unassigned')
            ->assertSee('نقل مخلفات');
    }

    public function test_budget_can_be_built_for_an_estimate_approved_before_budgets(): void
    {
        $estimate = $this->approveNewVersion();
        $this->project->budgetLines()->delete();
        $this->project->forceFill(['budget_locked_at' => null, 'budget_total' => null, 'contingency_total' => null])->saveQuietly();

        Livewire::test(BudgetRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->callTableAction('generate')
            ->assertHasNoTableActionErrors();

        $this->assertSame('4200.00', $this->project->fresh()->budget_total);
        $this->assertSame($estimate->id, $this->project->budgetLines()->first()->estimate_id);
    }

    public function test_only_users_who_see_money_get_the_budget_tab(): void
    {
        $this->actingAs($this->userWithRole('supervisor'));
        $this->assertFalse(BudgetRelationManager::canViewForRecord($this->project, ViewProject::class));

        $this->actingAs($this->userWithRole('project_manager'));
        $this->assertTrue(BudgetRelationManager::canViewForRecord($this->project, ViewProject::class));
    }
}
