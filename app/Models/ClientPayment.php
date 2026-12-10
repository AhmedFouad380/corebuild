<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientPayment extends Model
{
    use SoftDeletes, LogsProjectActivity, PostsToTreasury, BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'contract_id',
        'client_id',
        'treasury_id',
        'received_by',
        'payment_reference',
        'amount',
        'payment_date',
        'payment_method',
        'bank_reference',
        'notes',
        'receipt_attachment',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function ($payment) {
            if (empty($payment->received_by)) {
                $payment->received_by = auth()->id() ?? 1;
            }
            if (empty($payment->treasury_id)) {
                $custodyTreasury = Treasury::getClientCustodyTreasury();
                if ($custodyTreasury) {
                    $payment->treasury_id = $custodyTreasury->id;
                }
            }
        });

        static::saved(function ($payment) {
            if ($payment->project) {
                $payment->project->recalculateFinancials();
            }
        });

        static::deleted(function ($payment) {
            if ($payment->project) {
                $payment->project->recalculateFinancials();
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

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if (empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::ClientAdvanceDeposit,
            direction: TransactionDirection::Inflow,
            amount: (float) $this->amount,
            title: "استلام دفعة عهدة لمشروع [{$this->project?->name}] - سند {$this->payment_reference}",
            description: $this->notes,
            projectId: $this->project_id,
            paymentReference: $this->bank_reference ?? $this->payment_reference,
            receiptFile: $this->receipt_attachment,
            createdBy: $this->received_by,
        );
    }
}
