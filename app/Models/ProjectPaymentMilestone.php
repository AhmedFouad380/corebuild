<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An amount due before a stage of the project can start (site visit fee, design fee
 * installments...). Collecting it posts a design fee receipt to the chosen treasury: it is
 * company revenue, never part of the client's custody balance (ClientPayment).
 */
class ProjectPaymentMilestone extends Model
{
    use BelongsToVisibleProject, LogsProjectActivity, PostsToTreasury, SoftDeletes;

    public const PAYMENT_METHODS = [
        'cash' => 'نقدي / كاش',
        'bank_transfer' => 'تحويل بنكي',
        'cheque' => 'شيك',
        'online' => 'دفع إلكتروني',
    ];

    protected $fillable = [
        'project_id',
        'project_sub_phase_id',
        'title',
        'amount',
        'is_site_visit',
        'sort_order',
        'paid_at',
        'treasury_id',
        'payment_method',
        'payment_reference',
        'receipt_attachment',
        'received_by',
        'override_by',
        'override_at',
        'override_reason',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_site_visit' => 'boolean',
        'sort_order' => 'integer',
        'paid_at' => 'date',
        'override_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (ProjectPaymentMilestone $milestone) {
            if ((float) $milestone->amount <= 0) {
                throw BusinessRuleException::locked('مبلغ الدفعة لازم يكون أكبر من صفر.');
            }

            if ($milestone->project_sub_phase_id !== null) {
                $projectId = ProjectSubPhase::query()
                    ->join('project_phases', 'project_phases.id', '=', 'project_sub_phases.project_phase_id')
                    ->where('project_sub_phases.id', $milestone->project_sub_phase_id)
                    ->value('project_phases.project_id');

                if ((int) $projectId !== (int) $milestone->project_id) {
                    throw BusinessRuleException::locked('المرحلة المختارة مش تبع المشروع ده.');
                }
            }

            if ($milestone->paid_at !== null && $milestone->treasury_id === null) {
                throw BusinessRuleException::locked('اختار الخزينة اللي الدفعة اتحصّلت فيها.');
            }
        });

        static::deleting(function (ProjectPaymentMilestone $milestone) {
            if ($milestone->isPaid()) {
                throw BusinessRuleException::locked('الدفعة دي متحصّلة. الغي التحصيل الأول لو عايز تمسحها.');
            }
        });
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function treasury()
    {
        return $this->belongsTo(Treasury::class);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function overrider()
    {
        return $this->belongsTo(User::class, 'override_by');
    }

    /** Unpaid and not overridden: the stage it belongs to is still held back. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('paid_at')->whereNull('override_at');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isOverridden(): bool
    {
        return ! $this->isPaid() && $this->override_at !== null;
    }

    /** @return array{0: string, 1: string} label and color */
    public function statusBadge(): array
    {
        return match (true) {
            $this->isPaid() => ['متحصّلة', 'success'],
            $this->isOverridden() => ['مستحقة (المرحلة اتفتحت باستثناء)', 'warning'],
            default => ['مستحقة', 'danger'],
        };
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if (! $this->isPaid() || empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::DesignFeeReceipt,
            direction: TransactionDirection::Inflow,
            amount: (float) $this->amount,
            title: "تحصيل دفعة [{$this->title}] لمشروع [{$this->project?->name}]",
            description: $this->notes,
            projectId: $this->project_id,
            paymentReference: $this->payment_reference,
            receiptFile: $this->receipt_attachment,
            createdBy: $this->received_by,
        );
    }
}
