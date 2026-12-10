<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectExpense extends Model
{
    use SoftDeletes, LogsProjectActivity, PostsToTreasury, GuardsStatusPermissions, BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'project_phase_id',
        'project_sub_phase_id',
        'expense_category_id',
        'expense_type_id',
        'treasury_id',
        'created_by',
        'title',
        'description',
        'vendor_name',
        'invoice_number',
        'expense_date',
        'amount',
        'management_fee_rate',
        'management_fee_amount',
        'total_amount_billed',
        'payment_source',
        'status',
        'approved_by',
        'approved_at',
        'invoice_receipt_file',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'management_fee_rate' => 'decimal:2',
        'management_fee_amount' => 'decimal:2',
        'total_amount_billed' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function ($expense) {
            if (empty($expense->created_by)) {
                $expense->created_by = auth()->id() ?? 1;
            }
        });

        static::saving(function ($expense) {
            // Without the approval permission, a new expense waits for review.
            if (! $expense->exists && blank($expense->status)) {
                $expense->status = static::userCanSetStatus('approved') ? 'approved' : 'pending_review';
            }

            // The fee rate field is hidden from users without view_project_financials:
            // new expenses then take the project's rate.
            if (! $expense->exists && $expense->management_fee_rate === null) {
                $expense->management_fee_rate = $expense->project?->management_fee_percentage ?? 0;
            }

            // Default treasury follows the payment source, unless one was picked explicitly.
            $isNewWithoutTreasury = ! $expense->exists && empty($expense->treasury_id);
            $sourceChanged = $expense->exists && $expense->isDirty('payment_source') && ! $expense->isDirty('treasury_id');
            if ($isNewWithoutTreasury || $sourceChanged) {
                $expense->treasury_id = static::defaultTreasuryIdFor($expense->payment_source);
            }

            if ($expense->isDirty('status') && $expense->status === 'approved' && empty($expense->approved_by)) {
                $expense->approved_by = auth()->id();
                $expense->approved_at = now();
            }
        });

        static::saving(function ($expense) {
            // Auto compute fee and total
            $rate = (float) $expense->management_fee_rate;
            $amount = (float) $expense->amount;
            $expense->management_fee_amount = round($amount * ($rate / 100), 2);
            $expense->total_amount_billed = round($amount + $expense->management_fee_amount, 2);
        });

        static::saved(function ($expense) {
            if ($expense->project) {
                $expense->project->recalculateFinancials();
            }
        });

        static::deleted(function ($expense) {
            if ($expense->project) {
                $expense->project->recalculateFinancials();
            }
        });
    }

    public function treasury()
    {
        return $this->belongsTo(Treasury::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function phase()
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function claimItems()
    {
        return $this->hasMany(ExpenseClaimItem::class);
    }

    protected static function statusPermissions(): array
    {
        return ['approved' => 'approve_expenses'];
    }

    /**
     * Client custody pays from the custody treasury, company funds from the company treasury,
     * and the supervisor's own pocket does not touch any treasury.
     */
    public static function defaultTreasuryIdFor(?string $paymentSource): ?int
    {
        return match ($paymentSource) {
            'client_custody' => Treasury::getClientCustodyTreasury()?->id,
            'company_fund' => Treasury::getCompanyMainTreasury()?->id,
            default => null,
        };
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if ($this->status !== 'approved'
            || ! in_array($this->payment_source, ['client_custody', 'company_fund'], true)
            || empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::ProjectExpensePayout,
            direction: TransactionDirection::Outflow,
            amount: (float) $this->amount,
            title: "صرف فاتورة مشروع [{$this->project?->name}] - {$this->title}",
            description: "المورد: {$this->vendor_name} | فاتورة: {$this->invoice_number}",
            projectId: $this->project_id,
            paymentReference: $this->invoice_number,
            receiptFile: $this->invoice_receipt_file,
            createdBy: $this->approved_by ?? $this->created_by,
        );
    }
}
