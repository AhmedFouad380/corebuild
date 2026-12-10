<?php

namespace App\Services\Takeoff;

use App\Enums\DrawingAnalysisStatus;
use App\Enums\TakeoffBasis;
use App\Enums\TakeoffOpeningKind;
use App\Enums\TakeoffSpaceType;
use App\Exceptions\BusinessRuleException;
use App\Models\DrawingAnalysis;
use App\Models\TakeoffSpace;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Facades\DB;

/**
 * Turns a completed analysis into takeoff spaces marked as unreviewed AI drafts. Anything that
 * doesn't fit (an unknown catalog code, a bad wall band) is dropped and reported, never guessed.
 */
class DrawingAnalysisImporter
{
    /**
     * @return array{spaces: int, items: int, openings: int, skipped: list<string>}
     */
    public function import(DrawingAnalysis $analysis, ?User $user = null, bool $replaceDrafts = false): array
    {
        if ($analysis->status !== DrawingAnalysisStatus::Completed) {
            throw BusinessRuleException::locked('التحليل لازم يكون خلص ولسه ما اتنقلش للاستمارة.');
        }

        $result = ['spaces' => 0, 'items' => 0, 'openings' => 0, 'skipped' => []];
        $codes = WorkItem::query()->whereNotNull('code')->pluck('id', 'code');

        DB::transaction(function () use ($analysis, $user, $replaceDrafts, $codes, &$result) {
            $project = $analysis->project;

            if ($replaceDrafts) {
                $project->takeoffSpaces()->where('source', 'ai')->whereNull('reviewed_at')->get()->each->delete();
            }

            $order = (int) $project->takeoffSpaces()->max('sort_order');
            $byRef = [];
            $pendingDoors = [];

            foreach ($analysis->draftSpaces() as $draft) {
                $type = TakeoffSpaceType::tryFrom((string) ($draft['type'] ?? '')) ?? TakeoffSpaceType::Other;
                $positive = fn ($value) => is_numeric($value) && $value > 0 ? round((float) $value, 2) : null;

                $space = $project->takeoffSpaces()->create([
                    'name' => mb_substr(trim((string) ($draft['name'] ?? '')) ?: 'أوضة', 0, 255),
                    'type' => $type,
                    'count' => max(1, (int) ($draft['count'] ?? 1)),
                    'length' => $type->hasDimensions() ? $positive($draft['length'] ?? null) : null,
                    'width' => $type->hasDimensions() ? $positive($draft['width'] ?? null) : null,
                    'height' => $type->hasDimensions() ? $positive($draft['height'] ?? null) : null,
                    'area' => $type->hasDimensions() ? $positive($draft['area'] ?? null) : null,
                    'perimeter' => $type->hasDimensions() ? $positive($draft['perimeter'] ?? null) : null,
                    'source' => 'ai',
                    'drawing_analysis_id' => $analysis->id,
                    'notes' => $this->notes($draft['notes'] ?? null, $draft['confidence'] ?? null, $draft['source_page'] ?? null),
                    'sort_order' => ++$order,
                ]);
                $result['spaces']++;

                if (filled($draft['ref'] ?? null)) {
                    $byRef[(string) $draft['ref']] = $space;
                }

                foreach ($draft['items'] ?? [] as $i => $line) {
                    $code = (string) ($line['work_item_code'] ?? '');
                    $workItemId = $codes[$code] ?? null;
                    $basis = TakeoffBasis::tryFrom((string) ($line['basis'] ?? ''));
                    $from = is_numeric($line['from_height'] ?? null) ? max(0, (float) $line['from_height']) : null;
                    $to = is_numeric($line['to_height'] ?? null) ? (float) $line['to_height'] : null;

                    if (! $workItemId || ! $basis) {
                        $result['skipped'][] = "{$space->name}: بند غير معروف ({$code})";

                        continue;
                    }

                    if ($from !== null && $to !== null && $to <= $from) {
                        $result['skipped'][] = "{$space->name}: {$code} حزام الحيطة غلط ({$from} → {$to})";

                        continue;
                    }

                    $space->items()->create([
                        'work_item_id' => $workItemId,
                        'basis' => $basis,
                        'from_height' => $from,
                        'to_height' => $to,
                        'quantity' => is_numeric($line['quantity'] ?? null) ? max(0, (float) $line['quantity']) : ($basis === TakeoffBasis::Fixed ? 0 : null),
                        'notes' => mb_substr((string) $this->notes($line['notes'] ?? null, $line['confidence'] ?? null), 0, 2000) ?: null,
                        'sort_order' => $i + 1,
                    ]);
                    $result['items']++;
                }

                foreach ($draft['openings'] ?? [] as $i => $opening) {
                    $openingCode = (string) ($opening['code'] ?? '');

                    if (! is_numeric($opening['width'] ?? null) || ! is_numeric($opening['height'] ?? null) || $opening['width'] <= 0 || $opening['height'] <= 0) {
                        $result['skipped'][] = "{$space->name}: فتحة من غير مقاس ({$openingCode})";

                        continue;
                    }

                    $kind = TakeoffOpeningKind::tryFrom((string) ($opening['kind'] ?? '')) ?? TakeoffOpeningKind::Door;
                    $created = $space->openings()->create([
                        'code' => mb_substr($openingCode, 0, 20) ?: null,
                        'kind' => $kind,
                        'width' => round((float) $opening['width'], 2),
                        'height' => round((float) $opening['height'], 2),
                        'sill_height' => is_numeric($opening['sill_height'] ?? null) ? (float) $opening['sill_height'] : ($kind === TakeoffOpeningKind::Window ? 0.9 : 0),
                        'count' => max(1, (int) ($opening['count'] ?? 1)),
                        'work_item_id' => $codes[$opening['work_item_code'] ?? ''] ?? null,
                        'notes' => mb_substr((string) ($opening['notes'] ?? ''), 0, 2000) ?: null,
                        'sort_order' => $i + 1,
                    ]);
                    $result['openings']++;

                    if (filled($opening['other_space_ref'] ?? null)) {
                        $pendingDoors[] = [$created, (string) $opening['other_space_ref']];
                    }
                }
            }

            // shared doors point at spaces that may come later in the list
            foreach ($pendingDoors as [$opening, $ref]) {
                if (isset($byRef[$ref]) && $byRef[$ref]->id !== $opening->takeoff_space_id) {
                    $opening->update(['other_space_id' => $byRef[$ref]->id]);
                } else {
                    $result['skipped'][] = "الباب {$opening->code}: الأوضة التانية ({$ref}) مش موجودة";
                }
            }

            $analysis->update([
                'status' => DrawingAnalysisStatus::Imported,
                'imported_at' => now(),
                'imported_by' => $user?->id,
            ]);
        });

        return $result;
    }

    /**
     * Confirms AI draft spaces so they count in the quantities.
     */
    public function confirm(iterable $spaces): int
    {
        $count = 0;

        foreach ($spaces as $space) {
            if ($space instanceof TakeoffSpace && $space->isUnreviewedDraft()) {
                $space->update(['reviewed_at' => now()]);
                $count++;
            }
        }

        return $count;
    }

    private function notes(?string $notes, ?string $confidence, mixed $page = null): ?string
    {
        $parts = array_filter([
            trim((string) $notes),
            match ($confidence) {
                'low' => 'ثقة منخفضة',
                'medium' => 'ثقة متوسطة',
                default => null,
            },
            is_numeric($page) ? 'صفحة '.(int) $page : null,
        ]);

        return $parts ? implode(' · ', $parts) : null;
    }
}
