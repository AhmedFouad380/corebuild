<?php

namespace App\Models;

use App\Enums\CraftsmanTrade;
use App\Enums\MaterialUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A standard work item of the catalog, priced per unit ("ceramic floor tiling" per m²):
 * the materials one unit consumes (WorkItemMaterial) plus the labor rate.
 * Its cost is never stored: WorkItemCosting prices it from today's material prices.
 */
class WorkItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'trade',
        'unit',
        'labor_rate',
        'sub_phase_template_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'trade' => CraftsmanTrade::class,
        'unit' => MaterialUnit::class,
        'labor_rate' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function materials(): HasMany
    {
        return $this->hasMany(WorkItemMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    public function subPhaseTemplate(): BelongsTo
    {
        return $this->belongsTo(SubPhaseTemplate::class);
    }
}
