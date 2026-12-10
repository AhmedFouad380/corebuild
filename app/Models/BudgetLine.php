<?php

namespace App\Models;

use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of the project budget (from an approved estimate item). Written only by
 * ProjectBudgetService; the actual spend is computed from the expenses linked to it.
 */
class BudgetLine extends Model
{
    use BelongsToVisibleProject;

    protected $guarded = ['id'];

    protected $casts = [
        'section' => WorkSection::class,
        'unit' => MaterialUnit::class,
        'quantity' => 'decimal:3',
        'materials_budget' => 'decimal:2',
        'labor_budget' => 'decimal:2',
        'cost_budget' => 'decimal:2',
        'contingency_budget' => 'decimal:2',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function estimateItem(): BelongsTo
    {
        return $this->belongsTo(EstimateItem::class);
    }

    public function projectItem(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class);
    }

    public function subPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function craftsman(): BelongsTo
    {
        return $this->belongsTo(Craftsman::class)->withTrashed();
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function expenseItems(): HasMany
    {
        return $this->hasMany(ProjectExpenseItem::class);
    }
}
