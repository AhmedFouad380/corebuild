<?php

namespace Database\Seeders;

use App\Enums\ServiceScope;
use App\Models\ProjectTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The "تصميم داخلي" template: the design stages in order, each one locked until the one
 * before it is approved (site visit → 2D → 3D space by space → full 2D → takeoff → BOQ →
 * detailed schedule). Safe to run again: an existing template with the same name is left
 * as it is, so edits made from the admin panel are kept.
 */
class DesignProjectTemplateSeeder extends Seeder
{
    public const NAME = 'تصميم داخلي';

    /** Stages the client approves from the portal: [free revisions (null = unlimited), one deliverable per space]. */
    public const CLIENT_APPROVAL_STAGES = [
        'اعتماد 2D – البلان المعماري والفرش' => [null, false],
        'اعتماد فراغات 3D' => [2, true],
        'اعتماد 2D كامل – اللوحات التنفيذية' => [null, false],
    ];

    /** Stages that complete themselves (App\Support\StageCompletion). */
    public const COMPLETION_RULES = [
        'حصر الكميات' => 'takeoff_approved',
        'المقايسة التفصيلية' => 'estimate_approved',
        'الجدول الزمني التفصيلي' => 'schedule_approved',
    ];

    public function run(): void
    {
        if (ProjectTemplate::where('name', self::NAME)->exists()) {
            return;
        }

        DB::transaction(function () {
            $template = ProjectTemplate::create([
                'name' => self::NAME,
                'description' => 'مراحل التصميم بالترتيب: كل مرحلة مقفولة لحد ما اللي قبلها تتعتمد. رسوم المعاينة بتتخصم من رسوم التصميم.',
                'service_scope' => ServiceScope::Design,
                'is_active' => true,
            ]);

            foreach ($this->phases() as $phaseIndex => $phase) {
                $phaseTemplate = $template->phases()->create([
                    'name' => $phase['name'],
                    'description' => $phase['description'],
                    'default_weight' => $phase['weight'],
                    'order_index' => $phaseIndex + 1,
                    'is_sequential' => true,
                ]);

                foreach ($phase['stages'] as $stageIndex => $stage) {
                    $subPhase = $phaseTemplate->subPhases()->create([
                        'name' => $stage['name'],
                        'description' => $stage['description'],
                        'default_weight' => $stage['weight'],
                        'duration_days' => $stage['days'],
                        'action_type' => $stage['action'],
                        'order_index' => $stageIndex + 1,
                        'requires_client_approval' => isset(self::CLIENT_APPROVAL_STAGES[$stage['name']]),
                        'free_revisions' => self::CLIENT_APPROVAL_STAGES[$stage['name']][0] ?? null,
                        'per_space' => self::CLIENT_APPROVAL_STAGES[$stage['name']][1] ?? false,
                        'completes_on' => self::COMPLETION_RULES[$stage['name']] ?? null,
                    ]);

                    foreach ($stage['questions'] ?? [] as $questionIndex => $question) {
                        $subPhase->questions()->create([
                            'question_text' => $question[0],
                            'question_type' => $question[1],
                            'options' => $question[2] ?? null,
                            'requires_attachment' => $question[3] ?? false,
                            'attachment_instructions' => $question[4] ?? null,
                            'is_required' => $question[5] ?? true,
                            'order_index' => $questionIndex + 1,
                        ]);
                    }
                }
            }
        });
    }

    /** @return list<array{name: string, description: string, weight: int, stages: list<array<string, mixed>>}> */
    private function phases(): array
    {
        return [
            [
                'name' => 'المعاينة',
                'description' => 'زيارة الموقع المدفوعة: رفع المقاسات ومناقشة طلبات العميل وتحديد الموقع على الخريطة.',
                'weight' => 10,
                'stages' => [
                    [
                        'name' => 'المعاينة ورفع المقاسات',
                        'description' => 'رفع مقاسات كل الفراغات وصور الموقع، ومناقشة طلبات العميل.',
                        'weight' => 100,
                        'days' => 2,
                        'action' => 'mixed',
                        'questions' => [
                            ['كروكي المقاسات', 'text', null, true, 'صورة أو PDF لكروكي المقاسات لكل الفراغات'],
                            ['صور الموقع', 'boolean_yes_no', null, true, 'صور لكل فراغ ومكان العدادات والصاعد والهابط'],
                            ['عدد الأوض', 'number'],
                            ['عدد السكان', 'number', null, false, null, false],
                            ['الستايل المطلوب', 'single_choice', ['مودرن', 'نيو كلاسيك', 'كلاسيك', 'مينيماليست', 'إندستريال', 'لسه مش محدد']],
                            ['الميزانية التقريبية للتنفيذ (ج.م)', 'number', null, false, null, false],
                            ['في هدم أو تعديلات معمارية؟', 'boolean_yes_no'],
                            ['حالة الاستلام', 'single_choice', ['طوب أحمر', 'محارة', 'نص تشطيب', 'تشطيب قديم']],
                            ['طلبات العميل الخاصة', 'text', null, false, null, false],
                            ['تم تحديد موقع المشروع على الخريطة؟', 'boolean_yes_no'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'التصميم',
                'description' => 'الـ 2D ثم الـ 3D فراغ فراغ ثم اللوحات التنفيذية، وكل مرحلة بموافقة العميل.',
                'weight' => 60,
                'stages' => [
                    [
                        'name' => 'اعتماد 2D – البلان المعماري والفرش',
                        'description' => 'البلان المعماري وتوزيع الفرش، وموافقة العميل عليهم.',
                        'weight' => 25,
                        'days' => 7,
                        'action' => 'attachment_only',
                    ],
                    [
                        'name' => 'اعتماد فراغات 3D',
                        'description' => 'تصميم 3D لكل فراغ، والعميل بيعتمد فراغ فراغ. تعديلين مجانًا لكل فراغ، والزيادة بموافقة المدير.',
                        'weight' => 50,
                        'days' => 21,
                        'action' => 'attachment_only',
                    ],
                    [
                        'name' => 'اعتماد 2D كامل – اللوحات التنفيذية',
                        'description' => 'كل اللوحات التنفيذية (كهربا، سباكة، أسقف، أرضيات، تفاصيل) مرفوعة على السيستم وموافقة العميل.',
                        'weight' => 25,
                        'days' => 14,
                        'action' => 'attachment_only',
                    ],
                ],
            ],
            [
                'name' => 'الحصر والمقايسة',
                'description' => 'حصر الكميات من اللوحات المرفوعة، ثم المقايسة التفصيلية والجدول الزمني بالبنود.',
                'weight' => 30,
                'stages' => [
                    [
                        'name' => 'حصر الكميات',
                        'description' => 'من اللوحات المرفوعة على السيستم، ويتعتمد من المهندس التنفيذي والمكتب الفني.',
                        'weight' => 40,
                        'days' => 4,
                        'action' => 'simple_confirm',
                    ],
                    [
                        'name' => 'المقايسة التفصيلية',
                        'description' => 'من الحصر المعتمد، وموافقة العميل عليها من البوابة.',
                        'weight' => 40,
                        'days' => 3,
                        'action' => 'simple_confirm',
                    ],
                    [
                        'name' => 'الجدول الزمني التفصيلي',
                        'description' => 'جدول التنفيذ مقسم على كل بند.',
                        'weight' => 20,
                        'days' => 2,
                        'action' => 'simple_confirm',
                    ],
                ],
            ],
        ];
    }
}
