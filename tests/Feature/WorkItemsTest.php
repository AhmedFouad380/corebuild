<?php

namespace Tests\Feature;

use App\Enums\CraftsmanTrade;
use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\WorkItemResource;
use App\Filament\Resources\WorkItemResource\Pages\CreateWorkItem;
use App\Filament\Resources\WorkItemResource\Pages\EditWorkItem;
use App\Filament\Resources\WorkItemResource\Pages\ListWorkItems;
use App\Models\Material;
use App\Models\WorkItem;
use App\Services\MaterialPriceBook;
use App\Services\WorkItemCosting;
use Database\Seeders\WorkItemsCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class WorkItemsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Material $tiles;

    private Material $adhesive;

    private Material $grout;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tiles = Material::create(['name' => 'سيراميك', 'unit' => MaterialUnit::SquareMeter, 'current_price' => 250]);
        $this->adhesive = Material::create(['name' => 'لاصق', 'unit' => MaterialUnit::Bag, 'current_price' => 150]);
        $this->grout = Material::create(['name' => 'ترويبة', 'unit' => MaterialUnit::Kilogram]); // no price yet
    }

    private function tilingItem(): WorkItem
    {
        $item = WorkItem::create([
            'name' => 'سيراميك أرضيات',
            'unit' => MaterialUnit::SquareMeter,
            'trade' => CraftsmanTrade::Tiler,
            'labor_rate' => 60,
        ]);
        $item->materials()->create(['material_id' => $this->tiles->id, 'quantity_per_unit' => 1, 'waste_percent' => 7]);
        $item->materials()->create(['material_id' => $this->adhesive->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 5]);
        $item->materials()->create(['material_id' => $this->grout->id, 'quantity_per_unit' => 0.3, 'waste_percent' => 10]);

        return $item;
    }

    public function test_cost_uses_rate_waste_and_todays_prices(): void
    {
        $cost = app(WorkItemCosting::class)->forWorkItem($this->tilingItem(), 100);

        // Tiles: 100 x 1 x 1.07 = 107 m² x 250 = 26,750
        // Adhesive: 100 x 0.2 x 1.05 = 21 bags x 150 = 3,150
        // Grout: 33 kg, no price yet
        $this->assertSame(107.0, $cost['materials'][0]['quantity']);
        $this->assertSame(26750.0, $cost['materials'][0]['total']);
        $this->assertSame(21.0, $cost['materials'][1]['quantity']);
        $this->assertSame(33.0, $cost['materials'][2]['quantity']);
        $this->assertNull($cost['materials'][2]['unit_price']);
        $this->assertSame(29900.0, $cost['materials_total']);
        $this->assertSame(6000.0, $cost['labor_total']);
        $this->assertSame(35900.0, $cost['total']);
        $this->assertSame(359.0, $cost['unit_cost']);
        $this->assertSame(1, $cost['missing_prices']);
    }

    public function test_cost_follows_new_prices_and_flags_stale_ones(): void
    {
        $item = $this->tilingItem();
        $book = app(MaterialPriceBook::class);
        $book->record($this->grout, 20, MaterialPriceSource::Manual, ['recorded_at' => now()->subDays(60)]);
        $book->record($this->tiles, 300, MaterialPriceSource::SupplierQuote);

        $cost = app(WorkItemCosting::class)->forWorkItem($item->fresh(), 1);

        $this->assertSame(321.0, $cost['materials'][0]['total']);   // 1.07 x 300
        $this->assertSame(6.6, $cost['materials'][2]['total']);     // 0.33 x 20
        $this->assertSame(0, $cost['missing_prices']);
        $this->assertSame(1, $cost['stale_prices']);
    }

    public function test_invalid_rates_are_rejected(): void
    {
        $item = WorkItem::create(['name' => 'بند', 'unit' => MaterialUnit::SquareMeter]);

        $this->expectException(BusinessRuleException::class);
        $item->materials()->create(['material_id' => $this->tiles->id, 'quantity_per_unit' => 0]);
    }

    public function test_project_manager_builds_an_item_from_the_form(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));

        Livewire::test(CreateWorkItem::class)
            ->fillForm([
                'name' => 'سيراميك حوائط',
                'unit' => MaterialUnit::SquareMeter->value,
                'section' => \App\Enums\WorkSection::WallCladding->value,
                'trade' => CraftsmanTrade::Tiler->value,
                'labor_rate' => 70,
            ])
            ->set('data.materials', [
                ['material_id' => $this->tiles->id, 'quantity_per_unit' => 1, 'waste_percent' => 10, 'notes' => null],
                ['material_id' => $this->adhesive->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 5, 'notes' => null],
            ])
            ->assertSee('تكلفة الوحدة بأسعار النهارده')
            ->assertSee('376.50') // 275 + 31.50 + 70
            ->call('create')
            ->assertHasNoFormErrors();

        $item = WorkItem::where('name', 'سيراميك حوائط')->first();
        $this->assertCount(2, $item->materials);
        $this->assertSame(376.5, app(WorkItemCosting::class)->forWorkItem($item)['unit_cost']);
    }

    public function test_list_edit_and_calculator_render(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $item = $this->tilingItem();

        Livewire::test(ListWorkItems::class)
            ->assertCanSeeTableRecords([$item])
            ->assertSee('خامة بدون سعر')
            ->mountTableAction('calculate', $item)
            ->setTableActionData(['quantity' => 100])
            ->assertSee('35,900.00');

        Livewire::test(EditWorkItem::class, ['record' => $item->getKey()])
            ->assertOk()
            ->assertSee('ترويبة');
    }

    public function test_supervisor_can_look_up_but_not_edit_and_worker_cannot_see(): void
    {
        $item = $this->tilingItem();

        $this->actingAs($this->userWithRole('supervisor'));
        $this->get(WorkItemResource::getUrl('index'))->assertOk();
        $this->get(WorkItemResource::getUrl('edit', ['record' => $item]))->assertForbidden();

        $this->actingAs($this->userWithRole('worker'));
        $this->get(WorkItemResource::getUrl('index'))->assertForbidden();
    }

    public function test_starter_catalog_seeder_is_rerunnable(): void
    {
        $this->seed(WorkItemsCatalogSeeder::class);
        $this->seed(WorkItemsCatalogSeeder::class);

        $this->assertSame(77, WorkItem::count());
        $paint = WorkItem::where('code', 'WI-PAINT-PLASTIC')->first();
        $this->assertCount(3, $paint->materials);
        $this->assertSame(1, Material::where('code', 'MAT-PAINT')->count());
    }
}
