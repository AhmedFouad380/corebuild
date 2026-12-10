<?php

namespace App\Models;

use App\Enums\TakeoffSpaceType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Support\TakeoffCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A space of the takeoff form (a room, a corridor, or "general" for project-wide lines):
 * its dimensions, the finishes of its surfaces (items) and its doors and windows (openings).
 * `count` repeats identical spaces; every quantity is multiplied by it.
 */
class TakeoffSpace extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'name',
        'type',
        'count',
        'length',
        'width',
        'height',
        'area',
        'perimeter',
        'source',
        'drawing_analysis_id',
        'reviewed_at',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'type' => TakeoffSpaceType::class,
        'count' => 'integer',
        'length' => 'decimal:2',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'area' => 'decimal:2',
        'perimeter' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Any change to the takeoff cancels its two approvals (TakeoffApprovalService).
        $invalidate = fn (TakeoffSpace $space) => \App\Services\TakeoffApprovalService::invalidate($space->project_id);
        static::saved($invalidate);
        static::deleted($invalidate);

        static::saving(function (TakeoffSpace $space) {
            foreach (['length', 'width', 'height', 'area', 'perimeter'] as $field) {
                if ($space->{$field} !== null && (float) $space->{$field} < 0) {
                    throw BusinessRuleException::locked('أبعاد الأوضة لا يمكن أن تكون سالبة.');
                }
            }

            if ((int) $space->count < 1) {
                $space->count = 1;
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** A space drafted by Claude that the engineer hasn't confirmed yet: it doesn't count. */
    public function isUnreviewedDraft(): bool
    {
        return $this->source === 'ai' && $this->reviewed_at === null;
    }

    /** Spaces that count in the quantities: entered by hand, or AI drafts the engineer confirmed. */
    public function scopeCounted(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($q) => $q->where('source', '!=', 'ai')->orWhereNotNull('reviewed_at'));
    }

    public function drawingAnalysis(): BelongsTo
    {
        return $this->belongsTo(DrawingAnalysis::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TakeoffSpaceItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function openings(): HasMany
    {
        return $this->hasMany(TakeoffOpening::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Doors entered in a neighbouring space that open into this one. */
    public function sharedOpenings(): HasMany
    {
        return $this->hasMany(TakeoffOpening::class, 'other_space_id');
    }

    /** Floor area of one instance of the space. */
    public function floorArea(): float
    {
        return TakeoffCalculator::floorArea($this->attributesForCalculator());
    }

    /** Perimeter of one instance of the space. */
    public function perimeterLength(): float
    {
        return TakeoffCalculator::perimeter($this->attributesForCalculator());
    }

    /**
     * @return array{length: mixed, width: mixed, height: mixed, area: mixed, perimeter: mixed, count: int}
     */
    public function attributesForCalculator(): array
    {
        return [
            'length' => $this->length,
            'width' => $this->width,
            'height' => $this->height,
            'area' => $this->area,
            'perimeter' => $this->perimeter,
            'count' => (int) $this->count,
        ];
    }
}
