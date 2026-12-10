<?php

namespace Tests\Feature;

use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Enums\ProjectType;
use App\Enums\WorkSection;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectItemsRelationManager;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\SubPhaseTemplate;
use App\Models\WorkItem;
use App\Services\MaterialPriceBook;
use App\Services\ProjectItemsService;
use Database\Seeders\WorkItemsCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProjectItemsTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private Material $tiles;

    private Material $adhesive;

    private WorkItem $tiling;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = $this->makeProject(); // finishing by default
        $this->tiles = Material::create(['name' => 'سيراميك', 'unit' => MaterialUnit::SquareMeter, 'current_price' => 250]);
        $this->adhesive = Material::create(['name' => 'لاصق', 'unit' => MaterialUnit::Bag, 'current_price' => 150]);

        $this->tiling = WorkItem::create([
            'name' => 'سيراميك أرضيات',
            'unit' => MaterialUnit::SquareMeter,
            'section' => WorkSection::Flooring,
            'project_types' => ['finishing', 'renovation'],
            'labor_rate' => 60,
        ]);
        $this->tiling->materials()->create(['material_id' => $this->tiles->id, 'quantity_per_unit' => 1, 'waste_percent' => 7]);
        $this->tiling->materials()->create(['material_id' => $this->adhesive->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 5]);
    }

    private function concreteItem(): WorkItem
    {
        return WorkItem::create([
            'name' => 'خرسانة مسلحة', 'unit' => MaterialUnit::CubicMeter,
            'section' => WorkSection::Concrete, 'project_types' => ['construction'],
        ]);
    }

    public function test_adding_a_catalog_item_copies_its_materials_at_todays_prices(): void
    {
        $item = app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling, 100);

        $this->assertSame(WorkSection::Flooring, $item->section);
        $this->assertCount(2, $item->materials);
        $this->assertSame('107.000', $item->materials[0]->quantity);
        $this->assertSame('250.00', $item->materials[0]->unit_price);
        $this->assertSame('29900.00', $item->materials_total);   // 26,750 + 21 x 150
        $this->assertSame('6000.00', $item->labor_total);
        $this->assertSame('35900.00', $item->total);
    }

    public function test_changing_the_quantity_recomputes_materials_and_totals(): void
    {
        $item = app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling);
        $this->assertSame('0.00', $item->total);

        $item->update(['quantity' => 50]);

        $item->refresh();
        $this->assertSame('53.500', $item->materials[0]->quantity);
        $this->assertSame('10.500', $item->materials[1]->quantity);
        $this->assertSame('14950.00', $item->materials_total);
        $this->assertSame('17950.00', $item->total);
    }

    public function test_catalog_changes_do_not_touch_existing_project_items(): void
    {
        $item = app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling, 10);

        $this->tiling->update(['labor_rate' => 999]);
        $this->tiling->materials()->first()->update(['waste_percent' => 50]);
        app(MaterialPriceBook::class)->record($this->tiles, 400, MaterialPriceSource::SupplierQuote);

        $item->refresh();
        $this->assertSame('60.00', $item->labor_rate);
        $this->assertSame('7.00', $item->materials[0]->waste_percent);
        $this->assertSame('250.00', $item->materials[0]->unit_price);
    }

    public function test_refresh_prices_reprices_the_whole_project(): void
    {
        $item = app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling, 10);
        app(MaterialPriceBook::class)->record($this->tiles, 300, MaterialPriceSource::SupplierQuote);

        $changed = app(ProjectItemsService::class)->refreshPrices($this->project);

        $this->assertSame(1, $changed);
        $this->assertSame('300.00', $item->fresh()->materials[0]->unit_price);
        $this->assertSame('3210.00', $item->fresh()->materials[0]->total); // 10.7 x 300
    }

    public function test_materials_summary_adds_up_a_material_across_items(): void
    {
        $service = app(ProjectItemsService::class);
        $service->addFromCatalog($this->project, $this->tiling, 100);
        $wallTiling = WorkItem::create(['name' => 'سيراميك حوائط', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::WallCladding]);
        $wallTiling->materials()->create(['material_id' => $this->adhesive->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 5]);
        $service->addFromCatalog($this->project, $wallTiling, 50);

        $adhesive = $service->materialsSummary($this->project)->firstWhere('material.id', $this->adhesive->id);

        $this->assertSame(31.5, $adhesive['quantity']);  // 21 + 10.5
        $this->assertSame(4725.0, (float) $adhesive['total']);
        $this->assertCount(2, $adhesive['items']);
    }

    public function test_catalog_is_filtered_by_project_type(): void
    {
        $concrete = $this->concreteItem();
        $general = WorkItem::create(['name' => 'نظافة', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Site]);

        $finishing = WorkItem::forProjectType(ProjectType::Finishing)->pluck('id');
        $construction = WorkItem::forProjectType('construction')->pluck('id');

        $this->assertTrue($finishing->contains($this->tiling->id));
        $this->assertFalse($finishing->contains($concrete->id));
        $this->assertTrue($construction->contains($concrete->id));
        $this->assertFalse($construction->contains($this->tiling->id));
        $this->assertTrue($finishing->contains($general->id) && $construction->contains($general->id));
    }

    public function test_item_links_to_the_sub_phase_cloned_from_its_template(): void
    {
        $template = \App\Models\ProjectTemplate::create(['name' => 'قالب']);
        $phaseTemplate = $template->phases()->create(['name' => 'الأرضيات']);
        $subTemplate = SubPhaseTemplate::create(['phase_template_id' => $phaseTemplate->id, 'name' => 'تركيب السيراميك']);
        $this->tiling->update(['sub_phase_template_id' => $subTemplate->id]);

        $phase = ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'الأرضيات']);
        $sub = ProjectSubPhase::create(['project_phase_id' => $phase->id, 'name' => 'تركيب السيراميك']);

        $item = app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling->fresh());

        $this->assertSame($sub->id, $item->project_sub_phase_id);
    }

    public function test_full_catalog_seeder(): void
    {
        $this->seed(WorkItemsCatalogSeeder::class);
        $this->seed(WorkItemsCatalogSeeder::class);

        $this->assertSame(77, WorkItem::where('code', 'like', 'WI-%')->count());
        $this->assertSame(0, WorkItem::where('code', 'like', 'WI-%')->whereNull('section')->count());

        $construction = WorkItem::forProjectType('construction')->pluck('code');
        $finishing = WorkItem::forProjectType('finishing')->pluck('code');
        $this->assertContains('WI-RC-SLABS', $construction);
        $this->assertNotContains('WI-RC-SLABS', $finishing);
        $this->assertContains('WI-PAINT-PLASTIC', $finishing);
        $this->assertNotContains('WI-DEMO-WALL', $finishing);
        $this->assertContains('WI-DEMO-WALL', WorkItem::forProjectType('renovation')->pluck('code'));
    }

    public function test_project_manager_picks_items_by_section_and_types_quantities(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));
        $concrete = $this->concreteItem();

        $component = Livewire::test(ProjectItemsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('add_from_catalog')
            ->assertSee('أعمال الأرضيات')
            ->assertDontSee($concrete->name)
            ->setTableActionData(['sections' => ['flooring' => [(string) $this->tiling->id]]])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $item = $this->project->items()->first();
        $this->assertSame($this->tiling->id, $item->work_item_id);
        $this->assertCount(2, $item->materials);

        $component->call('updateTableColumnState', 'quantity', (string) $item->getKey(), '20');
        $this->assertSame('7180.00', $item->fresh()->total); // 20 x 359

        $component->mountTableAction('materials_summary')
            ->assertSee('الكمية المطلوبة')
            ->assertSee('21.4')
            ->assertSee('إجمالي تكلفة الخامات');
    }

    public function test_custom_item_with_its_own_materials(): void
    {
        $this->actingAs($this->userWithRole('project_manager'));

        Livewire::test(ProjectItemsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('create')
            ->setTableActionData([
                'name' => 'سيراميك مطبخ',
                'section' => WorkSection::WallCladding->value,
                'unit' => MaterialUnit::SquareMeter->value,
                'quantity' => 10,
                'labor_rate' => 70,
            ])
            ->set('mountedTableActionsData.0.materials', [
                ['material_id' => $this->tiles->id, 'quantity_per_unit' => 1, 'waste_percent' => 10, 'unit_price' => 260],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $item = ProjectItem::where('name', 'سيراميك مطبخ')->first();
        $this->assertSame('2860.00', $item->materials_total); // 11 x 260
        $this->assertSame('3560.00', $item->total);
    }

    public function test_supervisor_sees_items_without_money_and_cannot_change_them(): void
    {
        $supervisor = $this->userWithRole('supervisor');
        ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'مرحلة', 'supervisor_id' => $supervisor->id]);
        app(ProjectItemsService::class)->addFromCatalog($this->project, $this->tiling, 10);
        $this->actingAs($supervisor);

        Livewire::test(ProjectItemsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords($this->project->items)
            ->assertTableActionHidden('add_from_catalog')
            ->assertTableActionHidden('create')
            ->assertTableColumnHidden('total')
            ->mountTableAction('materials_summary')
            ->assertSee('الكمية المطلوبة')
            ->assertSee('10.7')
            ->assertDontSee('إجمالي تكلفة الخامات');
    }

    public function test_worker_has_no_items_tab(): void
    {
        $this->actingAs($this->userWithRole('worker'));

        $this->assertFalse(ProjectItemsRelationManager::canViewForRecord($this->project, ViewProject::class));
    }
}
