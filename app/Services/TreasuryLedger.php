<?php

namespace App\Services;

use App\Enums\TransactionDirection;
use App\Enums\TransactionStatus;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\PostsToTreasury;
use App\Models\Treasury;
use App\Models\TreasuryTransaction;
use App\Support\TreasuryPosting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes a treasury balance.
 *
 * - Every movement locks the treasury row, so concurrent postings can't overwrite each other.
 * - Outflows that would push the balance below zero are refused (see config/treasury.php).
 * - Posted transactions are never edited or deleted: corrections are made with a reversal
 *   entry, so the ledger always explains the current balance.
 */
class TreasuryLedger
{
    public function post(
        Treasury|int $treasury,
        TreasuryTransactionType $type,
        float $amount,
        string $title,
        ?string $description = null,
        ?TransactionDirection $direction = null,
        ?Model $sourceable = null,
        ?int $projectId = null,
        ?int $counterpartTreasuryId = null,
        ?string $paymentReference = null,
        ?string $receiptFile = null,
        ?int $createdBy = null,
        ?int $reversalOfId = null,
    ): TreasuryTransaction {
        $amountCents = self::toCents($amount);

        if ($amountCents <= 0) {
            throw new BusinessRuleException('قيمة الحركة المالية يجب أن تكون أكبر من صفر.');
        }

        $treasuryId = $treasury instanceof Treasury ? $treasury->getKey() : $treasury;
        $direction ??= $type->isDefaultInflow() ? TransactionDirection::Inflow : TransactionDirection::Outflow;

        return DB::transaction(function () use (
            $treasuryId, $type, $amountCents, $title, $description, $direction, $sourceable,
            $projectId, $counterpartTreasuryId, $paymentReference, $receiptFile, $createdBy, $reversalOfId, $treasury
        ) {
            /** @var Treasury $locked */
            $locked = Treasury::withTrashed()->lockForUpdate()->findOrFail($treasuryId);

            $beforeCents = self::toCents((float) $locked->current_balance);
            $afterCents = $direction === TransactionDirection::Inflow
                ? $beforeCents + $amountCents
                : $beforeCents - $amountCents;

            if ($direction === TransactionDirection::Outflow && $afterCents < 0 && ! config('treasury.allow_negative_balance')) {
                throw BusinessRuleException::insufficientBalance($locked->name, $beforeCents / 100, $amountCents / 100);
            }

            $locked->current_balance = $afterCents / 100;
            $locked->saveQuietly();

            // Keep the caller's instance in sync with the database.
            if ($treasury instanceof Treasury) {
                $treasury->setRawAttributes($locked->getAttributes(), true);
            }

            return TreasuryTransaction::create([
                'treasury_id' => $locked->getKey(),
                'created_by' => $createdBy ?? auth()->id(),
                'transaction_type' => $type,
                'type' => $direction,
                'status' => TransactionStatus::Completed,
                'amount' => $amountCents / 100,
                'balance_before' => $beforeCents / 100,
                'balance_after' => $afterCents / 100,
                'transaction_date' => now(),
                'title' => $title,
                'description' => $description,
                'project_id' => $projectId,
                'sourceable_type' => $sourceable?->getMorphClass(),
                'sourceable_id' => $sourceable?->getKey(),
                'counterpart_treasury_id' => $counterpartTreasuryId,
                'payment_reference' => $paymentReference,
                'receipt_file' => $receiptFile,
                'reversal_of_id' => $reversalOfId,
            ]);
        });
    }

    /**
     * Cancel a posted transaction with an opposite entry on the same treasury.
     */
    public function reverse(TreasuryTransaction $transaction, ?string $reason = null): TreasuryTransaction
    {
        return DB::transaction(function () use ($transaction, $reason) {
            /** @var TreasuryTransaction $original */
            $original = TreasuryTransaction::lockForUpdate()->findOrFail($transaction->getKey());

            if ($original->reversed_at !== null || $original->reversal_of_id !== null) {
                throw BusinessRuleException::locked("الحركة [{$original->transaction_number}] معكوسة بالفعل أو هي قيد عكسي.");
            }

            $reversal = $this->post(
                treasury: $original->treasury_id,
                type: TreasuryTransactionType::Reversal,
                amount: (float) $original->amount,
                title: "قيد عكسي للحركة [{$original->transaction_number}] - {$original->title}",
                description: $reason,
                direction: $original->type === TransactionDirection::Inflow ? TransactionDirection::Outflow : TransactionDirection::Inflow,
                projectId: $original->project_id,
                counterpartTreasuryId: $original->counterpart_treasury_id,
                paymentReference: $original->payment_reference,
                reversalOfId: $original->getKey(),
            );

            // Link the reversal to the same source document without loading it (it may be deleted).
            $reversal->forceFill([
                'sourceable_type' => $original->sourceable_type,
                'sourceable_id' => $original->sourceable_id,
            ])->saveQuietly();

            $original->forceFill([
                'status' => TransactionStatus::Reversed,
                'reversed_at' => now(),
            ])->saveQuietly();

            $transaction->setRawAttributes($original->getAttributes(), true);

            return $reversal;
        });
    }

    /**
     * Bring the treasury in line with the current state of a source document: post what is
     * missing, and reverse what no longer matches (amount, treasury, status or deletion).
     *
     * @param  Model&PostsToTreasury  $source
     */
    public function sync(Model $source): void
    {
        DB::transaction(function () use ($source) {
            $isGone = $this->isGone($source);
            $desired = $isGone ? null : $source->toTreasuryPosting();

            $active = $this->activeTransactionsFor($source)->lockForUpdate()->get();

            if ($desired !== null && $active->count() === 1 && $this->matches($active->first(), $desired)) {
                return;
            }

            foreach ($active as $transaction) {
                $this->reverse($transaction, $isGone ? 'حذف المستند الأصلي' : 'تعديل بيانات أو حالة المستند الأصلي');
            }

            if ($desired !== null) {
                $this->post(
                    treasury: $desired->treasuryId,
                    type: $desired->type,
                    amount: $desired->amount,
                    title: $desired->title,
                    description: $desired->description,
                    direction: $desired->direction,
                    sourceable: $source,
                    projectId: $desired->projectId,
                    paymentReference: $desired->paymentReference,
                    receiptFile: $desired->receiptFile,
                    createdBy: $desired->createdBy,
                );
            }
        });
    }

    /**
     * Postings of a source document that are still in effect (not reversed, not reversals).
     */
    public function activeTransactionsFor(Model $source)
    {
        return TreasuryTransaction::query()
            ->where('sourceable_type', $source->getMorphClass())
            ->where('sourceable_id', $source->getKey())
            ->whereNull('reversal_of_id')
            ->whereNull('reversed_at');
    }

    /**
     * Whether a source document's postings match what its current state requires.
     */
    public function isInSync(Model $source): bool
    {
        $desired = $this->isGone($source) ? null : $source->toTreasuryPosting();
        $active = $this->activeTransactionsFor($source)->get();

        if ($desired === null) {
            return $active->isEmpty();
        }

        return $active->count() === 1 && $this->matches($active->first(), $desired);
    }

    private function isGone(Model $source): bool
    {
        return ! $source->exists
            || (method_exists($source, 'trashed') && $source->trashed());
    }

    private function matches(TreasuryTransaction $transaction, TreasuryPosting $desired): bool
    {
        return (int) $transaction->treasury_id === $desired->treasuryId
            && $transaction->transaction_type === $desired->type
            && $transaction->type === $desired->direction
            && self::toCents((float) $transaction->amount) === self::toCents($desired->amount);
    }

    public static function toCents(float|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
