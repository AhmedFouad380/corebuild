<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission and the default roles.
 *
 * Safe to run again on a live database: the admin role always receives every permission,
 * while other roles only receive their defaults when they have no permissions yet, so
 * changes made from the roles screen are kept.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (static::getPermissionsGrouped() as $permissions) {
            foreach (array_keys($permissions) as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
        }

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])
            ->syncPermissions(Permission::all());

        foreach (static::defaultRolePermissions() as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if ($role->permissions()->doesntExist()) {
                $role->syncPermissions($permissions);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * @return array<string, list<string>>
     */
    public static function defaultRolePermissions(): array
    {
        return [
            'project_manager' => [
                'view_projects', 'view_all_projects', 'view_project_progress', 'view_project_financials', 'create_projects', 'edit_projects', 'clone_templates',
                'view_phases', 'view_all_subphases', 'create_phases', 'edit_phases', 'submit_subphases', 'approve_subphases', 'reject_subphases',
                'view_expenses', 'create_expenses', 'edit_expenses', 'approve_expenses',
                'view_payments', 'create_payments', 'edit_payments',
                'view_contracts', 'manage_contracts',
                'view_clients', 'manage_clients',
                'view_templates',
                'view_users',
                'view_audit_logs',
                'view_materials', 'manage_materials',
                'view_suppliers', 'manage_suppliers',
                'view_craftsmen', 'manage_craftsmen',
                'view_work_items', 'manage_work_items',
                'view_project_items', 'manage_project_items',
                'view_estimates', 'create_estimates', 'approve_estimates', 'override_estimate_risk',
                'view_craftsman_assignments', 'manage_craftsman_assignments',
                'run_drawing_analysis',
                'manage_payment_milestones',
                'manage_design_deliverables',
                'approve_takeoff_site', 'approve_takeoff_office',
                'manage_project_schedule',
                'create_material_requests', 'approve_material_requests', 'manage_purchase_orders', 'receive_purchase_orders',
            ],
            // مهندس موقع
            'supervisor' => [
                'view_projects', 'view_project_progress',
                'view_phases', 'view_all_subphases', 'submit_subphases', 'approve_subphases', 'reject_subphases',
                'view_expenses', 'create_expenses',
                'view_clients',
                'view_audit_logs',
                'view_materials', 'view_suppliers', 'view_craftsmen',
                'view_work_items', 'view_project_items',
                'view_craftsman_assignments',
                'approve_takeoff_site',
                'create_material_requests', 'receive_purchase_orders',
            ],
            // فني تنفيذ
            'worker' => [
                'view_projects',
                'view_phases', 'submit_subphases',
                'create_expenses',
                'create_material_requests',
            ],
            // عميل: بوابة العملاء فقط على /client (انظر User::canAccessPanel)
            'client' => [
                'view_projects', 'view_project_progress',
                'view_phases', 'view_all_subphases',
                'view_expenses',
                'view_payments',
                'view_contracts',
                'view_estimates',
            ],
        ];
    }

    public static function getPermissionsGrouped(): array
    {
        return [
            'إدارة المشاريع والتنفيذ' => [
                'view_projects' => 'عرض واستعراض المشاريع',
                'view_all_projects' => 'استعراض كل المشاريع (بدونها يرى المستخدم المشاريع المسندة إليه فقط)',
                'view_project_progress' => 'استعراض نسب إنجاز المشاريع والمراحل وتقرير متابعة الإنجاز',
                'view_project_financials' => 'استعراض الأرقام المالية للمشاريع (إجمالي المصروفات، أتعاب ونسبة الإشراف، رصيد العهدة)',
                'create_projects' => 'إنشاء مشروع جديد',
                'edit_projects' => 'تعديل بيانات المشروع',
                'delete_projects' => 'حذف المشروع',
                'clone_templates' => 'استنساخ شجرة قوالب المراحل للمشروع',
                'view_project_items' => 'استعراض بنود المشروع (المقايسة) والخامات المطلوبة لها',
                'manage_project_items' => 'إضافة وتعديل بنود المشروع وكمياتها وخاماتها',
                'view_estimates' => 'استعراض المقايسات المعتمدة ونسخها',
                'create_estimates' => 'إصدار نسخة مقايسة مقفولة بالمخاطرة والأتعاب',
                'approve_estimates' => 'إرسال المقايسة للعميل وتسجيل قراره نيابة عنه',
                'override_estimate_risk' => 'تعديل نسبة المخاطرة المقترحة لبنود المقايسة',
                'view_craftsman_assignments' => 'استعراض جدول الصنايعية على المراحل ومددهم',
                'manage_craftsman_assignments' => 'ربط الصنايعية بمراحل المشروع وتحديد مددهم والمبالغ المتفق عليها',
                'run_drawing_analysis' => 'رفع رسومات المشروع وتحليلها بالذكاء الاصطناعي (بتتكلف فلوس لكل تحليل)',
                'manage_payment_milestones' => 'عمل خطة دفعات المراحل (رسوم التصميم والمعاينة) وتسجيل تحصيلها',
                'override_stage_payment' => 'فتح مرحلة قبل تحصيل دفعتها، بسبب مكتوب',
                'manage_design_deliverables' => 'رفع تسليمات التصميم (2D / 3D / اللوحات) وإرسالها للعميل وتسجيل قراره نيابة عنه',
                'approve_extra_revision' => 'الموافقة على تعديل تصميم زيادة عن التعديلات المجانية',
                'approve_takeoff_site' => 'اعتماد حصر الكميات كمهندس تنفيذي',
                'approve_takeoff_office' => 'اعتماد حصر الكميات كمكتب فني',
                'manage_project_schedule' => 'عمل الجدول الزمني التفصيلي للبنود وتعديله واعتماده',
            ],
            'المراحل والبنود التنفيذية' => [
                'view_phases' => 'استعراض المراحل والمهام التنفيذية',
                'view_all_subphases' => 'استعراض كل بنود المشروع (بدونها يرى المستخدم البنود المسندة إليه فقط)',
                'create_phases' => 'إضافة مراحل وبنود جديدة للمشروع',
                'edit_phases' => 'تعديل أوزان وبيانات المراحل والبنود',
                'submit_subphases' => 'تسجيل إنجاز البنود ورفع صور الفحص',
                'approve_subphases' => 'اعتماد البنود واحتساب نسبة الإنجاز',
                'reject_subphases' => 'رفض البنود وإعادتها للتنفيذ',
            ],
            'المصروفات والفواتير' => [
                'view_expenses' => 'استعراض المصروفات وفواتير المشاريع',
                'create_expenses' => 'تسجيل وإضافة مصروف أو فاتورة جديدة',
                'edit_expenses' => 'تعديل بيانات المصروفات',
                'delete_expenses' => 'حذف المصروفات',
                'approve_expenses' => 'اعتماد وتدقيق المصروفات وتطبيق نسبة الإشراف',
            ],
            'دفعات وعهدة العملاء' => [
                'view_payments' => 'استعراض دفعات وسداد العهدة للعملاء',
                'create_payments' => 'تسجيل دفعة سداد جديدة',
                'edit_payments' => 'تعديل بيانات الدفعات',
                'delete_payments' => 'حذف الدفعات المسجلة',
            ],
            'العقود والعملاء' => [
                'view_contracts' => 'استعراض عقود المشاريع',
                'manage_contracts' => 'إنشاء وتعديل وحذف العقود ونسب الإشراف',
                'view_clients' => 'استعراض قائمة العملاء',
                'manage_clients' => 'إضافة وتعديل بيانات العملاء',
            ],
            'قوالب المراحل وبنك الأسئلة' => [
                'view_templates' => 'استعراض قوالب المشاريع الجاهزة',
                'manage_templates' => 'إنشاء وتعديل قوالب المراحل وبنك أسئلة الفحص',
                'manage_categories' => 'إدارة وتعديل تصنيفات المصروفات',
            ],
            'الخامات والموردين والصنايعية' => [
                'view_materials' => 'استعراض الخامات وأسعارها وسجل تغير الأسعار',
                'manage_materials' => 'إضافة وتعديل الخامات وتسجيل وتحديث أسعارها',
                'view_suppliers' => 'استعراض الموردين',
                'manage_suppliers' => 'إضافة وتعديل بيانات الموردين',
                'view_craftsmen' => 'استعراض الصنايعية ومقاولي الباطن',
                'manage_craftsmen' => 'إضافة وتعديل بيانات الصنايعية ومصنعياتهم',
                'view_work_items' => 'استعراض كتالوج البنود ومعدلات استهلاكها وتكلفتها',
                'manage_work_items' => 'إضافة وتعديل بنود الكتالوج ومعدلات الاستهلاك والمصنعية',
            ],
            'طلبات التوريد وأوامر الشراء' => [
                'create_material_requests' => 'عمل طلب توريد خامات من الموقع وإرساله للاعتماد',
                'approve_material_requests' => 'اعتماد طلبات التوريد أو رفضها (وتجاوز الكمية المقدرة بسبب مكتوب)',
                'manage_purchase_orders' => 'عمل أوامر الشراء للموردين وإرسالها وإلغاؤها',
                'receive_purchase_orders' => 'تسجيل استلام الخامات في الموقع بالصور',
            ],
            'الموظفين والأدوار والصلاحيات' => [
                'view_users' => 'استعراض فريق العمل والموظفين',
                'manage_users' => 'إضافة وتعديل وحذف الموظفين وتعيين أدوارهم',
                'view_roles' => 'استعراض الأدوار والصلاحيات',
                'manage_roles' => 'إنشاء وتعديل وحذف الأدوار وتوزيع الصلاحيات',
            ],
            'المصروفات العامة والتشغيلية للشركة' => [
                'view_company_expenses' => 'استعراض المصروفات العمومية والتشغيلية للشركة',
                'create_company_expenses' => 'إضافة وتسجيل مصروف عام جديد',
                'edit_company_expenses' => 'تعديل بيانات المصروفات العامة',
                'delete_company_expenses' => 'حذف المصروفات العامة',
                'approve_company_expenses' => 'اعتماد المصروفات العامة وصرفها من الخزينة',
                'manage_company_expense_categories' => 'إدارة تصنيفات المصروفات العامة',
            ],
            'السلف والقروض للموظفين' => [
                'view_advances' => 'استعراض طلبات وسلف الموظفين',
                'create_advances' => 'تقديم طلب سلفة جديدة',
                'approve_advances' => 'اعتماد وصرف السلف وتحديد خطة الأقساط',
                'manage_advances' => 'إدارة وسداد أقساط السلف',
            ],
            'مسيرات الرواتب والمستحقات (Payroll)' => [
                'view_payroll' => 'استعراض كشوف ومسيرات الرواتب الشهرية',
                'generate_payroll' => 'توليد مسير الرواتب الشهري واحتساب الخصومات آلياً',
                'approve_payroll' => 'اعتماد مسير الرواتب',
                'pay_payroll' => 'صرف وتسوية مسير الرواتب للموظفين',
            ],
            'الخزائن ورأس المال والسيولة (Treasuries)' => [
                'view_treasuries' => 'استعراض الخزائن وأرصدة السيولة',
                'manage_treasuries' => 'إضافة وتعديل الخزائن والحسابات البنكية',
                'deposit_capital' => 'إيداع رأس مال وتمويل المالك',
                'withdraw_capital' => 'تسجيل مسحوبات أرباح المالك',
                'transfer_treasury' => 'التحويل بين الخزائن وتحويل أرباح المشاريع',
                'view_treasury_ledger' => 'استعراض كشف الحساب وسجل حركات الخزينة',
            ],
            'التقارير والإحصائيات' => [
                'view_financial_reports' => 'استعراض التقارير المالية ومؤشرات الأرصدة والإيرادات',
            ],
            'سجل العمليات والتدقيق (Audit Logs)' => [
                'view_audit_logs' => 'استعراض سجل التعديلات والعمليات القديمة والجديدة',
            ],
        ];
    }
}
