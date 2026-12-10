<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\ProjectItemMaterial;
use App\Models\ProjectSubPhase;
use App\Models\WorkItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds a project's bill of quantities from the work items catalog.
 */
class ProjectItemsService
{
    /**
     * Adds a catalog item to the project with a copy of its materials at today's prices.
     */
    public function addFromCatalog(Project $project, WorkItem $workItem, float $quantity = 0, ?int $craftsmanId = null): ProjectItem
    {
        return DB::transaction(function () use ($project, $workItem, $quantity, $craftsmanId) {
            $workItem->loadMissing('materials.material');

            $item = $project->items()->create([
                'work_item_id' => $workItem->id,
                'project_sub_phase_id' => $this->suggestSubPhaseId($project, $workItem),
                'craftsman_id' => $craftsmanId,
                'section' => $workItem->section,
                'name' => $workItem->name,
                'unit' => $workItem->unit,
                'quantity' => $quantity,
                'labor_rate' => (float) ($workItem->labor_rate ?? 0),
                'sort_order' => (int) $project->items()->max('sort_order') + 1,
            ]);

            foreach ($workItem->materials as $line) {
                $item->materials()->create([
                    'material_id' => $line->material_id,
                    'quantity_per_unit' => $line->quantity_per_unit,
                    'waste_percent' => $line->waste_percent,
                    'notes' => $line->notes,
                    'sort_order' => $line->sort_order,
                ]);
            }

            return $item->fresh();
        });
    }

    /**
     * The project sub-phase cloned from the work item's template sub-phase (same name), if any.
     */
    public function suggestSubPhaseId(Project $project, WorkItem $workItem): ?int
    {
        $templateName = $workItem->subPhaseTemplate?->name;

        if ($templateName === null) {
            return null;
        }

        return ProjectSubPhase::query()
            ->whereHas('phase', fn ($q) => $q->where('project_id', $project->id))
            ->where('name', $templateName)
            ->value('id');
    }

    /**
     * Re-prices every material line of the project at today's prices. Returns the lines changed.
     */
    public function refreshPrices(Project $project): int
    {
        $changed = 0;

        DB::transaction(function () use ($project, &$changed) {
            ProjectItemMaterial::query()
                ->whereIn('project_item_id', $project->items()->select('id'))
                ->with(['material', 'item'])
                ->get()
                ->each(function (ProjectItemMaterial $line) use (&$changed) {
                    $price = $line->material?->current_price;

                    if ($price === null || (string) $price === (string) $line->unit_price) {
                        return;
                    }

                    $line->unit_price = $price;
                    $line->price_at = $line->material->current_price_at;
                    $line->save();
                    $changed++;
                });
        });

        return $changed;
    }

    /**
     * Every material the project needs, summed across its items.
     *
     * @return Collection<int, array{material: Material, quantity: float, unit_price: ?float, total: float, current_price: ?float, items: list<string>}>
     */
    public function materialsSummary(Project $project): Collection
    {
        return ProjectItemMaterial::query()
            ->whereIn('project_item_id', $project->items()->select('id'))
            ->with(['material', 'item:id,name'])
            ->get()
            ->groupBy('material_id')
            ->map(function (Collection $lines) {
                $quantity = round($lines->sum(fn ($line) => (float) $line->quantity), 3);
                $total = $lines->sum(fn ($line) => (int) round((float) $line->total * 100)) / 100;
                $material = $lines->first()->material;

                return [
                    'material' => $material,
                    'quantity' => $quantity,
                    'unit_price' => $quantity > 0 ? round($total / $quantity, 2) : ($lines->first()->unit_price !== null ? (float) $lines->first()->unit_price : null),
                    'total' => $total,
                    'current_price' => $material?->current_price !== null ? (float) $material->current_price : null,
                    'items' => $lines->map(fn ($line) => $line->item?->name)->filter()->unique()->values()->all(),
                ];
            })
            ->sortBy(fn (array $row) => $row['material']?->name)
            ->values();
    }
}
