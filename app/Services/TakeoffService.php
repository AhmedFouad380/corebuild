<?php

namespace App\Services;

use App\Enums\TakeoffSpaceType;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\TakeoffOpening;
use App\Models\TakeoffSpace;
use App\Models\WorkItem;
use App\Support\TakeoffCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns a project's takeoff form (spaces, finishes, openings) into work item quantities, and
 * pushes the ones the engineer approves into the project's items.
 */
class TakeoffService
{
    /**
     * Every work item the takeoff measures, with its total and where it comes from.
     *
     * @return Collection<int, array{work_item: WorkItem, quantity: float, lines: list<array{label: string, detail: string, quantity: float}>}>
     */
    public function compute(Project $project): Collection
    {
        // AI drafts count only once the engineer confirms them, and so do their shared doors
        $spaces = $project->takeoffSpaces()
            ->counted()
            ->with([
                'items.workItem',
                'openings.workItem',
                'sharedOpenings' => fn ($q) => $q->whereHas('space', fn ($space) => $space->counted()),
                'sharedOpenings.space',
            ])
            ->get();

        $rows = [];
        $add = function (WorkItem $workItem, string $label, string $detail, float $quantity) use (&$rows) {
            if ($quantity <= 0) {
                return;
            }

            $rows[$workItem->id] ??= ['work_item' => $workItem, 'quantity' => 0.0, 'lines' => []];
            $rows[$workItem->id]['quantity'] = round($rows[$workItem->id]['quantity'] + $quantity, 3);
            $rows[$workItem->id]['lines'][] = ['label' => $label, 'detail' => $detail, 'quantity' => $quantity];
        };

        foreach ($spaces as $space) {
            $attributes = $space->attributesForCalculator();
            $openings = $this->openingsAffecting($space);
            $label = $space->name.($space->count > 1 ? " ×{$space->count}" : '');

            foreach ($space->items as $line) {
                if (! $line->workItem) {
                    continue;
                }

                $quantity = TakeoffCalculator::lineQuantity($attributes, [
                    'basis' => $line->basis,
                    'from_height' => $line->from_height,
                    'to_height' => $line->to_height,
                    'quantity' => $line->quantity,
                ], $openings);

                $add($line->workItem, $label, TakeoffCalculator::describe(['basis' => $line->basis, 'from_height' => $line->from_height, 'to_height' => $line->to_height]), $quantity);
            }

            foreach ($space->openings as $opening) {
                if (! $opening->workItem) {
                    continue;
                }

                $quantity = TakeoffCalculator::openingQuantity($opening->only(['width', 'height', 'count']), $opening->workItem->unit, (int) $space->count);
                $detail = trim(($opening->code ? $opening->code.' · ' : '').TakeoffCalculator::format((float) $opening->width).'×'.TakeoffCalculator::format((float) $opening->height));

                $add($opening->workItem, $label, $detail, $quantity);
            }
        }

        return collect($rows)
            ->sortBy(fn (array $row) => [$row['work_item']->section?->order() ?? 999, $row['work_item']->name])
            ->values()
            ->keyBy(fn (array $row) => $row['work_item']->id);
    }

    /**
     * The takeoff next to the project's current items.
     *
     * @return Collection<int, array{work_item: WorkItem, quantity: float, lines: list<array>, current: ?float, matches: int, status: string}>
     *                                                                                                                                         status: new (not in the project yet) | changed | same | ambiguous (more than one project item uses this work item)
     */
    public function comparison(Project $project): Collection
    {
        $existing = $project->items()->whereNotNull('work_item_id')->get(['id', 'work_item_id', 'quantity'])->groupBy('work_item_id');

        return $this->compute($project)->map(function (array $row) use ($existing) {
            $items = $existing->get($row['work_item']->id, collect());
            $current = $items->count() === 1 ? (float) $items->first()->quantity : null;

            $row['matches'] = $items->count();
            $row['current'] = $current;
            $row['status'] = match (true) {
                $items->isEmpty() => 'new',
                $items->count() > 1 => 'ambiguous',
                round($current, 3) === round($row['quantity'], 3) => 'same',
                default => 'changed',
            };

            return $row;
        });
    }

    /**
     * Brings every project item in line with the takeoff: adds the new ones, updates changed
     * quantities. Runs when the takeoff is approved, so the estimate is issued from it.
     *
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function applyAll(Project $project): array
    {
        $ids = $this->comparison($project)
            ->filter(fn (array $row) => in_array($row['status'], ['new', 'changed', 'ambiguous'], true))
            ->keys()
            ->all();

        return $this->apply($project, $ids);
    }

    /**
     * Adds or updates the project's items for the chosen work items with the takeoff quantities.
     * A work item already used by several project items is skipped (the engineer splits it by hand).
     *
     * @param  list<int|string>  $workItemIds
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function apply(Project $project, array $workItemIds): array
    {
        $ids = array_map('intval', $workItemIds);
        $rows = $this->comparison($project)->only($ids);
        $result = ['added' => 0, 'updated' => 0, 'skipped' => []];
        $items = app(ProjectItemsService::class);

        DB::transaction(function () use ($project, $rows, &$result, $items) {
            foreach ($rows as $row) {
                if ($row['status'] === 'ambiguous') {
                    $result['skipped'][] = $row['work_item']->name;

                    continue;
                }

                if ($row['status'] === 'new') {
                    $item = $items->addFromCatalog($project, $row['work_item'], $row['quantity']);
                    $item->update(['notes' => collect($row['lines'])->pluck('label')->unique()->join('، ')]);
                    $result['added']++;

                    continue;
                }

                if ($row['status'] === 'changed') {
                    ProjectItem::query()
                        ->where('project_id', $project->id)
                        ->where('work_item_id', $row['work_item']->id)
                        ->first()
                        ?->update(['quantity' => $row['quantity']]);
                    $result['updated']++;
                }
            }
        });

        return $result;
    }

    /**
     * Doors and windows that cut this space's walls, with how many of each there are across
     * every instance of the space (own openings) or of the neighbouring space (shared doors).
     *
     * @return list<array{kind: mixed, width: float, height: float, sill_height: float, total: int}>
     */
    public function openingsAffecting(TakeoffSpace $space): array
    {
        $own = $space->openings->map(fn (TakeoffOpening $opening) => [
            'kind' => $opening->kind,
            'width' => (float) $opening->width,
            'height' => (float) $opening->height,
            'sill_height' => (float) $opening->sill_height,
            'total' => (int) $opening->count * (int) $space->count,
        ]);

        $shared = $space->sharedOpenings->map(fn (TakeoffOpening $opening) => [
            'kind' => $opening->kind,
            'width' => (float) $opening->width,
            'height' => (float) $opening->height,
            'sill_height' => (float) $opening->sill_height,
            'total' => (int) $opening->count * (int) ($opening->space?->count ?? 1),
        ]);

        return $own->concat($shared)->values()->all();
    }

    /**
     * The usual finishes of a space type as form rows (catalog items that exist and are active).
     *
     * @return list<array{work_item_id: int, basis: string, from_height: ?float, to_height: ?float, quantity: ?float}>
     */
    public function presetRows(TakeoffSpaceType $type, ?Project $project = null): array
    {
        $lines = $type->presetLines();
        $ids = WorkItem::query()
            ->where('is_active', true)
            ->when($project, fn ($q) => $q->forProjectType($project->project_type))
            ->whereIn('code', array_column($lines, 'code'))
            ->pluck('id', 'code');

        return collect($lines)
            ->filter(fn (array $line) => $ids->has($line['code']))
            ->map(fn (array $line) => [
                'work_item_id' => $ids[$line['code']],
                'basis' => $line['basis']->value,
                'from_height' => $line['from_height'] ?? null,
                'to_height' => $line['to_height'] ?? null,
                'quantity' => $line['quantity'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Copies a space with its finishes and openings ("same as bedroom 1").
     */
    public function duplicate(TakeoffSpace $space, ?string $name = null): TakeoffSpace
    {
        return DB::transaction(function () use ($space, $name) {
            // fillable only: the table loads the space with counts that aren't columns
            $copy = new TakeoffSpace($space->only($space->getFillable()));
            $copy->source = 'manual';
            $copy->name = $name ?? $space->name.' (نسخة)';
            $copy->sort_order = (int) TakeoffSpace::query()->where('project_id', $space->project_id)->max('sort_order') + 1;
            $copy->save();

            foreach ($space->items as $line) {
                $copy->items()->create($line->only(['work_item_id', 'basis', 'from_height', 'to_height', 'quantity', 'notes', 'sort_order']));
            }

            foreach ($space->openings as $opening) {
                $copy->openings()->create($opening->only(['other_space_id', 'work_item_id', 'code', 'kind', 'width', 'height', 'sill_height', 'count', 'notes', 'sort_order']));
            }

            return $copy;
        });
    }
}
