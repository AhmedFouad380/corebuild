<?php

namespace Database\Seeders;

use App\Enums\CraftsmanTrade as T;
use App\Enums\MaterialUnit as U;
use App\Enums\ProjectType;
use App\Enums\WorkSection as S;
use App\Models\Material;
use App\Models\SubPhaseTemplate;
use App\Models\WorkItem;
use Illuminate\Database\Seeder;

/**
 * A starter catalog of contracting work items, by BOQ section and project type, with the
 * materials each one consumes.
 *
 * The consumption rates and waste are typical starting values, NOT verified figures: review
 * them with the site engineer. Labor rates and material prices are left empty on purpose.
 *
 * Safe to run again: existing materials and items (matched by code) are not changed, except
 * that an existing item with no section / project types gets them filled in.
 */
class WorkItemsCatalogSeeder extends Seeder
{
    private const TYPES = [
        'F' => ProjectType::Finishing,
        'C' => ProjectType::Construction,
        'R' => ProjectType::Renovation,
        'M' => ProjectType::Commercial,
    ];

    /**
     * code => [name, unit]
     */
    private static function materials(): array
    {
        return [
            // دهانات
            'MAT-PUTTY' => ['معجون أكريلك', U::Kilogram],
            'MAT-SEALER' => ['بطانة (سيلر) مائي', U::Liter],
            'MAT-PAINT' => ['دهان بلاستيك', U::Liter],
            'MAT-OIL-PAINT' => ['دهان زيت (لاكيه)', U::Liter],
            'MAT-EXT-SEALER' => ['بطانة واجهات', U::Liter],
            'MAT-EXT-PAINT' => ['دهان واجهات (جرافيت / بروفايل)', U::Kilogram],
            'MAT-PRIMER-METAL' => ['سلاقون (برايمر حديد)', U::Liter],
            'MAT-WALLPAPER' => ['ورق حائط (لفة 5 م²)', U::Roll],
            'MAT-WALLPAPER-GLUE' => ['غراء ورق حائط', U::Kilogram],
            // أرضيات وتكسيات
            'MAT-TILE-FLOOR' => ['سيراميك أرضيات 60×60', U::SquareMeter],
            'MAT-TILE-WALL' => ['سيراميك حوائط', U::SquareMeter],
            'MAT-PORCELAIN' => ['بورسلين 60×120', U::SquareMeter],
            'MAT-SKIRTING' => ['وزرة سيراميك / بورسلين', U::LinearMeter],
            'MAT-ADHESIVE' => ['لاصق سيراميك (شيكارة 25 كجم)', U::Bag],
            'MAT-GROUT' => ['ترويبة (كجم)', U::Kilogram],
            'MAT-MARBLE' => ['رخام', U::SquareMeter],
            'MAT-GRANITE-TOP' => ['رخامة جرانيت مطبخ', U::LinearMeter],
            'MAT-HDF' => ['باركيه HDF', U::SquareMeter],
            'MAT-UNDERLAY' => ['فوم تحت الباركيه', U::SquareMeter],
            'MAT-EPOXY' => ['إيبوكسي أرضيات', U::Kilogram],
            'MAT-EPOXY-PRIMER' => ['برايمر إيبوكسي', U::Liter],
            'MAT-INTERLOCK' => ['انترلوك', U::SquareMeter],
            'MAT-STONE' => ['حجر هاشمي للواجهات', U::SquareMeter],
            // خرسانة ومباني
            'MAT-CEMENT' => ['أسمنت (شيكارة 50 كجم)', U::Bag],
            'MAT-SAND' => ['رمل', U::CubicMeter],
            'MAT-GRAVEL' => ['زلط / سن', U::CubicMeter],
            'MAT-REBAR' => ['حديد تسليح', U::Ton],
            'MAT-TIE-WIRE' => ['سلك رباط', U::Kilogram],
            'MAT-FORMWORK' => ['إيجار شدة معدنية (م² سطح)', U::SquareMeter],
            'MAT-BRICK' => ['طوب أحمر مفرغ 25×12×6', U::Piece],
            'MAT-BLOCK' => ['بلوك أسمنتي 20×20×40', U::Piece],
            // عزل
            'MAT-WPROOF' => ['عزل أسمنتي مرن (كجم)', U::Kilogram],
            'MAT-MEMBRANE' => ['رولات عزل بيتومين (لفة 10 م²)', U::Roll],
            'MAT-BITUMEN-PRIMER' => ['برايمر بيتوميني', U::Liter],
            'MAT-BITUMEN-PAINT' => ['دهان بيتومين', U::Liter],
            'MAT-FOAM' => ['ألواح فوم عزل حراري', U::SquareMeter],
            // جبس
            'MAT-GYPSUM-BOARD' => ['لوح جبس بورد 120×240', U::Sheet],
            'MAT-GYPSUM-PROFILE' => ['قطاعات معدنية للجبس بورد', U::LinearMeter],
            'MAT-CORNICE' => ['كرانيش جبس', U::LinearMeter],
            'MAT-GYPSUM-POWDER' => ['جبس بودرة', U::Kilogram],
            'MAT-CEILING-TILE' => ['بلاطات أسقف معلقة 60×60', U::Piece],
            'MAT-T-BAR' => ['قطاعات T-Bar للأسقف المعلقة', U::LinearMeter],
            // كهرباء
            'MAT-WIRE-2' => ['سلك نحاس 2 مم', U::LinearMeter],
            'MAT-WIRE-3' => ['سلك نحاس 3 مم', U::LinearMeter],
            'MAT-WIRE-6' => ['سلك نحاس 6 مم', U::LinearMeter],
            'MAT-CABLE-10' => ['كابل رئيسي 10 مم', U::LinearMeter],
            'MAT-DATA-CABLE' => ['كابل داتا / تليفون', U::LinearMeter],
            'MAT-CONDUIT' => ['خرطوم كهرباء 16 مم', U::LinearMeter],
            'MAT-BOX' => ['علبة كهرباء', U::Piece],
            'MAT-PANEL' => ['لوحة توزيع', U::Piece],
            'MAT-BREAKER' => ['قاطع (بريكر)', U::Piece],
            'MAT-SWITCH' => ['وش مفتاح / بريزة', U::Piece],
            'MAT-FIRE-CABLE' => ['كابل إنذار حريق', U::LinearMeter],
            'MAT-SMOKE-DETECTOR' => ['كاشف دخان', U::Piece],
            // سباكة وإطفاء
            'MAT-PPR-25' => ['ماسورة بولي بروبلين 25 مم', U::LinearMeter],
            'MAT-PPR-FITTING' => ['وصلات وأكواع بولي بروبلين', U::Piece],
            'MAT-PVC-4' => ['ماسورة صرف PVC 4 بوصة', U::LinearMeter],
            'MAT-PVC-2' => ['ماسورة صرف PVC 2 بوصة', U::LinearMeter],
            'MAT-PVC-FITTING' => ['وصلات صرف PVC', U::Piece],
            'MAT-FLOOR-DRAIN' => ['صفاية أرضية', U::Piece],
            'MAT-VALVE' => ['محبس', U::Piece],
            'MAT-SANITARY-SET' => ['طقم صحي (حوض + قاعدة)', U::Set],
            'MAT-MIXER' => ['خلاط', U::Piece],
            'MAT-WATER-TANK' => ['خزان مياه', U::Piece],
            'MAT-PUMP' => ['طلمبة مياه', U::Piece],
            'MAT-STEEL-PIPE' => ['ماسورة حديد مجلفن 1 بوصة', U::LinearMeter],
            'MAT-SPRINKLER' => ['رشاش حريق', U::Piece],
            'MAT-EXTINGUISHER' => ['طفاية حريق', U::Piece],
            // تكييف
            'MAT-COPPER-PIPE' => ['مواسير نحاس تكييف', U::LinearMeter],
            'MAT-PIPE-INSULATION' => ['عازل مواسير تكييف', U::LinearMeter],
            'MAT-DRAIN-HOSE' => ['خرطوم صرف تكييف', U::LinearMeter],
            'MAT-GALV-SHEET' => ['صاج مجلفن', U::SquareMeter],
            'MAT-DUCT-INSULATION' => ['عزل مجاري هواء', U::SquareMeter],
            // نجارة وألوميتال وحدادة (بالتوريد شامل التصنيع)
            'MAT-INT-DOOR' => ['باب خشب داخلي (حلق + ضلفة)', U::Piece],
            'MAT-DOOR-ACCESSORY' => ['طقم إكسسوار باب (كالون + مقابض + مفصلات)', U::Set],
            'MAT-SECURITY-DOOR' => ['باب مصفح', U::Piece],
            'MAT-KITCHEN' => ['مطبخ خشب (بالمتر الطولي)', U::LinearMeter],
            'MAT-WARDROBE' => ['دولاب حائط (بالمتر المربع)', U::SquareMeter],
            'MAT-ALU-WINDOW' => ['شباك ألوميتال شامل الزجاج', U::SquareMeter],
            'MAT-GLASS-FACADE' => ['واجهة زجاج (كرتن وول)', U::SquareMeter],
            'MAT-SHOWER' => ['كابينة شاور زجاج', U::Piece],
            'MAT-RAILING' => ['درابزين', U::LinearMeter],
            'MAT-STEEL-DOOR' => ['باب / شباك حديد', U::SquareMeter],
            'MAT-WINDOW-GUARD' => ['حماية شبابيك كريتال', U::SquareMeter],
        ];
    }

    /**
     * code => [name, unit, section, trade, types, template keyword, [material code => [rate per unit, waste %]]]
     */
    private static function items(): array
    {
        return [
            // أعمال الهدم والإزالة
            'WI-DEMO-WALL' => ['هدم حوائط مباني نصف طوبة', U::SquareMeter, S::Demolition, T::Laborer, 'RM', null, []],
            'WI-DEMO-FLOOR' => ['تكسير بلاط وسيراميك أرضيات قديم', U::SquareMeter, S::Demolition, T::Laborer, 'RM', null, []],
            'WI-DEMO-WALL-TILE' => ['تكسير سيراميك حوائط قديم', U::SquareMeter, S::Demolition, T::Laborer, 'RM', null, []],
            'WI-DEMO-PAINT' => ['كشط دهانات قديمة حتى المحارة', U::SquareMeter, S::Demolition, T::Painter, 'RM', null, []],
            'WI-DEMO-FIXTURES' => ['فك أجهزة صحية وأبواب وشبابيك قديمة', U::Lump, S::Demolition, T::Laborer, 'RM', null, []],

            // أعمال الحفر والردم
            'WI-EXCAVATION' => ['حفر لمنسوب التأسيس', U::CubicMeter, S::Earthworks, T::Laborer, 'C', null, []],
            'WI-BACKFILL-SAND' => ['ردم بالرمل على طبقات مع الدمك والرش', U::CubicMeter, S::Earthworks, T::Laborer, 'C', null, [
                'MAT-SAND' => [1.2, 0],
            ]],
            'WI-SOIL-REPLACEMENT' => ['إحلال تربة بالسن والرمل', U::CubicMeter, S::Earthworks, T::Laborer, 'C', null, [
                'MAT-GRAVEL' => [0.8, 5], 'MAT-SAND' => [0.4, 5],
            ]],

            // أعمال الخرسانة
            'WI-PLAIN-CONCRETE' => ['خرسانة عادية (نظافة) أسفل القواعد', U::CubicMeter, S::Concrete, T::Mason, 'C', null, [
                'MAT-CEMENT' => [5, 3], 'MAT-SAND' => [0.4, 5], 'MAT-GRAVEL' => [0.8, 5],
            ]],
            'WI-RC-FOOTINGS' => ['خرسانة مسلحة للقواعد والسملات', U::CubicMeter, S::Concrete, T::Mason, 'C', null, [
                'MAT-CEMENT' => [7, 3], 'MAT-SAND' => [0.4, 5], 'MAT-GRAVEL' => [0.8, 5], 'MAT-REBAR' => [0.1, 5], 'MAT-TIE-WIRE' => [1, 0],
            ]],
            'WI-RC-COLUMNS' => ['خرسانة مسلحة للأعمدة', U::CubicMeter, S::Concrete, T::Mason, 'CR', null, [
                'MAT-CEMENT' => [7, 3], 'MAT-SAND' => [0.4, 5], 'MAT-GRAVEL' => [0.8, 5], 'MAT-REBAR' => [0.15, 5], 'MAT-TIE-WIRE' => [1.5, 0],
            ]],
            'WI-RC-SLABS' => ['خرسانة مسلحة للأسقف والكمرات', U::CubicMeter, S::Concrete, T::Mason, 'CR', null, [
                'MAT-CEMENT' => [7, 3], 'MAT-SAND' => [0.4, 5], 'MAT-GRAVEL' => [0.8, 5], 'MAT-REBAR' => [0.11, 5], 'MAT-TIE-WIRE' => [1, 0],
            ]],
            'WI-RC-STAIRS' => ['خرسانة مسلحة للسلالم', U::CubicMeter, S::Concrete, T::Mason, 'C', null, [
                'MAT-CEMENT' => [7, 3], 'MAT-SAND' => [0.4, 5], 'MAT-GRAVEL' => [0.8, 5], 'MAT-REBAR' => [0.12, 5], 'MAT-TIE-WIRE' => [1, 0],
            ]],
            'WI-FORMWORK' => ['شدات وسقالات للأسقف (إيجار)', U::SquareMeter, S::Concrete, T::Carpenter, 'C', null, [
                'MAT-FORMWORK' => [1, 0],
            ]],

            // أعمال المباني
            'WI-BRICK-12' => ['مباني طوب أحمر مفرغ سمك 12 سم', U::SquareMeter, S::Masonry, T::Mason, 'FCRM', null, [
                'MAT-BRICK' => [62, 5], 'MAT-CEMENT' => [0.125, 5], 'MAT-SAND' => [0.025, 10],
            ]],
            'WI-BRICK-25' => ['مباني طوب أحمر مفرغ سمك 25 سم', U::SquareMeter, S::Masonry, T::Mason, 'C', null, [
                'MAT-BRICK' => [125, 5], 'MAT-CEMENT' => [0.3, 5], 'MAT-SAND' => [0.06, 10],
            ]],
            'WI-BLOCK-20' => ['مباني بلوك أسمنتي سمك 20 سم', U::SquareMeter, S::Masonry, T::Mason, 'CM', null, [
                'MAT-BLOCK' => [12.5, 5], 'MAT-CEMENT' => [0.1, 5], 'MAT-SAND' => [0.015, 10],
            ]],

            // أعمال العزل
            'WI-WPROOF' => ['عزل أرضيات حمامات ومطابخ بالعزل الأسمنتي المرن', U::SquareMeter, S::Insulation, T::Insulation, 'FCRM', 'عزل', [
                'MAT-WPROOF' => [3, 5],
            ]],
            'WI-ROOF-MEMBRANE' => ['عزل أسطح بالرولات البيتومينية طبقتين', U::SquareMeter, S::Insulation, T::Insulation, 'CRM', null, [
                'MAT-MEMBRANE' => [0.2, 15], 'MAT-BITUMEN-PRIMER' => [0.3, 5],
            ]],
            'WI-ROOF-THERMAL' => ['عزل حراري للأسطح بألواح الفوم', U::SquareMeter, S::Insulation, T::Insulation, 'CM', null, [
                'MAT-FOAM' => [1, 5],
            ]],
            'WI-FOUNDATION-WPROOF' => ['عزل الأساسات والحوائط تحت الأرض بالبيتومين', U::SquareMeter, S::Insulation, T::Insulation, 'C', null, [
                'MAT-BITUMEN-PAINT' => [1, 10],
            ]],

            // أعمال السباكة والصحي
            'WI-PLUMB-POINT' => ['تأسيس نقطة سباكة تغذية بولي بروبلين', U::Piece, S::Plumbing, T::Plumber, 'FCRM', 'التغذية', [
                'MAT-PPR-25' => [4, 5], 'MAT-PPR-FITTING' => [3, 0],
            ]],
            'WI-DRAIN-POINT' => ['تأسيس نقطة صرف PVC', U::Piece, S::Plumbing, T::Plumber, 'FCRM', null, [
                'MAT-PVC-2' => [3, 5], 'MAT-PVC-FITTING' => [2, 0],
            ]],
            'WI-BATHROOM-ROUGH' => ['تأسيس حمام كامل (تغذية وصرف)', U::Set, S::Plumbing, T::Plumber, 'FCRM', null, [
                'MAT-PPR-25' => [20, 5], 'MAT-PPR-FITTING' => [25, 5], 'MAT-PVC-4' => [6, 5], 'MAT-PVC-2' => [10, 5],
                'MAT-PVC-FITTING' => [15, 5], 'MAT-FLOOR-DRAIN' => [1, 0], 'MAT-VALVE' => [2, 0],
            ]],
            'WI-KITCHEN-ROUGH' => ['تأسيس مطبخ (تغذية وصرف)', U::Set, S::Plumbing, T::Plumber, 'FCRM', null, [
                'MAT-PPR-25' => [8, 5], 'MAT-PPR-FITTING' => [10, 5], 'MAT-PVC-2' => [5, 5], 'MAT-PVC-FITTING' => [5, 5], 'MAT-VALVE' => [1, 0],
            ]],
            'WI-TANK-PUMP' => ['توريد وتركيب خزان مياه وطلمبة', U::Set, S::Plumbing, T::Plumber, 'CR', null, [
                'MAT-WATER-TANK' => [1, 0], 'MAT-PUMP' => [1, 0], 'MAT-PPR-25' => [10, 5], 'MAT-PPR-FITTING' => [8, 0],
            ]],

            // أعمال الكهرباء
            'WI-ELEC-LIGHT' => ['تأسيس نقطة إنارة (خرطوم + سلك 2 مم + علبة)', U::Piece, S::Electrical, T::Electrician, 'FCRM', null, [
                'MAT-WIRE-2' => [12, 5], 'MAT-CONDUIT' => [6, 5], 'MAT-BOX' => [1, 0],
            ]],
            'WI-ELEC-POINT' => ['تأسيس نقطة بريزة (خرطوم + سلك 3 مم + علبة)', U::Piece, S::Electrical, T::Electrician, 'FCRM', 'الكهرباء', [
                'MAT-WIRE-3' => [12, 5], 'MAT-CONDUIT' => [6, 5], 'MAT-BOX' => [1, 0],
            ]],
            'WI-ELEC-AC' => ['تأسيس نقطة تكييف (سلك 6 مم)', U::Piece, S::Electrical, T::Electrician, 'FCRM', null, [
                'MAT-WIRE-6' => [15, 5], 'MAT-CONDUIT' => [8, 5], 'MAT-BOX' => [1, 0],
            ]],
            'WI-ELEC-DATA' => ['تأسيس نقطة تليفون / داتا / دش', U::Piece, S::Electrical, T::Electrician, 'FCRM', null, [
                'MAT-DATA-CABLE' => [15, 5], 'MAT-CONDUIT' => [8, 5], 'MAT-BOX' => [1, 0],
            ]],
            'WI-ELEC-PANEL' => ['توريد وتركيب لوحة توزيع بالقواطع', U::Set, S::Electrical, T::Electrician, 'FCRM', null, [
                'MAT-PANEL' => [1, 0], 'MAT-BREAKER' => [12, 0],
            ]],
            'WI-ELEC-MAIN-CABLE' => ['كابل رئيسي من العداد للوحة', U::LinearMeter, S::Electrical, T::Electrician, 'FCR', null, [
                'MAT-CABLE-10' => [1, 5], 'MAT-CONDUIT' => [1, 5],
            ]],

            // أعمال التكييف والتهوية
            'WI-AC-PIPING' => ['تأسيس مواسير تكييف سبليت (نحاس + عزل + صرف)', U::Set, S::Hvac, T::Hvac, 'FCRM', null, [
                'MAT-COPPER-PIPE' => [5, 10], 'MAT-PIPE-INSULATION' => [5, 10], 'MAT-DRAIN-HOSE' => [5, 10],
            ]],
            'WI-AC-INSTALL' => ['تركيب وحدة تكييف سبليت', U::Piece, S::Hvac, T::Hvac, 'FRM', null, []],
            'WI-DUCT' => ['مجاري هواء من الصاج المجلفن معزولة', U::SquareMeter, S::Hvac, T::Hvac, 'M', null, [
                'MAT-GALV-SHEET' => [1, 15], 'MAT-DUCT-INSULATION' => [1, 10],
            ]],

            // أعمال الإطفاء والإنذار
            'WI-SPRINKLER' => ['تأسيس نقطة رشاش حريق', U::Piece, S::FireFighting, T::Plumber, 'CM', null, [
                'MAT-STEEL-PIPE' => [3, 5], 'MAT-SPRINKLER' => [1, 0],
            ]],
            'WI-FIRE-ALARM' => ['تأسيس نقطة إنذار حريق (كاشف دخان)', U::Piece, S::FireFighting, T::Electrician, 'CM', null, [
                'MAT-FIRE-CABLE' => [12, 5], 'MAT-CONDUIT' => [6, 5], 'MAT-SMOKE-DETECTOR' => [1, 0],
            ]],
            'WI-EXTINGUISHER' => ['توريد وتركيب طفايات حريق', U::Piece, S::FireFighting, T::Other, 'CM', null, [
                'MAT-EXTINGUISHER' => [1, 0],
            ]],

            // أعمال المحارة
            'WI-SPLASH' => ['طرطشة عمومية للحوائط والأسقف', U::SquareMeter, S::Plastering, T::Plasterer, 'FCRM', null, [
                'MAT-CEMENT' => [0.05, 5], 'MAT-SAND' => [0.005, 10],
            ]],
            'WI-PLASTER' => ['محارة حوائط بسمك 2 سم على بؤج وأوتار', U::SquareMeter, S::Plastering, T::Plasterer, 'FCRM', 'المحارة', [
                'MAT-CEMENT' => [0.16, 5], 'MAT-SAND' => [0.025, 10],
            ]],
            'WI-PLASTER-EXT' => ['محارة خارجية للواجهات', U::SquareMeter, S::Plastering, T::Plasterer, 'CR', null, [
                'MAT-CEMENT' => [0.2, 5], 'MAT-SAND' => [0.03, 10],
            ]],

            // أعمال الجبس والأسقف المعلقة
            'WI-GYPSUM-CEILING' => ['أسقف جبس بورد مستوية شامل القطاعات', U::SquareMeter, S::Gypsum, T::Gypsum, 'FRM', 'الجبس بورد', [
                'MAT-GYPSUM-BOARD' => [0.35, 10], 'MAT-GYPSUM-PROFILE' => [3.5, 5],
            ]],
            'WI-GYPSUM-CORNICE' => ['كرانيش وبيت نور جبس', U::LinearMeter, S::Gypsum, T::Gypsum, 'FRM', null, [
                'MAT-CORNICE' => [1, 10], 'MAT-GYPSUM-POWDER' => [0.5, 10],
            ]],
            'WI-GYPSUM-PARTITION' => ['قواطيع جبس بورد وجهين', U::SquareMeter, S::Gypsum, T::Gypsum, 'FRM', null, [
                'MAT-GYPSUM-BOARD' => [0.7, 10], 'MAT-GYPSUM-PROFILE' => [3, 5],
            ]],
            'WI-SUSPENDED-CEILING' => ['أسقف معلقة بلاطات 60×60', U::SquareMeter, S::Gypsum, T::Gypsum, 'M', null, [
                'MAT-CEILING-TILE' => [2.78, 5], 'MAT-T-BAR' => [3, 5],
            ]],

            // أعمال الأرضيات
            'WI-SCREED' => ['تسوية أرضيات بالمونة سمك 5 سم', U::SquareMeter, S::Flooring, T::Mason, 'FCRM', null, [
                'MAT-CEMENT' => [0.3, 5], 'MAT-SAND' => [0.05, 10],
            ]],
            'WI-TILE-FLOOR' => ['سيراميك أرضيات 60×60 شامل اللاصق والترويب', U::SquareMeter, S::Flooring, T::Tiler, 'FCRM', null, [
                'MAT-TILE-FLOOR' => [1, 7], 'MAT-ADHESIVE' => [0.2, 5], 'MAT-GROUT' => [0.3, 10],
            ]],
            'WI-PORCELAIN-FLOOR' => ['بورسلين أرضيات 60×120 شامل اللاصق والترويب', U::SquareMeter, S::Flooring, T::Tiler, 'FRM', null, [
                'MAT-PORCELAIN' => [1, 8], 'MAT-ADHESIVE' => [0.25, 5], 'MAT-GROUT' => [0.3, 10],
            ]],
            'WI-MARBLE-FLOOR' => ['رخام أرضيات على مونة', U::SquareMeter, S::Flooring, T::Marble, 'FCRM', null, [
                'MAT-MARBLE' => [1, 10], 'MAT-CEMENT' => [0.25, 5], 'MAT-SAND' => [0.03, 10],
            ]],
            'WI-SKIRTING' => ['وزرة سيراميك / بورسلين', U::LinearMeter, S::Flooring, T::Tiler, 'FRM', null, [
                'MAT-SKIRTING' => [1, 10], 'MAT-ADHESIVE' => [0.02, 5],
            ]],
            'WI-HDF' => ['أرضيات باركيه HDF', U::SquareMeter, S::Flooring, T::Carpenter, 'FRM', null, [
                'MAT-HDF' => [1, 8], 'MAT-UNDERLAY' => [1, 5],
            ]],
            'WI-EPOXY' => ['أرضيات إيبوكسي', U::SquareMeter, S::Flooring, T::Other, 'M', null, [
                'MAT-EPOXY' => [0.8, 5], 'MAT-EPOXY-PRIMER' => [0.2, 5],
            ]],
            'WI-INTERLOCK' => ['انترلوك للممرات والجراجات', U::SquareMeter, S::Flooring, T::Laborer, 'CM', null, [
                'MAT-INTERLOCK' => [1, 5], 'MAT-SAND' => [0.05, 10],
            ]],
            'WI-STAIRS-MARBLE' => ['رخام سلالم (نائمة + قائمة)', U::LinearMeter, S::Flooring, T::Marble, 'CR', null, [
                'MAT-MARBLE' => [0.5, 10], 'MAT-CEMENT' => [0.15, 5], 'MAT-SAND' => [0.02, 10],
            ]],

            // أعمال تكسيات الحوائط
            'WI-TILE-WALL' => ['سيراميك حوائط حمامات ومطابخ شامل اللاصق والترويب', U::SquareMeter, S::WallCladding, T::Tiler, 'FCRM', null, [
                'MAT-TILE-WALL' => [1, 10], 'MAT-ADHESIVE' => [0.2, 5], 'MAT-GROUT' => [0.3, 10],
            ]],
            'WI-GRANITE-TOP' => ['رخامة جرانيت مطبخ', U::LinearMeter, S::WallCladding, T::Marble, 'FR', null, [
                'MAT-GRANITE-TOP' => [1, 5],
            ]],
            'WI-STONE-FACADE' => ['تكسية واجهات بالحجر الهاشمي', U::SquareMeter, S::WallCladding, T::Mason, 'CRM', null, [
                'MAT-STONE' => [1, 10], 'MAT-CEMENT' => [0.25, 5], 'MAT-SAND' => [0.03, 10],
            ]],

            // أعمال الدهانات
            'WI-PAINT-PLASTIC' => ['دهان بلاستيك: 3 سكاكين معجون + بطانة + وشين دهان', U::SquareMeter, S::Painting, T::Painter, 'FCRM', 'الدهان', [
                'MAT-PUTTY' => [0.6, 5], 'MAT-SEALER' => [0.1, 5], 'MAT-PAINT' => [0.2, 5],
            ]],
            'WI-PAINT-OIL' => ['دهان زيت للحمامات والمطابخ', U::SquareMeter, S::Painting, T::Painter, 'FRM', null, [
                'MAT-PUTTY' => [0.6, 5], 'MAT-SEALER' => [0.1, 5], 'MAT-OIL-PAINT' => [0.2, 5],
            ]],
            'WI-PAINT-EXT' => ['دهانات واجهات خارجية', U::SquareMeter, S::Painting, T::Painter, 'CRM', null, [
                'MAT-EXT-SEALER' => [0.15, 5], 'MAT-EXT-PAINT' => [2, 10],
            ]],
            'WI-WALLPAPER' => ['ورق حائط', U::SquareMeter, S::Painting, T::Painter, 'FRM', null, [
                'MAT-WALLPAPER' => [0.22, 10], 'MAT-WALLPAPER-GLUE' => [0.1, 5],
            ]],
            'WI-PAINT-METAL' => ['دهان أعمال حديد (سلاقون + وشين زيت)', U::SquareMeter, S::Painting, T::Painter, 'FCRM', null, [
                'MAT-PRIMER-METAL' => [0.1, 5], 'MAT-OIL-PAINT' => [0.15, 5],
            ]],

            // أعمال النجارة
            'WI-INT-DOOR' => ['توريد وتركيب باب خشب داخلي', U::Piece, S::Carpentry, T::Carpenter, 'FCRM', null, [
                'MAT-INT-DOOR' => [1, 0], 'MAT-DOOR-ACCESSORY' => [1, 0],
            ]],
            'WI-SECURITY-DOOR' => ['توريد وتركيب باب شقة مصفح', U::Piece, S::Carpentry, T::Carpenter, 'FCR', null, [
                'MAT-SECURITY-DOOR' => [1, 0],
            ]],
            'WI-KITCHEN' => ['مطبخ خشب (وحدات سفلية وعلوية)', U::LinearMeter, S::Carpentry, T::Carpenter, 'FR', null, [
                'MAT-KITCHEN' => [1, 0],
            ]],
            'WI-WARDROBE' => ['دواليب حائط', U::SquareMeter, S::Carpentry, T::Carpenter, 'FR', null, [
                'MAT-WARDROBE' => [1, 0],
            ]],

            // أعمال الألوميتال والزجاج
            'WI-ALU-WINDOW' => ['شبابيك ألوميتال شامل الزجاج', U::SquareMeter, S::Aluminum, T::Aluminum, 'FCRM', null, [
                'MAT-ALU-WINDOW' => [1, 0],
            ]],
            'WI-GLASS-FACADE' => ['واجهات زجاج (كرتن وول)', U::SquareMeter, S::Aluminum, T::Aluminum, 'CM', null, [
                'MAT-GLASS-FACADE' => [1, 0],
            ]],
            'WI-SHOWER' => ['كابينة شاور زجاج', U::Piece, S::Aluminum, T::Aluminum, 'FR', null, [
                'MAT-SHOWER' => [1, 0],
            ]],

            // أعمال الحدادة والكريتال
            'WI-RAILING' => ['درابزين سلالم وبلكونات', U::LinearMeter, S::Metalwork, T::Smith, 'FCRM', null, [
                'MAT-RAILING' => [1, 0],
            ]],
            'WI-STEEL-DOOR' => ['أبواب وشبابيك حديد', U::SquareMeter, S::Metalwork, T::Smith, 'CRM', null, [
                'MAT-STEEL-DOOR' => [1, 0],
            ]],
            'WI-WINDOW-GUARD' => ['حماية شبابيك كريتال', U::SquareMeter, S::Metalwork, T::Smith, 'FCR', null, [
                'MAT-WINDOW-GUARD' => [1, 0],
            ]],

            // تركيبات الأجهزة والتشطيبات النهائية
            'WI-SANITARY-INSTALL' => ['تركيب طقم صحي (حوض + قاعدة + خلاط)', U::Set, S::Fixtures, T::Plumber, 'FCRM', null, [
                'MAT-SANITARY-SET' => [1, 0], 'MAT-MIXER' => [1, 0],
            ]],
            'WI-HEATER-INSTALL' => ['تركيب سخان', U::Piece, S::Fixtures, T::Plumber, 'FRM', null, []],
            'WI-ELEC-FIXTURES' => ['تركيب وشوش المفاتيح والبرايز', U::Piece, S::Fixtures, T::Electrician, 'FCRM', null, [
                'MAT-SWITCH' => [1, 0],
            ]],

            // أعمال متنوعة والموقع
            'WI-DEBRIS' => ['نقل مخلفات خارج الموقع', U::CubicMeter, S::Site, T::Laborer, 'FCRM', null, []],
            'WI-FINAL-CLEAN' => ['نظافة نهائية وتسليم', U::SquareMeter, S::Site, T::Laborer, 'FCRM', null, []],
        ];
    }

    public function run(): void
    {
        $materials = [];

        foreach (self::materials() as $code => [$name, $unit]) {
            $materials[$code] = Material::withTrashed()->where('code', $code)->first()
                ?? Material::create(['name' => $name, 'code' => $code, 'unit' => $unit]);
        }

        foreach (self::items() as $code => [$name, $unit, $section, $trade, $types, $templateKeyword, $lines]) {
            $projectTypes = array_map(fn (string $letter) => self::TYPES[$letter]->value, str_split($types));

            if ($existing = WorkItem::withTrashed()->where('code', $code)->first()) {
                $existing->section ??= $section;
                $existing->project_types = $existing->project_types ?: $projectTypes;
                $existing->save();

                continue;
            }

            $workItem = WorkItem::create([
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'section' => $section,
                'project_types' => $projectTypes,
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
