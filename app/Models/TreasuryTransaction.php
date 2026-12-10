<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TransactionStatus;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TreasuryTransaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'treasury_id',
        'created_by',
        'approved_by',
        'transaction_number',
        'transaction_type',
        'type',
        'status',
        'amount',
        'balance_before',
        'balance_after',
        'transaction_date',
        'title',
        'description',
        'project_id',
        'sourceable_type',
        'sourceable_id',
        'counterpart_treasury_id',
        'payment_reference',
        'receipt_file',
        'reversal_of_id',
        'reversed_at',
    ];

    protected $casts = [
        'transaction_type' => TreasuryTransactionType::class,
        'type' => TransactionDirection::class,
        'status' => TransactionStatus::class,
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'transaction_date' => 'date',
        'reversed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($trx) {
            // Final number is derived from the id after insert, so two concurrent postings
            // can never get the same number.
            if (empty($trx->transaction_number)) {
                $trx->transaction_number = 'TMP-' . Str::uuid();
            }
            if (empty($trx->created_by) && auth()->check()) {
                $trx->created_by = auth()->id();
            }
        });

        static::created(function ($trx) {
            if (str_starts_with($trx->transaction_number, 'TMP-')) {
                $trx->transaction_number = 'TRX-' . $trx->created_at->format('Ym') . '-' . str_pad((string) $trx->id, 5, '0', STR_PAD_LEFT);
                $trx->saveQuietly();
            }
        });

        // The ledger is append-only. Corrections go through TreasuryLedger::reverse(),
        // which writes with saveQuietly() and so does not hit these guards.
        static::updating(fn () => throw BusinessRuleException::immutableLedger());
        static::deleting(fn () => throw BusinessRuleException::immutableLedger());
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    public function counterpartTreasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class, 'counterpart_treasury_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sourceable(): MorphTo
    {
        return $this->morphTo();
    }
}
