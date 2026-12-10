<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\ClientPayment;
use App\Models\Contract;
use App\Models\ExpenseCategory;
use App\Models\PhaseTemplate;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectTemplate;
use App\Models\SubPhaseTemplate;
use App\Models\SubPhaseTemplateQuestion;
use App\Models\User;
use App\Services\ProjectCloneService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Roles and permissions
        $this->call(RolesAndPermissionsSeeder::class);
        $adminRole = Role::findByName('admin');
        $pmRole = Role::findByName('project_manager');
        $supervisorRole = Role::findByName('supervisor');
        $workerRole = Role::findByName('worker');
        $clientRole = Role::findByName('client');

        // 2. Create Users
        $admin = User::create([
            'name' => 'المدير العام (Admin)',
            'email' => 'admin@construction.com',
            'password' => Hash::make('password'),
        ]);
        $admin->assignRole($adminRole);

        $supervisor = User::create([
            'name' => 'م. أحمد حسني (مهندس الموقع)',
            'email' => 'engineer@construction.com',
            'password' => Hash::make('password'),
        ]);
        $supervisor->assignRole($supervisorRole);

        $worker = User::create([
            'name' => 'محمد إبراهيم (فني تنفيذ)',
            'email' => 'worker@construction.com',
            'password' => Hash::make('password'),
        ]);
        $worker->assignRole($workerRole);

        $clientUser = User::create([
            'name' => 'د. حسام السعيد (العميل)',
            'email' => 'client@construction.com',
            'password' => Hash::make('password'),
        ]);
        $clientUser->assignRole($clientRole);

        // Treasuries must exist before payments and expenses so they are posted.
        $this->call(TreasuriesSeeder::class);
        $this->call(DesignProjectTemplateSeeder::class);

        // 3. Create Expense Categories & Types
        $typeMaterials = \App\Models\ExpenseType::create(['name' => 'خامات ومواد توريد', 'code' => 'MAT']);
        $typeLabor = \App\Models\ExpenseType::create(['name' => 'مصنعيات وأجور فنيين', 'code' => 'LAB']);
        $typeLogistics = \App\Models\ExpenseType::create(['name' => 'نقل ومشالات ومعدات', 'code' => 'LOG']);
        $typeEquipment = \App\Models\ExpenseType::create(['name' => 'إيجار آلات ومعدات', 'code' => 'EQP']);
        $typeConsulting = \App\Models\ExpenseType::create(['name' => 'استشارات وتراخيص', 'code' => 'CON']);
        $typeMisc = \App\Models\ExpenseType::create(['name' => 'نثريات ومصروفات موقع', 'code' => 'MISC']);

        $catPlumbing = ExpenseCategory::create(['name' => 'خامات ومواسير سباكة', 'code' => 'PLUMB']);
        $catElectrical = ExpenseCategory::create(['name' => 'أسلاك ولوحات كهرباء', 'code' => 'ELEC']);
        $catBuilding = ExpenseCategory::create(['name' => 'أسمنت ورمل ومواد عزل', 'code' => 'BUILD']);
        $catLabor = ExpenseCategory::create(['name' => 'مصنعيات عمال وفنيين', 'code' => 'LABOR']);
        $catTransport = ExpenseCategory::create(['name' => 'نقل ومشالات ومعدات', 'code' => 'TRANS']);

        // 4. Create Project Template (Ultra Lux Finishing)
        $template = ProjectTemplate::create([
            'name' => 'قالب تشطيب كامل (ألترا لوكس)',
            'description' => 'قالب شامل لمراحل تشطيب الشقق والفلل مع قوائم الفحص الفنية واختبارات الجودة',
            'is_active' => true,
        ]);

        // Phase 1: التأسيس (30%)
        $phase1 = PhaseTemplate::create([
            'project_template_id' => $template->id,
            'name' => 'مرحلة التأسيس (السباكة والكهرباء)',
            'description' => 'أعمال تمديد وتكسير شبكات المياه والصرف والكهرباء الرئيسية',
            'default_weight' => 30.00,
            'order_index' => 1,
        ]);

        // SubPhase 1.1: تأسيس السباكة (50% of Phase 1)
        $sub1_1 = SubPhaseTemplate::create([
            'phase_template_id' => $phase1->id,
            'name' => 'تأسيس شبكة التغذية والصرف واختبار الضغط',
            'description' => 'تمديد شبكة البولي واختبار الضغط على البار وعزل القواعد',
            'default_weight' => 50.00,
            'action_type' => 'mixed',
            'order_index' => 1,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub1_1->id,
            'question_text' => 'ما هو ضغط البار المسجل في اختبار الشبكة (يجب ألا يقل عن 10 بار)؟',
            'question_type' => 'number',
            'requires_attachment' => true,
            'attachment_instructions' => 'يرجى إرفاق صورة واضحة لعداد الضغط وشهادة الضمان من شركة الأنابيب',
            'is_required' => true,
            'order_index' => 1,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub1_1->id,
            'question_text' => 'هل نوع المواسير المستخدمة معتمد ومطابق للمواصفات التعاقدية؟',
            'question_type' => 'single_choice',
            'options' => ['باننجر ألماني أصلي', 'أكواثيرم', 'الشريف', 'نوع آخر'],
            'requires_attachment' => false,
            'is_required' => true,
            'order_index' => 2,
        ]);

        // SubPhase 1.2: تأسيس الكهرباء (50% of Phase 1)
        $sub1_2 = SubPhaseTemplate::create([
            'phase_template_id' => $phase1->id,
            'name' => 'تأسيس شبكة خراطيم وسلك الكهرباء ولوحة القواطع',
            'description' => 'زرع العلب وسحب الأسلاك المعتمدة وتجهيز لوحة المفاتيح',
            'default_weight' => 50.00,
            'action_type' => 'question_checklist',
            'order_index' => 2,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub1_2->id,
            'question_text' => 'هل تم استخدام سلك سويدي أصلي معتمد مع تدبيس الخراطيم بالشرب الهندسي؟',
            'question_type' => 'boolean_yes_no',
            'requires_attachment' => true,
            'attachment_instructions' => 'صورة للشرب وتوزيع العلب على الحوائط',
            'is_required' => true,
            'order_index' => 1,
        ]);

        // Phase 2: العزل والمحارة (30%)
        $phase2 = PhaseTemplate::create([
            'project_template_id' => $template->id,
            'name' => 'مرحلة العزل والمحارة',
            'description' => 'عزل الحمامات بالروبة الكيميائية والمحارة على بؤج وأوتار',
            'default_weight' => 30.00,
            'order_index' => 2,
        ]);

        $sub2_1 = SubPhaseTemplate::create([
            'phase_template_id' => $phase2->id,
            'name' => 'عزل أرضيات الحمامات والمطابخ واختبار الغمر 48 ساعة',
            'description' => 'تنفيذ العزل الكيميائي المزدوج وعمل رقبة زجاجة واختبار المياه',
            'default_weight' => 50.00,
            'action_type' => 'mixed',
            'order_index' => 1,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub2_1->id,
            'question_text' => 'نتيجة اختبار الغمر بالمياه لمدة 48 ساعة؟',
            'question_type' => 'single_choice',
            'options' => ['ناجح تماماً بدون أي ترشيح', 'يوجد ترشيح خفيف يحتاج معالجة', 'راسب ويلزم إعادة العزل'],
            'requires_attachment' => true,
            'attachment_instructions' => 'صورة منسوب المياه قبل وبعد 48 ساعة',
            'is_required' => true,
            'order_index' => 1,
        ]);

        $sub2_2 = SubPhaseTemplate::create([
            'phase_template_id' => $phase2->id,
            'name' => 'استلام المحارة على بؤج وأوتار وتربيع الغرف',
            'description' => 'استلام زوايا الغرف بالقدة والميزان والزاوية 90 درجة',
            'default_weight' => 50.00,
            'action_type' => 'question_checklist',
            'order_index' => 2,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub2_2->id,
            'question_text' => 'تقييم استواء المحارة ومطابقة الزوايا بالقدة والميزان؟',
            'question_type' => 'rating',
            'requires_attachment' => true,
            'attachment_instructions' => 'صورة فوتوغرافية للقدة على الحائط مع ميزان الماء',
            'is_required' => true,
            'order_index' => 1,
        ]);

        // Phase 3: التشطيب النهائي والديكورات (40%)
        $phase3 = PhaseTemplate::create([
            'project_template_id' => $template->id,
            'name' => 'مرحلة التشطيبات والديكور والدهانات',
            'description' => 'أعمال الأسقف المعلقة والسيراميك والوجه النهائي للدهان',
            'default_weight' => 40.00,
            'order_index' => 3,
        ]);

        $sub3_1 = SubPhaseTemplate::create([
            'phase_template_id' => $phase3->id,
            'name' => 'تركيب الجبس بورد والأسقف المعلقة',
            'description' => 'تركيب الشاسيه وألواح كناوف مع الفواصل والمعجون',
            'default_weight' => 40.00,
            'action_type' => 'attachment_only',
            'order_index' => 1,
        ]);

        $sub3_2 = SubPhaseTemplate::create([
            'phase_template_id' => $phase3->id,
            'name' => 'سحب سكاكين المعجون والدهان النهائي مع النظافة العامة',
            'description' => 'سحب 3 سكاكين معجون وبطانة ووشين دهان كمبيوتر جوتن',
            'default_weight' => 60.00,
            'action_type' => 'mixed',
            'order_index' => 2,
        ]);

        SubPhaseTemplateQuestion::create([
            'sub_phase_template_id' => $sub3_2->id,
            'question_text' => 'هل كود الدهان المعتمد مطابق لاختيار العميل من كتالوج جوتن؟',
            'question_type' => 'text',
            'requires_attachment' => true,
            'attachment_instructions' => 'صورة عينة اللون على الحائط بعد الإضاءة',
            'is_required' => true,
            'order_index' => 1,
        ]);

        // 5. Create Sample Client, Contract, and Project
        $client = Client::create([
            'user_id' => $clientUser->id,
            'name' => 'د. حسام السعيد',
            'phone' => '01012345678',
            'email' => 'client@construction.com',
            'national_id_or_tax' => '29001011234567',
            'city' => 'القاهرة الجديدة',
            'address' => 'التجمع الخامس - كمبوند هايد بارك - فيلا 42',
            'notes' => 'تشطيب فيلا متكامل بنظام نسبة الإشراف على المصروفات 15%',
        ]);

        $contract = Contract::create([
            'client_id' => $client->id,
            'contract_number' => 'CNT-2026-001',
            'title' => 'عقد إدارة وتشطيب فيلا هايد بارك بنسبة إشراف',
            'pricing_model' => 'cost_plus_percent',
            'total_amount' => 500000.00,
            'management_fee_percentage' => 15.00, // 15% Management Fee
            'initial_deposit' => 100000.00,
            'start_date' => now()->subDays(10),
            'end_date' => now()->addMonths(3),
            'status' => 'active',
            'terms_and_conditions' => 'تحسب نسبة 15% أتعاب إشراف هندسي على كافة الفواتير والخامات والمصنعيات المسجلة.',
        ]);

        $project = Project::create([
            'contract_id' => $contract->id,
            'client_id' => $client->id,
            'project_template_id' => $template->id,
            'project_manager_id' => $supervisor->id,
            'project_code' => 'PRJ-2026-001',
            'name' => 'مشروع تشطيب فيلا هايد بارك - التجمع الخامس',
            'project_type' => 'finishing',
            'management_fee_percentage' => 15.00,
            'location_address' => 'التجمع الخامس، هايد بارك، فيلا 42',
            'latitude' => 30.0131,
            'longitude' => 31.4913,
            'start_date' => now()->subDays(10),
            'expected_end_date' => now()->addMonths(3),
            'status' => 'in_progress',
            'notes' => 'مشروع فيلا دورين ورووف، تشطيب فندقي فاخر.',
        ]);

        // Clone Template tree to Project
        $cloneService = new ProjectCloneService();
        $cloneService->cloneTemplateToProject($project, $template);

        // Assign supervisor to phases
        foreach ($project->phases as $phase) {
            $phase->update(['supervisor_id' => $supervisor->id]);
            foreach ($phase->subPhases as $sub) {
                $sub->update(['assigned_to' => $worker->id]);
            }
        }

        // 6. Seed Sample Client Payment (Advance Deposit)
        ClientPayment::create([
            'project_id' => $project->id,
            'contract_id' => $contract->id,
            'client_id' => $client->id,
            'received_by' => $admin->id,
            'payment_reference' => 'RCP-2026-001',
            'amount' => 100000.00,
            'payment_date' => now()->subDays(9),
            'payment_method' => 'bank_transfer',
            'bank_reference' => 'CIB-TX-9982341',
            'notes' => 'دفعة مقدمة / عهدة تحت حساب المصروفات ونسبة الإشراف 15%',
        ]);

        // 7. Seed Sample Expenses with Auto 15% Management Fee
        ProjectExpense::create([
            'project_id' => $project->id,
            'project_phase_id' => $project->phases->first()->id,
            'project_sub_phase_id' => $project->phases->first()->subPhases->first()->id,
            'expense_category_id' => $catPlumbing->id,
            'created_by' => $supervisor->id,
            'title' => 'شراء مواسير وقطع تغذية وصرف باننجر ألماني',
            'vendor_name' => 'الشركة الهندسية للتجارة والتوكيلات',
            'invoice_number' => 'INV-8871',
            'expense_date' => now()->subDays(6),
            'amount' => 24000.00,
            'management_fee_rate' => 15.00,
            'payment_source' => 'client_custody',
            'status' => 'approved',
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(6),
        ]);

        ProjectExpense::create([
            'project_id' => $project->id,
            'project_phase_id' => $project->phases->first()->id,
            'project_sub_phase_id' => $project->phases->first()->subPhases->first()->id,
            'expense_category_id' => $catLabor->id,
            'created_by' => $supervisor->id,
            'title' => 'مصنعية تكسير وتمديد شبكة السباكة (دفعة أولى)',
            'vendor_name' => 'الأسطى فتحي السباك وطاقمه',
            'invoice_number' => 'RCP-LAB-01',
            'expense_date' => now()->subDays(3),
            'amount' => 8000.00,
            'management_fee_rate' => 15.00,
            'payment_source' => 'client_custody',
            'status' => 'approved',
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(3),
        ]);

        // 8. Complete and approve the first sub-phase (Plumbing) to demonstrate live progress calculation
        $firstSubPhase = $project->phases->first()->subPhases->first();
        $submission = $firstSubPhase->submissions()->create([
            'submitted_by' => $worker->id,
            'notes' => 'تم إنهاء تمديدات السباكة واختبار الضغط بنجاح مع مندوب شركة باننجر على 12 بار.',
            'latitude' => 30.0131,
            'longitude' => 31.4913,
            'review_status' => 'approved',
            'reviewed_by' => $supervisor->id,
            'reviewed_at' => now()->subDay(),
            'review_notes' => 'تم فحص العداد والعزل واعتماد البند هندسياً.',
        ]);

        // Add answers for questions
        $q1 = $firstSubPhase->questions->first();
        if ($q1) {
            $submission->answers()->create([
                'project_sub_phase_question_id' => $q1->id,
                'answer_value' => '12.00',
                'attachment_path' => 'demo/pressure_meter_12bar.jpg',
                'attachment_name' => 'pressure_meter_12bar.jpg',
                'notes' => 'العداد ثابت على 12 بار لمدة 24 ساعة بدون أي هبوط.',
            ]);
        }

        $q2 = $firstSubPhase->questions->skip(1)->first();
        if ($q2) {
            $submission->answers()->create([
                'project_sub_phase_question_id' => $q2->id,
                'answer_value' => 'باننجر ألماني أصلي',
                'notes' => 'تم استلام الفاتورة وشهادة الضمان 10 سنوات.',
            ]);
        }

        // Approve the sub-phase to trigger weight calculation
        $firstSubPhase->markAsApproved($supervisor->id);
    }
}
