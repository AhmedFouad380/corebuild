<?php

namespace App\Models;

use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a material one unit of a work item consumes, before waste
 * (e.g. 0.2 bag of tile adhesive per m², plus 5% waste).
 */
class WorkItemMaterial extends Model
{
    protected $fillable = [
        'work_item_id',
        'material_id',
        'quantity_per_unit',
        'waste_percent',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'quantity_per_unit' => 'decimal:4',
        'waste_percent' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (WorkItemMaterial $line) {
            if ((float) $line->quantity_per_unit <= 0) {
                throw BusinessRuleException::locked('معدل استهلاك الخامة يجب أن يكون أكبر من صفر.');
            }

            if ((float) $line->waste_percent < 0 || (float) $line->waste_percent > 100) {
                throw BusinessRuleException::locked('نسبة الهالك يجب أن تكون بين 0 و 100%.');
            }
        });
    }

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }
}
