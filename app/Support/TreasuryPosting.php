<?php

namespace App\Support;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;

/**
 * The treasury movement a source document (expense, payment, payroll...) should have
 * in its current state. The ledger compares it with what is already posted.
 */
final readonly class TreasuryPosting
{
    public function __construct(
        public int $treasuryId,
        public TreasuryTransactionType $type,
        public TransactionDirection $direction,
        public float $amount,
        public string $title,
        public ?string $description = null,
        public ?int $projectId = null,
        public ?string $paymentReference = null,
        public ?string $receiptFile = null,
        public ?int $createdBy = null,
    ) {}
}
