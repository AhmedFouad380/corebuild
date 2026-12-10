<?php

namespace App\Services;

use App\Models\Material;
use App\Models\WorkItem;
use App\Models\WorkItemMaterial;

/**
 * Prices a work item from today's material prices:
 *
 *   material quantity = item quantity x rate per unit x (1 + waste %)
 *   materials         = sum(material quantity x material current price)
 *   labor             = item quantity x labor rate
 *
 * Money is summed in piastres. Materials without a price count as zero and are reported
 * in missing_prices, so a cost is never silently understated.
 */
class WorkItemCosting
{
    /**
     * @return array{
     *     quantity: float,
     *     materials: list<array{material: ?Material, name: string, unit: ?string, quantity_per_unit: float, waste_percent: float, quantity: float, unit_price: ?float, is_stale: bool, total: float}>,
     *     materials_total: float, labor_rate: float, labor_total: float, total: float, unit_cost: float,
     *     missing_prices: int, stale_prices: int
     * }
     */
    public function forWorkItem(WorkItem $workItem, float $quantity = 1): array
    {
        $workItem->loadMissing('materials.material');

        $lines = $workItem->materials->map(fn (WorkItemMaterial $line) => [
            'material' => $line->material,
            'quantity_per_unit' => (float) $line->quantity_per_unit,
            'waste_percent' => (float) $line->waste_percent,
        ])->all();

        return $this->calculate($lines, (float) $workItem->labor_rate, $quantity);
    }

    /**
     * Same as forWorkItem() for unsaved form state: lines carry material_id instead of a model.
     *
     * @param  array<array{material_id?: mixed, quantity_per_unit?: mixed, waste_percent?: mixed}>  $formLines
     */
    public function forFormState(array $formLines, mixed $laborRate, float $quantity = 1): array
    {
        $ids = collect($formLines)->pluck('material_id')->filter()->unique()->all();
        $materials = Material::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

        $lines = collect($formLines)
            ->filter(fn (array $line) => filled($line['material_id'] ?? null))
            ->map(fn (array $line) => [
                'material' => $materials->get($line['material_id']),
                'quantity_per_unit' => (float) ($line['quantity_per_unit'] ?? 0),
                'waste_percent' => (float) ($line['waste_percent'] ?? 0),
            ])
            ->values()
            ->all();

        return $this->calculate($lines, (float) $laborRate, $quantity);
    }

    /**
     * @param  list<array{material: ?Material, quantity_per_unit: float, waste_percent: float}>  $lines
     */
    public function calculate(array $lines, float $laborRate, float $quantity = 1): array
    {
        $materials = [];
        $materialsCents = 0;
        $missing = 0;
        $stale = 0;

        foreach ($lines as $line) {
            /** @var Material|null $material */
            $material = $line['material'];
            $needed = round($quantity * $line['quantity_per_unit'] * (1 + $line['waste_percent'] / 100), 3);
            $price = $material?->current_price !== null ? (float) $material->current_price : null;
            $isStale = $material === null || $material->isPriceStale();
            $cents = $price === null ? 0 : (int) round($needed * $price * 100);

            $missing += $price === null ? 1 : 0;
            $stale += ($price !== null && $isStale) ? 1 : 0;
            $materialsCents += $cents;

            $materials[] = [
                'material' => $material,
                'name' => $material?->name ?? '—',
                'unit' => $material?->unit?->shortLabel(),
                'quantity_per_unit' => $line['quantity_per_unit'],
                'waste_percent' => $line['waste_percent'],
                'quantity' => $needed,
                'unit_price' => $price,
                'is_stale' => $isStale,
                'total' => $this->money($cents),
            ];
        }

        $laborCents = (int) round($quantity * $laborRate * 100);
        $totalCents = $materialsCents + $laborCents;

        return [
            'quantity' => $quantity,
            'materials' => $materials,
            'materials_total' => $this->money($materialsCents),
            'labor_rate' => $laborRate,
            'labor_total' => $this->money($laborCents),
            'total' => $this->money($totalCents),
            'unit_cost' => $quantity > 0 ? round($totalCents / 100 / $quantity, 2) : 0.0,
            'missing_prices' => $missing,
            'stale_prices' => $stale,
        ];
    }

    private function money(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
