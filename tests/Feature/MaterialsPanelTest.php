<?php

namespace Tests\Feature;

use App\Enums\CraftsmanRateType;
use App\Enums\CraftsmanTrade;
use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Filament\Resources\CraftsmanResource;
use App\Filament\Resources\MaterialResource;
use App\Filament\Resources\MaterialResource\Pages\EditMaterial;
use App\Filament\Resources\MaterialResource\Pages\ListMaterials;
use App\Filament\Resources\MaterialResource\RelationManagers\PricesRelationManager;
use App\Filament\Resources\SupplierResource;
use App\Models\Craftsman;
use App\Models\Material;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class MaterialsPanelTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private function material(): Material
    {
        return Material::create(['name' => 'دهان جوتن', 'unit' => MaterialUnit::Gallon, 'current_price' => 900]);
    }

    public function test_project_manager_manages_materials_suppliers_and_craftsmen(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $material = $this->material();
        $supplier = Supplier::create(['name' => 'مورد']);
        $craftsman = Craftsman::create(['name' => 'عم سيد', 'trade' => CraftsmanTrade::Painter, 'rate_type' => CraftsmanRateType::PerUnit, 'default_rate' => 45]);

        foreach ([
            MaterialResource::getUrl('index'), MaterialResource::getUrl('create'), MaterialResource::getUrl('edit', ['record' => $material]),
            SupplierResource::getUrl('index'), SupplierResource::getUrl('create'), SupplierResource::getUrl('edit', ['record' => $supplier]),
            CraftsmanResource::getUrl('index'), CraftsmanResource::getUrl('create'), CraftsmanResource::getUrl('edit', ['record' => $craftsman]),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_supervisor_can_view_but_not_change_prices(): void
    {
        $material = $this->material();
        $this->actingAs($this->userWithRole('supervisor'));

        $this->get(MaterialResource::getUrl('index'))->assertOk();
        $this->get(MaterialResource::getUrl('create'))->assertForbidden();
        $this->get(SupplierResource::getUrl('create'))->assertForbidden();
        $this->get(CraftsmanResource::getUrl('create'))->assertForbidden();

        Livewire::test(ListMaterials::class)
            ->assertTableActionHidden('record_price', $material);
    }

    public function test_worker_cannot_see_the_price_book(): void
    {
        $this->actingAs($this->userWithRole('worker'));

        $this->get(MaterialResource::getUrl('index'))->assertForbidden();
        $this->get(SupplierResource::getUrl('index'))->assertForbidden();
        $this->get(CraftsmanResource::getUrl('index'))->assertForbidden();
    }

    public function test_inline_price_edit_records_a_manual_price(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $material = $this->material();

        Livewire::test(ListMaterials::class)
            ->call('updateTableColumnState', 'current_price', (string) $material->getKey(), '950');

        $material->refresh();
        $this->assertSame('950.00', $material->current_price);
        $this->assertSame(2, $material->prices()->count());
        $this->assertSame(MaterialPriceSource::Manual, $material->current_price_source);
    }

    public function test_record_price_action_from_the_table(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $material = $this->material();
        $supplier = Supplier::create(['name' => 'دهانات النور']);

        Livewire::test(ListMaterials::class)
            ->callTableAction('record_price', $material, [
                'unit_price' => 980,
                'source' => MaterialPriceSource::SupplierQuote->value,
                'supplier_id' => $supplier->id,
                'recorded_at' => now()->toDateTimeString(),
            ])
            ->assertHasNoTableActionErrors();

        $material->refresh();
        $this->assertSame('980.00', $material->current_price);
        $this->assertSame('دهانات النور', $material->prices()->latest('id')->first()->supplier_name);
    }

    public function test_edit_page_shows_price_comparison_and_history(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $material = $this->material();

        Livewire::test(EditMaterial::class, ['record' => $material->getKey()])
            ->assertSee('مقارنة الأسعار')
            ->assertSee('آخر سعر فاتورة')
            ->callAction('record_price', [
                'unit_price' => 1000,
                'source' => MaterialPriceSource::MarketSurvey->value,
                'recorded_at' => now()->toDateTimeString(),
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('1000.00', $material->fresh()->current_price);

        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $material, 'pageClass' => EditMaterial::class])
            ->assertCanSeeTableRecords($material->prices);
    }

    public function test_craftsman_can_be_created_from_the_form(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));

        Livewire::test(CraftsmanResource\Pages\CreateCraftsman::class)
            ->fillForm([
                'name' => 'أسطى محمود',
                'trade' => CraftsmanTrade::Tiler->value,
                'rate_type' => CraftsmanRateType::PerUnit->value,
                'default_rate' => 60,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('craftsmen', ['name' => 'أسطى محمود', 'trade' => 'tiler', 'default_rate' => 60]);
    }
}
