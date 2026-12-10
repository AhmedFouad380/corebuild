<?php

namespace App\Models\Concerns;

use App\Models\TreasuryTransaction;
use App\Services\TreasuryLedger;
use App\Support\TreasuryPosting;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A document that moves money in or out of a treasury.
 *
 * The model describes the posting it needs in its current state (toTreasuryPosting), and
 * the ledger keeps the treasury in sync after every save, delete and restore.
 */
trait PostsToTreasury
{
    abstract public function toTreasuryPosting(): ?TreasuryPosting;

    public static function bootPostsToTreasury(): void
    {
        static::saved(fn ($model) => $model->syncTreasury());
        static::deleted(fn ($model) => $model->syncTreasury());

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($model) => $model->syncTreasury());
        }
    }

    public function syncTreasury(): void
    {
        app(TreasuryLedger::class)->sync($this);
    }

    public function treasuryTransactions(): MorphMany
    {
        return $this->morphMany(TreasuryTransaction::class, 'sourceable');
    }
}
