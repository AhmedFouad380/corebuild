<?php

namespace Tests\Feature;

use App\Enums\MaterialUnit;
use App\Enums\TakeoffBasis;
use App\Enums\TakeoffOpeningKind;
use App\Enums\TakeoffSpaceType;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\TakeoffSpacesRelationManager;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectPhase;
use App\Models\TakeoffSpace;
use App\Models\WorkItem;
use App\Services\ProjectItemsService;
use App\Services\TakeoffService;
use App\Support\TakeoffCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class TakeoffTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private WorkItem $floorTile;

    private WorkItem $wallTile;

    private WorkItem $paint;

    private WorkItem $skirting;

    private WorkItem $door;

    private WorkItem $points;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->project = $this->makeProject();

        $tile = Material::create(['name' => 'سيراميك', 'unit' => MaterialUnit::SquareMeter, 'current_price' => 200]);

        $this->floorTile = WorkItem::create(['code' => 'WI-TILE-FLOOR', 'name' => 'سيراميك أرضيات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Flooring, 'labor_rate' => 50]);
        $this->floorTile->materials()->create(['material_id' => $tile->id, 'quantity_per_unit' => 1, 'waste_percent' => 10]);
        $this->wallTile = WorkItem::create(['code' => 'WI-TILE-WALL', 'name' => 'سيراميك حوائط', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::WallCladding]);
        $this->paint = WorkItem::create(['code' => 'WI-PAINT-PLASTIC', 'name' => 'دهان بلاستيك', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting]);
        $this->skirting = WorkItem::create(['code' => 'WI-SKIRTING', 'name' => 'وزرة', 'unit' => MaterialUnit::LinearMeter, 'section' => WorkSection::Flooring]);
        $this->door = WorkItem::create(['code' => 'WI-INT-DOOR', 'name' => 'باب خشب', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Carpentry]);
        $this->points = WorkItem::create(['code' => 'WI-ELEC-POINT', 'name' => 'نقطة كهرباء', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Electrical]);
    }

    /** 4 × 3.5 × 3 room, a 0.9 × 2.1 door and a 1.5 × 1.2 window at 0.9. */
    private function bedroom(int $count = 1): TakeoffSpace
    {
        $space = $this->project->takeoffSpaces()->create([
            'name' => 'نوم', 'type' => TakeoffSpaceType::Bedroom, 'count' => $count,
            'length' => 4, 'width' => 3.5, 'height' => 3,
        ]);
        $space->openings()->create(['code' => 'D1', 'kind' => TakeoffOpeningKind::Door, 'width' => 0.9, 'height' => 2.1, 'work_item_id' => $this->door->id]);
        $space->openings()->create(['code' => 'W1', 'kind' => TakeoffOpeningKind::Window, 'width' => 1.5, 'height' => 1.2, 'sill_height' => 0.9]);

        return $space;
    }

    public function test_calculator_measures_floor_walls_bands_and_skirting(): void
    {
        $space = ['length' => 4, 'width' => 3.5, 'height' => 3, 'count' => 1];
        $openings = [
            ['kind' => 'door', 'width' => 0.9, 'height' => 2.1, 'sill_height' => 0, 'total' => 1],
            ['kind' => 'window', 'width' => 1.5, 'height' => 1.2, 'sill_height' => 0.9, 'total' => 1],
        ];

        $this->assertSame(14.0, TakeoffCalculator::lineQuantity($space, ['basis' => TakeoffBasis::FloorArea], $openings));
        $this->assertSame(15.0, TakeoffCalculator::lineQuantity($space, ['basis' => TakeoffBasis::Perimeter], $openings));
        // 15 × 3 − 0.9 × 2.1 − 1.5 × 1.2
        $this->assertSame(41.31, TakeoffCalculator::lineQuantity($space, ['basis' => TakeoffBasis::WallArea], $openings));
        // band 0 → 1.2: 18 − 0.9 × 1.2 − 1.5 × 0.3
        $this->assertSame(16.47, TakeoffCalculator::lineQuantity($space, ['basis' => 'wall_area', 'to_height' => 1.2], $openings));
        // band 1.2 → ceiling: 27 − 0.9 × 0.9 − 1.5 × 0.9
        $this->assertSame(24.84, TakeoffCalculator::lineQuantity($space, ['basis' => 'wall_area', 'from_height' => 1.2], $openings));
        $this->assertSame(14.1, TakeoffCalculator::lineQuantity($space, ['basis' => TakeoffBasis::PerimeterNet], $openings));
        $this->assertSame(6.0, TakeoffCalculator::lineQuantity(['count' => 2], ['basis' => TakeoffBasis::Fixed, 'quantity' => 3]));
        // irregular space: area and perimeter typed in
        $this->assertSame(20.0, TakeoffCalculator::lineQuantity(['length' => 4, 'width' => 3, 'area' => 20], ['basis' => 'ceiling_area']));
    }

    public function test_service_sums_spaces_with_repeats_and_shared_doors(): void
    {
        $bedrooms = $this->bedroom(count: 2);
        $bedrooms->items()->create(['work_item_id' => $this->floorTile->id, 'basis' => TakeoffBasis::FloorArea]);
        $bedrooms->items()->create(['work_item_id' => $this->paint->id, 'basis' => TakeoffBasis::WallArea]);
        $bedrooms->items()->create(['work_item_id' => $this->points->id, 'basis' => TakeoffBasis::Fixed, 'quantity' => 4]);

        $hall = $this->project->takeoffSpaces()->create(['name' => 'طرقة', 'type' => TakeoffSpaceType::Corridor, 'length' => 5, 'width' => 1.2, 'height' => 3]);
        $hall->items()->create(['work_item_id' => $this->paint->id, 'basis' => TakeoffBasis::WallArea]);
        $hall->items()->create(['work_item_id' => $this->skirting->id, 'basis' => TakeoffBasis::PerimeterNet]);
        // the bedrooms' doors open on the corridor
        $bedrooms->openings()->first()->update(['other_space_id' => $hall->id]);

        $rows = app(TakeoffService::class)->compute($this->project);

        $this->assertSame(28.0, $rows[$this->floorTile->id]['quantity']);   // 14 × 2
        $this->assertSame(8.0, $rows[$this->points->id]['quantity']);       // 4 × 2
        $this->assertSame(2.0, $rows[$this->door->id]['quantity']);         // 1 door × 2 rooms
        // bedrooms 41.31 × 2 + corridor (12.4 × 3 − 2 doors × 1.89 = 33.42)
        $this->assertSame(116.04, $rows[$this->paint->id]['quantity']);
        $this->assertSame(10.6, $rows[$this->skirting->id]['quantity']);    // 12.4 − 2 × 0.9
        $this->assertCount(2, $rows[$this->paint->id]['lines']);
        $this->assertSame('نوم ×2', $rows[$this->paint->id]['lines'][0]['label']);
    }

    public function test_apply_adds_new_items_updates_changed_ones_and_skips_duplicates(): void
    {
        $bedroom = $this->bedroom();
        $bedroom->items()->create(['work_item_id' => $this->floorTile->id, 'basis' => TakeoffBasis::FloorArea]);
        $bedroom->items()->create(['work_item_id' => $this->paint->id, 'basis' => TakeoffBasis::WallArea]);
        $bedroom->items()->create(['work_item_id' => $this->skirting->id, 'basis' => TakeoffBasis::PerimeterNet]);

        $items = app(ProjectItemsService::class);
        $items->addFromCatalog($this->project, $this->paint, 10);
        $items->addFromCatalog($this->project, $this->skirting, 5);
        $items->addFromCatalog($this->project, $this->skirting, 5);   // split by hand: ambiguous

        $service = app(TakeoffService::class);
        $comparison = $service->comparison($this->project);
        $this->assertSame('new', $comparison[$this->floorTile->id]['status']);
        $this->assertSame('changed', $comparison[$this->paint->id]['status']);
        $this->assertSame('ambiguous', $comparison[$this->skirting->id]['status']);

        $result = $service->apply($this->project, [$this->floorTile->id, $this->paint->id, $this->skirting->id, $this->door->id]);

        $this->assertSame(['added' => 2, 'updated' => 1, 'skipped' => ['وزرة']], $result);

        $floor = ProjectItem::where('work_item_id', $this->floorTile->id)->first();
        $this->assertSame('14.000', $floor->quantity);
        $this->assertSame('نوم', $floor->notes);
        $this->assertSame('15.400', $floor->materials()->first()->quantity);   // 14 × 1.1 waste
        $this->assertSame('41.310', ProjectItem::where('work_item_id', $this->paint->id)->value('quantity'));
        $this->assertSame('1.000', ProjectItem::where('work_item_id', $this->door->id)->value('quantity'));
        $this->assertSame(2, ProjectItem::where('work_item_id', $this->skirting->id)->where('quantity', 5)->count());

        $this->assertSame('same', $service->comparison($this->project)[$this->floorTile->id]['status']);
    }

    public function test_presets_follow_the_space_type_and_skip_missing_codes(): void
    {
        $rows = app(TakeoffService::class)->presetRows(TakeoffSpaceType::Bathroom, $this->project);

        // only the bathroom presets that exist in this catalog
        $this->assertSame([$this->floorTile->id, $this->wallTile->id, $this->points->id], array_column($rows, 'work_item_id'));
        $this->assertSame('fixed', $rows[2]['basis']);
        $this->assertSame(2, $rows[2]['quantity']);
    }

    public function test_engineer_fills_the_form_and_updates_project_items(): void
    {
        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('create')
            ->setTableActionData(['type' => TakeoffSpaceType::Bathroom->value])
            ->assertTableActionDataSet(fn (array $data) => count($data['items']) === 3)
            ->setTableActionData([
                'name' => 'حمام ماستر',
                'count' => 1,
                'length' => 2.5,
                'width' => 2,
                'height' => 3,
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $space = TakeoffSpace::where('name', 'حمام ماستر')->firstOrFail();
        $this->assertSame('manual', $space->source);
        $this->assertCount(3, $space->items);

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$space])
            ->assertSee('إجمالي المساحة: 5 م²')
            ->mountTableAction('quantities')
            ->assertSee('كمية الحصر')
            ->assertSee('جديد')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame('5.000', ProjectItem::where('work_item_id', $this->floorTile->id)->value('quantity'));
        $this->assertSame('27.000', ProjectItem::where('work_item_id', $this->wallTile->id)->value('quantity'));   // 9 × 3
        $this->assertSame('2.000', ProjectItem::where('work_item_id', $this->points->id)->value('quantity'));
    }

    public function test_duplicate_copies_finishes_and_openings(): void
    {
        $bedroom = $this->bedroom();
        $bedroom->items()->create(['work_item_id' => $this->paint->id, 'basis' => TakeoffBasis::WallArea]);

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('duplicate', $bedroom, ['name' => 'نوم 2'])
            ->assertHasNoTableActionErrors();

        $copy = TakeoffSpace::where('name', 'نوم 2')->firstOrFail();
        $this->assertCount(1, $copy->items);
        $this->assertCount(2, $copy->openings);
        $this->assertSame(82.62, app(TakeoffService::class)->compute($this->project)[$this->paint->id]['quantity']);
    }

    public function test_supervisor_sees_the_takeoff_but_cannot_change_it(): void
    {
        $supervisor = $this->userWithRole('supervisor');
        ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'مرحلة', 'supervisor_id' => $supervisor->id]);
        $space = $this->bedroom();
        $this->actingAs($supervisor);

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$space])
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $space)
            ->assertTableActionHidden('duplicate', $space)
            ->assertTableActionVisible('quantities');

        $this->assertTrue(TakeoffSpacesRelationManager::canViewForRecord($this->project, ViewProject::class));
    }

    public function test_general_lines_without_dimensions_render_and_count(): void
    {
        $general = $this->project->takeoffSpaces()->create(['name' => 'بنود عامة', 'type' => TakeoffSpaceType::General]);
        $general->items()->create(['work_item_id' => $this->points->id, 'basis' => TakeoffBasis::Fixed, 'quantity' => 3]);
        $general->items()->create(['work_item_id' => $this->paint->id, 'basis' => TakeoffBasis::WallArea]);

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$general])
            ->mountTableAction('edit', $general)
            ->assertHasNoTableActionErrors();

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('quantities')
            ->assertSee('نقطة كهرباء');

        $rows = app(TakeoffService::class)->compute($this->project);
        $this->assertSame(3.0, $rows[$this->points->id]['quantity']);
        $this->assertFalse($rows->has($this->paint->id));
    }

    public function test_guards_reject_bad_input(): void
    {
        $other = $this->makeProject();
        $foreign = $other->takeoffSpaces()->create(['name' => 'أوضة مشروع تاني', 'type' => TakeoffSpaceType::Other]);
        $space = $this->bedroom();

        $this->expectException(BusinessRuleException::class);
        $space->openings()->create(['kind' => TakeoffOpeningKind::Door, 'width' => 0.9, 'height' => 2.1, 'other_space_id' => $foreign->id]);
    }

    public function test_wall_band_must_go_up(): void
    {
        $space = $this->bedroom();

        $this->expectException(BusinessRuleException::class);
        $space->items()->create(['work_item_id' => $this->wallTile->id, 'basis' => TakeoffBasis::WallArea, 'from_height' => 2, 'to_height' => 1]);
    }
}
