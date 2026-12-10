<?php

namespace App\Models;

use App\Enums\MaterialPriceSource;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One observed price of a material (an approved invoice line, a supplier quote, a market
 * check or a manual update).
 *
 * The history is append-only: a price can't be edited, and a wrong manual price is fixed
 * by deleting it or recording a newer one. Invoice prices follow their invoice and can't be
 * deleted from here. Every change refreshes the material's cached current price.
 */
class MaterialPrice extends Model
{
    protected $fillable = [
        'material_id',
        'unit_price',
        'source',
        'supplier_id',
        'supplier_name',
        'project_id',
        'project_expense_id',
        'project_expense_item_id',
        'recorded_at',
        'recorded_by',
        'notes',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'source' => MaterialPriceSource::class,
        'recorded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (MaterialPrice $price) {
            if ((float) $price->unit_price <= 0) {
                throw BusinessRuleException::locked('سعر الخامة يجب أن يكون أكبر من صفر.');
            }

            $price->recorded_at ??= now();
            $price->recorded_by ??= auth()->id();

            if ($price->supplier_id && blank($price->supplier_name)) {
                $price->supplier_name = Supplier::withTrashed()->find($price->supplier_id)?->name;
            }
        });

        static::created(fn (MaterialPrice $price) => $price->material?->refreshCurrentPrice());

        static::updating(function () {
            throw BusinessRuleException::immutablePriceHistory();
        });

        static::deleting(function (MaterialPrice $price) {
            if ($price->source === MaterialPriceSource::Invoice) {
                throw BusinessRuleException::invoicePriceLocked();
            }
        });

        static::deleted(fn (MaterialPrice $price) => $price->material?->refreshCurrentPrice());
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'project_expense_id');
    }

    public function expenseItem(): BelongsTo
    {
        return $this->belongsTo(ProjectExpenseItem::class, 'project_expense_item_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
