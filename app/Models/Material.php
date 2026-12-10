<?php

namespace App\Models;

use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A material in the price book.
 *
 * current_price / current_price_source / current_price_at are a cache of the latest
 * material_prices row (by recorded_at). They only change through a MaterialPrice being
 * recorded or deleted, so every price the system ever used stays in the history.
 * A current_price given when creating a material is recorded as its first manual price.
 */
class Material extends Model
{
    use SoftDeletes;

    private const PRICE_CACHE = ['current_price', 'current_price_source', 'current_price_at'];

    protected $fillable = [
        'name',
        'code',
        'expense_category_id',
        'unit',
        'brand',
        'specification',
        'current_price',
        'price_risk_percent',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'unit' => MaterialUnit::class,
        'current_price' => 'decimal:2',
        'current_price_source' => MaterialPriceSource::class,
        'current_price_at' => 'datetime',
        'price_risk_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    private ?float $initialPrice = null;

    protected static function booted(): void
    {
        static::creating(function (Material $material) {
            $price = $material->getAttribute('current_price');
            $material->initialPrice = $price !== null && (float) $price > 0 ? (float) $price : null;

            foreach (self::PRICE_CACHE as $attribute) {
                $material->setAttribute($attribute, null);
            }
        });

        static::created(function (Material $material) {
            if ($material->initialPrice !== null) {
                $material->prices()->create([
                    'unit_price' => $material->initialPrice,
                    'source' => MaterialPriceSource::Manual,
                    'notes' => 'السعر الافتتاحي عند إضافة الخامة',
                ]);

                $material->refreshCurrentPrice();
            }
        });

        // The price cache is written with saveQuietly() by refreshCurrentPrice(); a normal
        // save (the edit form) can never change it.
        static::updating(function (Material $material) {
            foreach (self::PRICE_CACHE as $attribute) {
                if ($material->isDirty($attribute)) {
                    $material->setAttribute($attribute, $material->getRawOriginal($attribute));
                }
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(MaterialPrice::class);
    }

    public function latestPrice(): HasOne
    {
        return $this->hasOne(MaterialPrice::class)->ofMany(['recorded_at' => 'max', 'id' => 'max']);
    }

    /**
     * Re-derives the cached current price from the newest price in the history.
     */
    public function refreshCurrentPrice(): void
    {
        $latest = $this->prices()->orderByDesc('recorded_at')->orderByDesc('id')->first();

        $this->forceFill([
            'current_price' => $latest?->unit_price,
            'current_price_source' => $latest?->source,
            'current_price_at' => $latest?->recorded_at,
        ])->saveQuietly();
    }

    public function isPriceStale(): bool
    {
        return $this->current_price_at === null
            || $this->current_price_at->lt(now()->subDays(static::staleAfterDays()));
    }

    public function scopeStalePrice(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNull('current_price_at')
            ->orWhere('current_price_at', '<', now()->subDays(static::staleAfterDays())));
    }

    public static function staleAfterDays(): int
    {
        return (int) config('materials.price_stale_after_days', 30);
    }
}
