<?php

/*
 * Rough execution stages for the initial schedule (before the detailed takeoff and BOQ).
 * Each stage: days per 100 m² of floor area, and a minimum. The stages run one after the
 * other. These are planning defaults, to be tuned to the company's real pace.
 */

$finishing = [
    ['name' => 'هدم وتعديلات معمارية', 'days_per_100m2' => 4, 'min_days' => 2],
    ['name' => 'تأسيس سباكة وكهرباء وتكييف', 'days_per_100m2' => 12, 'min_days' => 5],
    ['name' => 'محارة', 'days_per_100m2' => 12, 'min_days' => 5],
    ['name' => 'عزل وأرضيات وسيراميك', 'days_per_100m2' => 14, 'min_days' => 6],
    ['name' => 'أسقف جبس بورد', 'days_per_100m2' => 8, 'min_days' => 4],
    ['name' => 'دهانات', 'days_per_100m2' => 14, 'min_days' => 6],
    ['name' => 'نجارة وألوميتال وتركيبات', 'days_per_100m2' => 10, 'min_days' => 5],
    ['name' => 'تشطيب نهائي وتسليم', 'days_per_100m2' => 4, 'min_days' => 2],
];

return [
    /*
     * Default design fee plan (PaymentPlanService::suggest): the site visit fee is due before
     * the first stage and counts toward the design fee; what is left is split over the stages
     * after it in these percentages (before the 2D, before the 3D, before the full 2D).
     */
    'design_fee_split' => [50, 30, 20],

    /*
     * Execution phases built from the approved estimate (ExecutionPhasesBuilder) in a project
     * with design: one phase per section, one stage per item, weighted by cost.
     *
     * design_share: weight of the design phases in the whole project once execution phases
     * exist (the rest goes to execution). The opening and closing phases take a fixed share of
     * the execution; the sections share what is left by cost.
     */
    'execution_phases' => [
        'design_share' => 15,
        'opening' => ['name' => 'استلام الموقع والتجهيز', 'weight' => 2, 'stages' => ['استلام الموقع ومحضر الحالة الحالية', 'تشوين الخامات الأولى وتجهيز الموقع']],
        'closing' => ['name' => 'التشطيب النهائي والتسليم', 'weight' => 3, 'stages' => ['تنظيف نهائي ومعالجة الملاحظات', 'تسليم نهائي للعميل ومحضر الاستلام']],
    ],

    /*
     * Detailed schedule (DetailedScheduleService): sections run in these waves, one wave after
     * the other; sections in the same wave run side by side. A section missing here gets a wave
     * of its own at the end. An item without a daily output in the catalog takes its section's
     * default days.
     */
    'waves' => [
        ['demolition'],
        ['earthworks'],
        ['concrete'],
        ['masonry'],
        ['plumbing', 'electrical', 'hvac', 'fire_fighting'],
        ['plastering'],
        ['insulation'],
        ['gypsum'],
        ['flooring', 'wall_cladding'],
        ['painting'],
        ['carpentry', 'aluminum', 'metalwork'],
        ['fixtures'],
        ['site'],
    ],

    'section_default_days' => [
        'demolition' => 4, 'earthworks' => 7, 'concrete' => 14, 'masonry' => 7, 'insulation' => 3,
        'plumbing' => 7, 'electrical' => 7, 'hvac' => 5, 'fire_fighting' => 5, 'plastering' => 10,
        'gypsum' => 7, 'flooring' => 10, 'wall_cladding' => 8, 'painting' => 10, 'carpentry' => 5,
        'aluminum' => 4, 'metalwork' => 4, 'fixtures' => 4, 'site' => 2,
    ],

    'execution_stages' => [
        'finishing' => $finishing,
        'renovation' => $finishing,
        'commercial' => $finishing,
        'construction' => [
            ['name' => 'حفر وأساسات', 'days_per_100m2' => 20, 'min_days' => 10],
            ['name' => 'هيكل خرساني', 'days_per_100m2' => 30, 'min_days' => 15],
            ['name' => 'مباني', 'days_per_100m2' => 15, 'min_days' => 7],
            ['name' => 'تأسيس سباكة وكهرباء', 'days_per_100m2' => 12, 'min_days' => 5],
            ['name' => 'محارة وواجهات', 'days_per_100m2' => 15, 'min_days' => 7],
            ['name' => 'تشطيبات وتسليم', 'days_per_100m2' => 30, 'min_days' => 15],
        ],
    ],
];
