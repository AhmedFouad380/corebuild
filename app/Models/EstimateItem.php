<?php

namespace App\Models;

use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EstimateItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'section' => WorkSection::class,
        'unit' => MaterialUnit::class,
        'quantity' => 'decimal:3',
        'materials_total' => 'decimal:2',
        'labor_total' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'months_until_start' => 'decimal:1',
        'suggested_risk_percent' => 'decimal:2',
        'risk_percent' => 'decimal:2',
        'risk_overridden' => 'boolean',
        'risk_amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'client_total' => 'decimal:2',
    ];

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function projectItem(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(EstimateItemMaterial::class);
    }

    /**
     * Price per unit as the client sees it.
     */
    public function clientUnitPrice(): float
    {
        return (float) $this->quantity > 0 ? round((float) $this->client_total / (float) $this->quantity, 2) : 0.0;
    }
}
