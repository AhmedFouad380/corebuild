<?php

namespace App\Models;

use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A material a project item needs: quantity = item quantity x rate x (1 + waste %),
 * priced at unit_price (copied from the material's price when added or refreshed).
 */
class ProjectItemMaterial extends Model
{
    protected $fillable = [
        'project_item_id',
        'material_id',
        'quantity_per_unit',
        'waste_percent',
        'unit_price',
        'price_at',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'quantity_per_unit' => 'decimal:4',
        'waste_percent' => 'decimal:2',
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'price_at' => 'datetime',
        'total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (ProjectItemMaterial $line) {
            if ((float) $line->quantity_per_unit <= 0) {
                throw BusinessRuleException::locked('معدل استهلاك الخامة يجب أن يكون أكبر من صفر.');
            }

            if ((float) $line->waste_percent < 0 || (float) $line->waste_percent > 100) {
                throw BusinessRuleException::locked('نسبة الهالك يجب أن تكون بين 0 و 100%.');
            }

            // A line added without a price takes the material's current one.
            if ($line->unit_price === null && ($material = Material::withTrashed()->find($line->material_id))) {
                $line->unit_price = $material->current_price;
                $line->price_at = $material->current_price_at;
            } elseif ($line->isDirty('unit_price')) {
                $line->price_at ??= now();
            }

            $line->quantity = round(
                (float) $line->item?->quantity * (float) $line->quantity_per_unit * (1 + (float) $line->waste_percent / 100),
                3,
            );
            $line->total = round((float) $line->quantity * (float) $line->unit_price, 2);
        });

        static::saved(fn (ProjectItemMaterial $line) => $line->item?->refreshTotals());
        static::deleted(fn (ProjectItemMaterial $line) => $line->item?->refreshTotals());
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class, 'project_item_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }
}
