<?php

namespace Database\Seeders;

use App\Enums\CraftsmanTrade;
use App\Enums\MaterialUnit;
use App\Models\Material;
use App\Models\SubPhaseTemplate;
use App\Models\WorkItem;
use Illuminate\Database\Seeder;

/**
 * A starter catalog of common finishing work items with their materials.
 *
 * The consumption rates are typical starting values, NOT verified figures: review them with
 * the site engineer. Labor rates and material prices are left empty on purpose; enter them
 * from the materials and work items screens. Safe to run again: existing items and materials
 * (matched by code / name) are left as they are.
 */
class WorkItemsCatalogSeeder extends Seeder
{
    /**
     * name => [unit, code]
     */
    private const MATERIALS = [
        'معجون أكريلك' => [MaterialUnit::Kilogram, 'MAT-PUTTY'],
        'بطانة (سيلر) مائي' => [MaterialUnit::Liter, 'MAT-SEALER'],
        'دهان بلاستيك' => [MaterialUnit::Liter, 'MAT-PAINT'],
        'سيراميك أرضيات 60×60' => [MaterialUnit::SquareMeter, 'MAT-TILE-FLOOR'],
        'سيراميك حوائط' => [MaterialUnit::SquareMeter, 'MAT-TILE-WALL'],
        'لاصق سيراميك (شيكارة 25 كجم)' => [MaterialUnit::Bag, 'MAT-ADHESIVE'],
        'ترويبة (كجم)' => [MaterialUnit::Kilogram, 'MAT-GROUT'],
        'أسمنت (شيكارة 50 كجم)' => [MaterialUnit::Bag, 'MAT-CEMENT'],
        'رمل' => [MaterialUnit::CubicMeter, 'MAT-SAND'],
        'عزل أسمنتي مرن (كجم)' => [MaterialUnit::Kilogram, 'MAT-WPROOF'],
        'لوح جبس بورد 120×240' => [MaterialUnit::Sheet, 'MAT-GYPSUM-BOARD'],
        'قطاعات معدنية للجبس بورد' => [MaterialUnit::LinearMeter, 'MAT-GYPSUM-PROFILE'],
        'سلك نحاس 3 مم' => [MaterialUnit::LinearMeter, 'MAT-WIRE-3'],
        'خرطوم كهرباء 16 مم' => [MaterialUnit::LinearMeter, 'MAT-CONDUIT'],
        'علبة كهرباء' => [MaterialUnit::Piece, 'MAT-BOX'],
        'ماسورة بولي بروبلين 25 مم' => [MaterialUnit::LinearMeter, 'MAT-PPR-25'],
        'وصلات وأكواع بولي بروبلين' => [MaterialUnit::Piece, 'MAT-PPR-FITTING'],
    ];

    /**
     * code => [name, unit, trade, template keyword, [material code => [rate per unit, waste %]]]
     */
    private const ITEMS = [
        'WI-PAINT-PLASTIC' => ['دهان بلاستيك: 3 سكاكين معجون + بطانة + وشين دهان', MaterialUnit::SquareMeter, CraftsmanTrade::Painter, 'الدهان', [
            'MAT-PUTTY' => [0.6, 5], 'MAT-SEALER' => [0.1, 5], 'MAT-PAINT' => [0.2, 5],
        ]],
        'WI-TILE-FLOOR' => ['سيراميك أرضيات 60×60 شامل اللاصق والترويب', MaterialUnit::SquareMeter, CraftsmanTrade::Tiler, null, [
            'MAT-TILE-FLOOR' => [1, 7], 'MAT-ADHESIVE' => [0.2, 5], 'MAT-GROUT' => [0.3, 10],
        ]],
        'WI-TILE-WALL' => ['سيراميك حوائط حمامات ومطابخ شامل اللاصق والترويب', MaterialUnit::SquareMeter, CraftsmanTrade::Tiler, null, [
            'MAT-TILE-WALL' => [1, 10], 'MAT-ADHESIVE' => [0.2, 5], 'MAT-GROUT' => [0.3, 10],
        ]],
        'WI-PLASTER' => ['محارة حوائط بسمك 2 سم على بؤج وأوتار', MaterialUnit::SquareMeter, CraftsmanTrade::Plasterer, 'المحارة', [
            'MAT-CEMENT' => [0.16, 5], 'MAT-SAND' => [0.025, 10],
        ]],
        'WI-WPROOF' => ['عزل أرضيات حمامات ومطابخ بالعزل الأسمنتي المرن', MaterialUnit::SquareMeter, CraftsmanTrade::Insulation, 'عزل', [
            'MAT-WPROOF' => [3, 5],
        ]],
        'WI-GYPSUM-CEILING' => ['أسقف جبس بورد مستوية شامل القطاعات', MaterialUnit::SquareMeter, CraftsmanTrade::Gypsum, 'الجبس بورد', [
            'MAT-GYPSUM-BOARD' => [0.35, 10], 'MAT-GYPSUM-PROFILE' => [3.5, 5],
        ]],
        'WI-ELEC-POINT' => ['تأسيس نقطة كهرباء (خرطوم + سلك + علبة)', MaterialUnit::Piece, CraftsmanTrade::Electrician, 'الكهرباء', [
            'MAT-WIRE-3' => [12, 5], 'MAT-CONDUIT' => [6, 5], 'MAT-BOX' => [1, 0],
        ]],
        'WI-PLUMB-POINT' => ['تأسيس نقطة سباكة تغذية بولي بروبلين', MaterialUnit::Piece, CraftsmanTrade::Plumber, 'التغذية', [
            'MAT-PPR-25' => [4, 5], 'MAT-PPR-FITTING' => [3, 0],
        ]],
    ];

    public function run(): void
    {
        $materials = [];

        foreach (self::MATERIALS as $name => [$unit, $code]) {
            $materials[$code] = Material::withTrashed()->where('code', $code)->first()
                ?? Material::create(['name' => $name, 'code' => $code, 'unit' => $unit]);
        }

        foreach (self::ITEMS as $code => [$name, $unit, $trade, $templateKeyword, $lines]) {
            if (WorkItem::withTrashed()->where('code', $code)->exists()) {
                continue;
            }

            $workItem = WorkItem::create([
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'trade' => $trade,
                'labor_rate' => 0,
                'sub_phase_template_id' => $templateKeyword
                    ? SubPhaseTemplate::where('name', 'like', "%{$templateKeyword}%")->value('id')
                    : null,
                'description' => 'معدلات الاستهلاك تقديرية كبداية، راجعها مع مهندس الموقع وحدّث المصنعية.',
            ]);

            $order = 1;
            foreach ($lines as $materialCode => [$rate, $waste]) {
                $workItem->materials()->create([
                    'material_id' => $materials[$materialCode]->id,
                    'quantity_per_unit' => $rate,
                    'waste_percent' => $waste,
                    'sort_order' => $order++,
                ]);
            }
        }
    }
}
