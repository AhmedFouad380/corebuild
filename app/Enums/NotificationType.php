<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Every kind of notification the system sends: its name in the notification centre, its group,
 * its default level and icon. A new kind of notification is a new case here.
 */
enum NotificationType: string implements HasLabel
{
    // Design
    case DesignSentToClient = 'design.sent';
    case DesignApproved = 'design.approved';
    case DesignChangesRequested = 'design.changes_requested';
    case DesignExtraRevisionRequested = 'design.extra_revision';

    // Drawing analysis (Claude)
    case DrawingAnalysisCompleted = 'analysis.completed';
    case DrawingAnalysisFailed = 'analysis.failed';

    // Takeoff and estimate
    case TakeoffAwaitingOtherSide = 'takeoff.awaiting_other_side';
    case TakeoffApproved = 'takeoff.approved';
    case TakeoffApprovalRevoked = 'takeoff.revoked';
    case EstimateIssued = 'estimate.issued';
    case EstimateSentToClient = 'estimate.sent';
    case EstimateApproved = 'estimate.approved';
    case EstimateRevisionRequested = 'estimate.revision_requested';
    case EstimateRejected = 'estimate.rejected';

    // Execution
    case SubPhaseSubmitted = 'execution.submitted';

    // Money and supply
    case ExpensePendingReview = 'expense.pending_review';
    case MaterialRequestSubmitted = 'supply.request_submitted';
    case MaterialRequestOverBudget = 'supply.over_budget';
    case SupplyRequestsGenerated = 'supply.generated';
    case SupplyPurchaseDue = 'supply.purchase_due';
    case CraftsmanPaymentDue = 'craftsmen.payment_due';
    case CustodyRunningLow = 'accounts.custody_low';

    public function getLabel(): string
    {
        return match ($this) {
            self::DesignSentToClient => 'تصميم اتبعت للعميل',
            self::DesignApproved => 'العميل وافق على تصميم',
            self::DesignChangesRequested => 'العميل طلب تعديل على تصميم',
            self::DesignExtraRevisionRequested => 'طلب تعديل زيادة عن المجاني',
            self::DrawingAnalysisCompleted => 'تحليل رسومات خلص',
            self::DrawingAnalysisFailed => 'تحليل رسومات فشل',
            self::TakeoffAwaitingOtherSide => 'الحصر مستني اعتماد الجهة التانية',
            self::TakeoffApproved => 'الحصر اتعتمد',
            self::TakeoffApprovalRevoked => 'اعتماد الحصر اتلغى',
            self::EstimateIssued => 'مقايسة اتصدرت',
            self::EstimateSentToClient => 'مقايسة اتبعتت للعميل',
            self::EstimateApproved => 'العميل وافق على المقايسة',
            self::EstimateRevisionRequested => 'العميل طلب تعديل المقايسة',
            self::EstimateRejected => 'العميل رفض المقايسة',
            self::SubPhaseSubmitted => 'رفع إنجاز على بند',
            self::ExpensePendingReview => 'مصروف مستني مراجعة',
            self::MaterialRequestSubmitted => 'طلب توريد مستني اعتماد',
            self::MaterialRequestOverBudget => 'توريد فوق المقدّر',
            self::SupplyRequestsGenerated => 'طلبات توريد اتعملت من الجدول',
            self::SupplyPurchaseDue => 'خامات لازم تتشترى',
            self::CraftsmanPaymentDue => 'دفعة صنايعي مستحقة',
            self::CustodyRunningLow => 'عهدة العميل قربت تخلص',
        };
    }

    public function group(): string
    {
        return match (true) {
            str_starts_with($this->value, 'design.') => 'التصميم',
            str_starts_with($this->value, 'analysis.') => 'تحليل الرسومات',
            str_starts_with($this->value, 'takeoff.'), str_starts_with($this->value, 'estimate.') => 'الحصر والمقايسة',
            str_starts_with($this->value, 'execution.') => 'التنفيذ',
            default => 'الماليات والتوريد',
        };
    }

    public function level(): NotificationLevel
    {
        return match ($this) {
            self::DrawingAnalysisFailed, self::MaterialRequestOverBudget, self::EstimateRejected => NotificationLevel::Urgent,
            self::DesignApproved, self::DrawingAnalysisCompleted, self::EstimateApproved => NotificationLevel::Info,
            default => NotificationLevel::Action,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::DesignSentToClient, self::DesignApproved, self::DesignChangesRequested, self::DesignExtraRevisionRequested => 'heroicon-o-paint-brush',
            self::DrawingAnalysisCompleted, self::DrawingAnalysisFailed => 'heroicon-o-sparkles',
            self::TakeoffAwaitingOtherSide, self::TakeoffApproved, self::TakeoffApprovalRevoked => 'heroicon-o-square-3-stack-3d',
            self::EstimateIssued, self::EstimateSentToClient, self::EstimateApproved, self::EstimateRevisionRequested, self::EstimateRejected => 'heroicon-o-document-check',
            self::SubPhaseSubmitted => 'heroicon-o-wrench-screwdriver',
            self::ExpensePendingReview => 'heroicon-o-banknotes',
            self::MaterialRequestSubmitted, self::MaterialRequestOverBudget, self::SupplyRequestsGenerated, self::SupplyPurchaseDue => 'heroicon-o-truck',
            self::CraftsmanPaymentDue => 'heroicon-o-user-group',
            self::CustodyRunningLow => 'heroicon-o-wallet',
        };
    }

    /** @return array<string, array<string, string>> group => [value => label], for filters */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::cases() as $case) {
            $groups[$case->group()][$case->value] = $case->getLabel();
        }

        return $groups;
    }
}
