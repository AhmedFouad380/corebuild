<?php

namespace App\Services;

use App\Models\ClientPayment;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use App\Models\ProjectExpense;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\SubPhaseSubmission;
use Illuminate\Database\Eloquent\Model;

class ProjectActivityLogger
{
    /**
     * Map model attributes to readable Arabic labels
     */
    public static function getFieldLabel(string $field): string
    {
        return match ($field) {
            'name' => 'الاسم / العنوان',
            'title' => 'العنوان',
            'status' => 'الحالة',
            'weight' => 'الوزن النسبي (%)',
            'progress_percentage' => 'نسبة الإنجاز (%)',
            'start_date' => 'تاريخ البدء',
            'expected_end_date' => 'تاريخ التسليم المتوقع',
            'actual_end_date' => 'تاريخ التسليم الفعلي',
            'amount' => 'المبلغ',
            'tax_amount' => 'قيمة الضريبة',
            'management_fee_percentage' => 'نسبة أتعاب الإشراف (%)',
            'management_fee_amount' => 'قيمة أتعاب الإشراف',
            'total_amount' => 'المبلغ الإجمالي',
            'payment_date' => 'تاريخ السداد / الدفعة',
            'expense_date' => 'تاريخ الصرف',
            'payment_method' => 'طريقة الدفع',
            'rejection_reason' => 'سبب الرفض',
            'notes' => 'الملاحظات',
            'assigned_to' => 'الموظف المكلف',
            'service_scope' => 'نطاق الخدمة',
            'area_m2' => 'المساحة التقريبية (م²)',
            'is_sequential' => 'مراحل متسلسلة',
            'project_manager_id' => 'مدير المشروع',
            'contract_id' => 'العقد',
            'client_id' => 'العميل',
            'expense_category_id' => 'تصنيف المصروف',
            'invoice_number' => 'رقم الفاتورة',
            'vendor_name' => 'اسم المورد / الجهة',
            'review_status' => 'حالة الاعتماد',
            'total_expenses_amount' => 'إجمالي المصروفات',
            'total_management_fees' => 'إجمالي أتعاب الإشراف',
            'total_paid_by_client' => 'إجمالي عهدة العميل',
            'client_balance' => 'رصيد العميل',
            'order_index' => 'ترتيب العرض',
            default => $field,
        };
    }

    /**
     * Translate attribute values to readable Arabic strings
     */
    public static function formatValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '— (فارغ)';
        }

        if (is_bool($value)) {
            return $value ? 'نعم' : 'لا';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        // Enum casts (getOriginal returns the enum, getDirty the raw value).
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        if ($enum = self::enumFor($field, $value)) {
            return $enum->getLabel();
        }

        return match ($value) {
            'planned' => 'مخطط',
            'in_progress' => 'قيد التنفيذ',
            'pending' => 'قيد الانتظار',
            'submitted' => 'تم الرفع (بانتظار الاعتماد)',
            'approved' => 'معتمد ومكتمل',
            'rejected' => 'مرفوض',
            'on_hold' => 'معلق / متوقف',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            'cash' => 'نقداً (كاش)',
            'bank_transfer' => 'تحويل بنكي',
            'cheque' => 'شيك',
            'online' => 'دفع إلكتروني',
            'finishing' => 'تشطيب وديكور',
            'construction' => 'بناء ومقاولات',
            'renovation' => 'ترميم وتجديد',
            'commercial' => 'تجاري وإداري',
            default => (string) $value,
        };
    }

    private static function enumFor(string $field, mixed $value): ?\Filament\Support\Contracts\HasLabel
    {
        return match ($field) {
            'service_scope' => \App\Enums\ServiceScope::tryFrom((string) $value),
            default => null,
        };
    }

    /**
     * Log an activity explicitly
     */
    public static function log(
        int $projectId,
        string $eventType,
        string $title,
        ?string $description = null,
        ?array $properties = null,
        ?int $userId = null
    ): ProjectActivityLog {
        return ProjectActivityLog::create([
            'project_id' => $projectId,
            'user_id' => $userId ?? auth()->id(),
            'event_type' => $eventType,
            'title' => $title,
            'description' => $description,
            'properties' => $properties,
        ]);
    }

    /**
     * Log model changes automatically (Diff between old and new attributes)
     */
    public static function logModelChange(
        Model $model,
        string $action, // created, updated, deleted
        ?int $explicitProjectId = null,
        ?string $customTitle = null
    ): ?ProjectActivityLog {
        $projectId = $explicitProjectId ?? self::extractProjectId($model);
        if (!$projectId) {
            return null;
        }

        $userId = auth()->id();
        $modelName = class_basename($model);
        $entityTitle = self::getEntityArabicName($modelName);

        $changes = [];
        $old = [];
        $new = [];

        $ignoredFields = ['created_at', 'updated_at', 'deleted_at', 'remember_token', 'password'];

        if ($action === 'updated') {
            $dirty = $model->getDirty();
            foreach ($dirty as $key => $newValue) {
                if (in_array($key, $ignoredFields, true)) {
                    continue;
                }

                $oldValue = $model->getOriginal($key);
                if ($oldValue == $newValue) {
                    continue;
                }

                $old[$key] = $oldValue;
                $new[$key] = $newValue;
                $changes[$key] = [
                    'label' => self::getFieldLabel($key),
                    'old' => self::formatValue($key, $oldValue),
                    'new' => self::formatValue($key, $newValue),
                ];
            }

            if (empty($changes)) {
                return null;
            }

            $recordIdentifier = self::getRecordIdentifier($model);
            $title = $customTitle ?? "تعديل {$entityTitle}: {$recordIdentifier}";
            $description = "تم تعديل عدد " . count($changes) . " من الحقول في {$entityTitle}.";
            $eventType = 'update';
        } elseif ($action === 'created') {
            $attributes = $model->getAttributes();
            foreach ($attributes as $key => $val) {
                if (in_array($key, $ignoredFields, true) || $val === null) {
                    continue;
                }
                $new[$key] = $val;
                $changes[$key] = [
                    'label' => self::getFieldLabel($key),
                    'old' => null,
                    'new' => self::formatValue($key, $val),
                ];
            }

            $recordIdentifier = self::getRecordIdentifier($model);
            $title = $customTitle ?? "إنشاء {$entityTitle} جديد: {$recordIdentifier}";
            $description = "تمت إضافة سجل جديد بنجاح إلى المشروع.";
            $eventType = 'create';
        } elseif ($action === 'deleted') {
            $recordIdentifier = self::getRecordIdentifier($model);
            $title = $customTitle ?? "حذف {$entityTitle}: {$recordIdentifier}";
            $description = "تم حذف السجل من المشروع.";
            $eventType = 'delete';
        } else {
            $title = $customTitle ?? "عملية على {$entityTitle}";
            $description = null;
            $eventType = $action;
        }

        return ProjectActivityLog::create([
            'project_id' => $projectId,
            'user_id' => $userId,
            'event_type' => $eventType,
            'title' => $title,
            'description' => $description,
            'properties' => [
                'model' => $modelName,
                'model_id' => $model->getKey(),
                'action' => $action,
                'changes' => $changes,
                'old' => $old,
                'new' => $new,
            ],
        ]);
    }

    protected static function extractProjectId(Model $model): ?int
    {
        if ($model instanceof Project) {
            return $model->id;
        }

        if (isset($model->project_id)) {
            return $model->project_id;
        }

        if ($model instanceof ProjectPhase) {
            return $model->project_id;
        }

        if ($model instanceof ProjectSubPhase) {
            return $model->phase?->project_id ?? $model->project_phase_id ? ProjectPhase::find($model->project_phase_id)?->project_id : null;
        }

        if ($model instanceof SubPhaseSubmission) {
            return $model->subPhase?->phase?->project_id;
        }

        return null;
    }

    protected static function getEntityArabicName(string $modelName): string
    {
        return match ($modelName) {
            'Project' => 'المشروع',
            'ProjectPhase' => 'المرحلة الرئيسية',
            'ProjectSubPhase' => 'البند التنفيذي الداخلي',
            'SubPhaseSubmission' => 'تسجيل إنجاز البند',
            'ProjectExpense' => 'المصروف / الفاتورة',
            'ClientPayment' => 'دفعة العميل',
            'Contract' => 'العقد',
            default => $modelName,
        };
    }

    protected static function getRecordIdentifier(Model $model): string
    {
        return $model->name ?? $model->title ?? $model->project_code ?? ("# " . $model->getKey());
    }
}
