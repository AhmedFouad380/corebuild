<?php

namespace App\Models;

use App\Enums\CraftsmanTrade;
use App\Enums\MaterialUnit;
use App\Enums\ProjectType;
use App\Enums\WorkSection;
use Illuminate\Database\Eloquent\Builder;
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
        'section',
        'project_types',
        'unit',
        'labor_rate',
        'daily_output',
        'sub_phase_template_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'trade' => CraftsmanTrade::class,
        'section' => WorkSection::class,
        'project_types' => 'array',
        'unit' => MaterialUnit::class,
        'labor_rate' => 'decimal:2',
        'daily_output' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function materials(): HasMany
    {
        return $this->hasMany(WorkItemMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Items for a project type; an item with no types applies to every type.
     */
    public function scopeForProjectType(Builder $query, ProjectType|string|null $type): Builder
    {
        $type = $type instanceof ProjectType ? $type->value : $type;

        if (blank($type)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereJsonContains('project_types', $type)
            ->orWhereNull('project_types')
            ->orWhereJsonLength('project_types', 0));
    }

    public function appliesTo(ProjectType|string $type): bool
    {
        $type = $type instanceof ProjectType ? $type->value : $type;

        return empty($this->project_types) || in_array($type, $this->project_types, true);
    }

    public function subPhaseTemplate(): BelongsTo
    {
        return $this->belongsTo(SubPhaseTemplate::class);
    }
}
