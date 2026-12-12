<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class EmployeeAdvance extends Model
{
    use GuardsStatusPermissions, HasFactory, PostsToTreasury, SoftDeletes;

    public const DISBURSED_STATUSES = ['disbursed', 'completed'];

    protected $fillable = [
        'employee_id',
        'treasury_id',
        'created_by',
        'approved_by',
        'advance_number',
        'amount',
        'request_date',
        'disbursement_date',
        'reason',
        'repayment_type',
        'installments_count',
        'monthly_installment',
        'first_deduction_date',
        'paid_amount',
        'remaining_amount',
        'status',
        'approved_at',
        'rejection_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'monthly_installment' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'request_date' => 'date',
        'disbursement_date' => 'date',
        'first_deduction_date' => 'date',
        'approved_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($advance) {
            // Final number is derived from the id after insert (see created), so it can't collide.
            if (empty($advance->advance_number)) {
                $advance->advance_number = 'TMP-'.Str::uuid();
            }
            if (empty($advance->created_by) && auth()->check()) {
                $advance->created_by = auth()->id();
            }
            if (empty($advance->treasury_id)) {
                $mainTreasury = Treasury::getCompanyMainTreasury();
                if ($mainTreasury) {
                    $advance->treasury_id = $mainTreasury->id;
                }
            }
            if ($advance->remaining_amount === null || $advance->remaining_amount == 0) {
                $advance->remaining_amount = $advance->amount - ($advance->paid_amount ?? 0);
            }
        });

        static::created(function ($advance) {
            if (str_starts_with($advance->advance_number, 'TMP-')) {
                $advance->advance_number = 'ADV-'.$advance->created_at->format('Ym').'-'.str_pad((string) $advance->id, 4, '0', STR_PAD_LEFT);
                $advance->saveQuietly();
            }
        });

        // Once installments have been repaid, the money side of the advance is locked:
        // reversing it would leave the repayments without a disbursement.
        static::updating(function ($advance) {
            if ($advance->isDirty(['amount', 'treasury_id']) || ($advance->isDirty('status') && ! in_array($advance->status, static::DISBURSED_STATUSES, true))) {
                if ($advance->hasSettledInstallments()) {
                    throw BusinessRuleException::locked("لا يمكن تعديل مبلغ أو خزينة أو حالة السلفة [{$advance->advance_number}] بعد سداد أقساط منها.");
                }
            }
        });

        static::deleting(function ($advance) {
            if ($advance->hasSettledInstallments()) {
                throw BusinessRuleException::locked("لا يمكن حذف السلفة [{$advance->advance_number}] بعد سداد أقساط منها.");
            }
        });
    }

    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AdvanceInstallment::class, 'employee_advance_id');
    }

    /**
     * Generate or regenerate installments schedule
     */
    public function generateInstallments(): void
    {
        $this->installments()->delete();

        $count = max(1, (int) $this->installments_count);
        $installmentAmount = round($this->amount / $count, 2);
        $startDate = $this->first_deduction_date ?? ($this->disbursement_date ?? now());

        $accumulated = 0;
        for ($i = 1; $i <= $count; $i++) {
            $dueDate = Carbon::parse($startDate)->copy()->addMonthsNoOverflow($i - 1)->startOfMonth();

            // Adjust last installment for rounding differences
            $curAmount = ($i === $count) ? ($this->amount - $accumulated) : $installmentAmount;
            $accumulated += $curAmount;

            $this->installments()->create([
                'installment_number' => $i,
                'due_date' => $dueDate,
                'amount' => $curAmount,
                'status' => 'pending',
            ]);
        }
    }

    /**
     * Recalculate paid and remaining amounts
     */
    public function recalculateBalance(): void
    {
        $paid = $this->installments()->whereIn('status', ['deducted_from_payroll', 'paid_manually'])->sum('amount');
        $this->paid_amount = $paid;
        $this->remaining_amount = max(0, $this->amount - $paid);

        if ($this->remaining_amount <= 0 && $this->amount > 0) {
            $this->status = 'completed';
        } elseif ($this->status === 'completed' && $this->remaining_amount > 0) {
            $this->status = 'disbursed';
        }

        $this->saveQuietly();
    }

    public function hasSettledInstallments(): bool
    {
        return $this->exists
            && $this->installments()->whereIn('status', ['deducted_from_payroll', 'paid_manually'])->exists();
    }

    protected static function statusPermissions(): array
    {
        return [
            'approved' => 'approve_advances',
            'disbursed' => 'approve_advances',
        ];
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if (! in_array($this->status, static::DISBURSED_STATUSES, true) || empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::AdvanceDisbursement,
            direction: TransactionDirection::Outflow,
            amount: (float) $this->amount,
            title: "صرف سلفة للموظف [{$this->employee?->name}] - سند {$this->advance_number}",
            description: "سبب السلفة: {$this->reason}",
            createdBy: $this->approved_by ?? $this->created_by,
        );
    }
}
