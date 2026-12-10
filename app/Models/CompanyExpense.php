<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyExpense extends Model
{
    use HasFactory, SoftDeletes, PostsToTreasury, GuardsStatusPermissions;

    protected $fillable = [
        'company_expense_category_id',
        'treasury_id',
        'created_by',
        'approved_by',
        'expense_number',
        'title',
        'description',
        'amount',
        'expense_date',
        'payment_method',
        'paid_to',
        'invoice_number',
        'receipt_file',
        'status',
        'approved_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date',
        'approved_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($expense) {
            // Final number is derived from the id after insert (see created), so it can't collide.
            if (empty($expense->expense_number)) {
                $expense->expense_number = 'TMP-' . \Illuminate\Support\Str::uuid();
            }
            if (empty($expense->created_by) && auth()->check()) {
                $expense->created_by = auth()->id();
            }
            if (empty($expense->treasury_id)) {
                $mainTreasury = Treasury::getCompanyMainTreasury();
                if ($mainTreasury) {
                    $expense->treasury_id = $mainTreasury->id;
                }
            }
        });

        static::created(function ($expense) {
            if (str_starts_with($expense->expense_number, 'TMP-')) {
                $expense->expense_number = 'CEXP-' . $expense->created_at->format('Ym') . '-' . str_pad((string) $expense->id, 4, '0', STR_PAD_LEFT);
                $expense->saveQuietly();
            }
        });

        static::saving(function ($expense) {
            if (! $expense->exists && blank($expense->status)) {
                $expense->status = static::userCanSetStatus('approved') ? 'approved' : 'pending_approval';
            }

            if ($expense->isDirty('status') && $expense->status === 'approved' && empty($expense->approved_by)) {
                $expense->approved_by = auth()->id();
                $expense->approved_at = now();
            }
        });
    }

    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CompanyExpenseCategory::class, 'company_expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected static function statusPermissions(): array
    {
        return ['approved' => 'approve_company_expenses'];
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if ($this->status !== 'approved' || empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::CompanyExpense,
            direction: TransactionDirection::Outflow,
            amount: (float) $this->amount,
            title: "صرف مصروف عام للشركة - {$this->title}",
            description: "الجهة: {$this->paid_to} | التصنيف: {$this->category?->name}",
            paymentReference: $this->invoice_number,
            receiptFile: $this->receipt_file,
            createdBy: $this->approved_by ?? $this->created_by,
        );
    }
}
