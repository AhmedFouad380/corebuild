<?php

namespace App\Models;

use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A work item of a project's bill of quantities ("بنود المشروع"): quantity, craftsman and its
 * own copy of the materials it needs (ProjectItemMaterial), priced when added.
 *
 * labor_total = quantity x labor_rate, materials_total = sum of the material lines,
 * total = both. Changing the quantity recomputes the material quantities.
 */
class ProjectItem extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'work_item_id',
        'project_sub_phase_id',
        'craftsman_id',
        'section',
        'name',
        'unit',
        'quantity',
        'labor_rate',
        'notes',
        'sort_order',
        'planned_start',
        'duration_days',
        'depends_on_id',
    ];

    protected $casts = [
        'section' => WorkSection::class,
        'unit' => MaterialUnit::class,
        'quantity' => 'decimal:3',
        'labor_rate' => 'decimal:2',
        'labor_total' => 'decimal:2',
        'materials_total' => 'decimal:2',
        'total' => 'decimal:2',
        'planned_start' => 'date',
        'duration_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (ProjectItem $item) {
            if ((float) $item->quantity < 0) {
                throw \App\Exceptions\BusinessRuleException::locked('كمية البند لا يمكن أن تكون سالبة.');
            }

            $laborCents = (int) round((float) $item->quantity * (float) $item->labor_rate * 100);
            $item->labor_total = $laborCents / 100;
            $item->total = ((int) round((float) $item->materials_total * 100) + $laborCents) / 100;
        });

        // A changed schedule (or quantity) is no longer the approved one.
        static::saved(function (ProjectItem $item) {
            if ($item->wasChanged(['planned_start', 'duration_days', 'depends_on_id', 'quantity'])) {
                \App\Services\DetailedScheduleService::unapprove($item->project_id);
            }
        });

        static::saved(function (ProjectItem $item) {
            if ($item->wasChanged('quantity')) {
                $item->materials()->get()->each(fn (ProjectItemMaterial $line) => $line->setRelation('item', $item)->save());
            }
        });
    }

    /**
     * Re-sums the material lines into materials_total / total (no events).
     */
    public function refreshTotals(): void
    {
        $materialsCents = $this->materials()->get(['total'])
            ->sum(fn ($line) => (int) round((float) $line->total * 100));

        $this->forceFill([
            'materials_total' => $materialsCents / 100,
            'total' => ($materialsCents + (int) round((float) $this->labor_total * 100)) / 100,
        ])->saveQuietly();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class)->withTrashed();
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_id');
    }

    /** The day after the last working day, or null before scheduling. */
    public function plannedEnd(): ?\Carbon\CarbonInterface
    {
        return $this->planned_start?->copy()->addDays((int) $this->duration_days);
    }

    public function subPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function craftsman(): BelongsTo
    {
        return $this->belongsTo(Craftsman::class)->withTrashed();
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ProjectItemMaterial::class)->orderBy('sort_order')->orderBy('id');
    }
}
