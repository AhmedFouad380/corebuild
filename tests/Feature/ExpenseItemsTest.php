<?php

namespace Tests\Feature;

use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Enums\TreasuryPurpose;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectExpenseResource\Pages\CreateProjectExpense;
use App\Filament\Resources\ProjectExpenseResource\Pages\EditProjectExpense;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Models\Material;
use App\Models\MaterialPrice;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\Supplier;
use App\Models\TreasuryTransaction;
use App\Services\MaterialPriceBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ExpenseItemsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private Material $tiles;

    private Material $adhesive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->makeTreasury(TreasuryPurpose::CompanyMain, 100_000);
        $this->project = $this->makeProject();

        $this->tiles = $this->material('سيراميك 60×60', MaterialUnit::SquareMeter, 250);
        $this->adhesive = $this->material('لاصق سيراميك', MaterialUnit::Bag, 150);
    }

    /**
     * A material whose last known price is a month old, so newer invoices replace it.
     */
    private function material(string $name, MaterialUnit $unit, float $price): Material
    {
        $material = Material::create(['name' => $name, 'unit' => $unit]);
        app(MaterialPriceBook::class)->record($material, $price, MaterialPriceSource::Manual, ['recorded_at' => now()->subDays(30)]);

        return $material->fresh();
    }

    private function expenseTransactions()
    {
        return TreasuryTransaction::where('project_id', $this->project->id)->get();
    }

    private function expense(array $attributes = []): ProjectExpense
    {
        return ProjectExpense::create($attributes + [
            'project_id' => $this->project->id,
            'title' => 'توريد سيراميك',
            'expense_date' => now()->subDays(3)->toDateString(),
            'amount' => 3000,
            'payment_source' => 'company_fund',
            'status' => 'approved',
        ]);
    }

    private function addLines(ProjectExpense $expense): void
    {
        $expense->items()->create(['material_id' => $this->tiles->id, 'description' => '', 'quantity' => 10, 'unit_price' => 270]);
        $expense->items()->create(['material_id' => $this->adhesive->id, 'description' => '', 'quantity' => 2, 'unit_price' => 150]);
    }

    private function invoicePrices(ProjectExpense $expense)
    {
        return MaterialPrice::where('project_expense_id', $expense->id)->get();
    }

    public function test_line_total_unit_and_description_come_from_quantity_price_and_material(): void
    {
        $expense = $this->expense();
        $line = $expense->items()->create(['material_id' => $this->tiles->id, 'description' => '', 'quantity' => 12.5, 'unit_price' => 250.4]);

        $this->assertSame('3130.00', $line->total);
        $this->assertSame(MaterialUnit::SquareMeter, $line->unit);
        $this->assertSame('سيراميك 60×60', $line->description);
    }

    public function test_approved_invoice_lines_feed_the_price_history(): void
    {
        $supplier = Supplier::create(['name' => 'معرض الأمل']);
        $expense = $this->expense(['supplier_id' => $supplier->id]);
        $this->addLines($expense);

        $prices = $this->invoicePrices($expense);
        $this->assertCount(2, $prices);
        $this->assertTrue($prices->every(fn ($p) => $p->source === MaterialPriceSource::Invoice));
        $this->assertSame(now()->subDays(3)->toDateString(), $prices->first()->recorded_at->toDateString());
        $this->assertSame('معرض الأمل', $prices->first()->supplier_name);
        $this->assertSame('معرض الأمل', $expense->fresh()->vendor_name);

        // The invoice is dated 3 days ago, after the opening manual price: it is now the current price.
        $this->assertSame('270.00', $this->tiles->fresh()->current_price);
        $this->assertSame(MaterialPriceSource::Invoice, $this->tiles->fresh()->current_price_source);
    }

    public function test_only_approved_invoices_count_and_unapproving_restores_the_old_price(): void
    {
        $expense = $this->expense(['status' => 'pending_review']);
        $this->addLines($expense);

        $this->assertCount(0, $this->invoicePrices($expense));
        $this->assertSame('250.00', $this->tiles->fresh()->current_price);

        $expense->update(['status' => 'approved']);
        $this->assertCount(2, $this->invoicePrices($expense));
        $this->assertSame('270.00', $this->tiles->fresh()->current_price);

        $expense->update(['status' => 'rejected']);
        $this->assertCount(0, $this->invoicePrices($expense));
        $this->assertSame('250.00', $this->tiles->fresh()->current_price);
    }

    public function test_deleting_and_restoring_the_invoice_follows_through(): void
    {
        $expense = $this->expense();
        $this->addLines($expense);

        $expense->delete();
        $this->assertCount(0, $this->invoicePrices($expense));
        $this->assertSame('250.00', $this->tiles->fresh()->current_price);

        $expense->restore();
        $this->assertCount(2, $this->invoicePrices($expense));
    }

    public function test_changing_or_removing_a_line_updates_its_price(): void
    {
        $expense = $this->expense();
        $this->addLines($expense);

        $tilesLine = $expense->items()->where('material_id', $this->tiles->id)->first();
        $tilesLine->update(['unit_price' => 265]);
        $this->assertSame('265.00', $this->tiles->fresh()->current_price);

        $tilesLine->delete();
        $this->assertCount(1, $this->invoicePrices($expense));
        $this->assertSame('250.00', $this->tiles->fresh()->current_price);
    }

    public function test_invoice_prices_still_cannot_be_deleted_by_hand(): void
    {
        $expense = $this->expense();
        $this->addLines($expense);

        $this->expectException(BusinessRuleException::class);
        $this->invoicePrices($expense)->first()->delete();
    }

    public function test_amount_follows_the_lines_with_a_single_treasury_movement(): void
    {
        $expense = $this->expense(['amount' => 3000]);
        $this->addLines($expense); // 2700 + 300 = 3000, same as the amount

        $expense->syncAmountFromItems();
        $this->assertCount(1, $this->expenseTransactions());

        $expense->items()->first()->update(['quantity' => 11]); // 2970 + 300
        $expense->fresh()->syncAmountFromItems();

        $expense->refresh();
        $this->assertSame('3270.00', $expense->amount);
        $this->assertSame('327.00', $expense->management_fee_amount);
        // Original, its reversal and the corrected posting.
        $this->assertCount(3, $this->expenseTransactions());
    }

    public function test_expense_without_lines_keeps_its_typed_amount(): void
    {
        $expense = $this->expense(['amount' => 1234]);

        $expense->syncAmountFromItems();

        $this->assertSame('1234.00', $expense->fresh()->amount);
    }

    public function test_creating_an_expense_with_lines_from_the_resource_form(): void
    {
        $supplier = Supplier::create(['name' => 'معرض الأمل']);

        Livewire::test(CreateProjectExpense::class)
            ->fillForm([
                'project_id' => $this->project->id,
                'title' => 'توريد سيراميك الصالة',
                'expense_date' => now()->toDateString(),
                'payment_source' => 'company_fund',
                'status' => 'approved',
                'supplier_id' => $supplier->id,
            ])
            ->set('data.items', [
                ['material_id' => $this->tiles->id, 'description' => 'سيراميك 60×60', 'quantity' => 10, 'unit' => 'm2', 'unit_price' => 280],
                ['material_id' => null, 'description' => 'نقل ومشال', 'quantity' => 1, 'unit' => 'lump', 'unit_price' => 200],
            ])
            ->assertFormSet(['amount' => 3000])
            ->call('create')
            ->assertHasNoFormErrors();

        $expense = ProjectExpense::latest('id')->first();
        $this->assertSame('3000.00', $expense->amount);
        $this->assertSame('معرض الأمل', $expense->vendor_name);
        $this->assertCount(2, $expense->items);
        $this->assertCount(1, $this->invoicePrices($expense)); // the transport line has no material
        $this->assertSame('280.00', $this->tiles->fresh()->current_price);
        $this->assertCount(1, $this->expenseTransactions());
    }

    public function test_edit_page_renders_existing_lines(): void
    {
        $expense = $this->expense();
        $this->addLines($expense);

        Livewire::test(EditProjectExpense::class, ['record' => $expense->getKey()])
            ->assertOk()
            ->assertSee('سطور الفاتورة')
            ->assertFormSet(['amount' => '3000.00']);
    }

    public function test_creating_an_expense_with_lines_from_the_project_page(): void
    {
        Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => EditProject::class])
            ->mountTableAction('create')
            ->setTableActionData([
                'title' => 'لاصق',
                'expense_date' => now()->toDateString(),
                'payment_source' => 'company_fund',
                'status' => 'approved',
                'amount' => 1,
            ])
            ->set('mountedTableActionsData.0.items', [
                ['material_id' => $this->adhesive->id, 'description' => 'لاصق', 'quantity' => 4, 'unit' => 'bag', 'unit_price' => 160],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $expense = ProjectExpense::latest('id')->first();
        $this->assertSame('640.00', $expense->amount);
        $this->assertSame('160.00', $this->adhesive->fresh()->current_price);
    }
}
