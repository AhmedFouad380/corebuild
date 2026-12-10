<?php

namespace App\Models;

use App\Enums\TakeoffOpeningKind;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A door, window or open passage of a takeoff space. Its area is deducted from the walls of
 * its space and, for a door between two spaces, from the other space too. `count` is per
 * instance of its space. With a work item it also adds the door/window itself to the quantities.
 */
class TakeoffOpening extends Model
{
    protected $fillable = [
        'takeoff_space_id',
        'other_space_id',
        'work_item_id',
        'code',
        'kind',
        'width',
        'height',
        'sill_height',
        'count',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'kind' => TakeoffOpeningKind::class,
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'sill_height' => 'decimal:2',
        'count' => 'integer',
    ];

    protected static function booted(): void
    {
        // Any change to the takeoff cancels its two approvals (TakeoffApprovalService).
        $invalidate = fn (TakeoffOpening $opening) => \App\Services\TakeoffApprovalService::invalidate($opening->space?->project_id ?? TakeoffSpace::whereKey($opening->takeoff_space_id)->value('project_id'));
        static::saved($invalidate);
        static::deleted($invalidate);

        static::saving(function (TakeoffOpening $opening) {
            if ((float) $opening->width <= 0 || (float) $opening->height <= 0) {
                throw BusinessRuleException::locked('عرض وارتفاع الفتحة لازم يكونوا أكبر من صفر.');
            }

            if ((int) $opening->count < 1) {
                $opening->count = 1;
            }

            $opening->sill_height = max(0, (float) $opening->sill_height);

            if ($opening->other_space_id === null) {
                return;
            }

            if ((int) $opening->other_space_id === (int) $opening->takeoff_space_id) {
                $opening->other_space_id = null;

                return;
            }

            $own = TakeoffSpace::query()->whereKey($opening->takeoff_space_id)->value('project_id');
            $other = TakeoffSpace::query()->whereKey($opening->other_space_id)->value('project_id');

            if ($own === null || (int) $own !== (int) $other) {
                throw BusinessRuleException::locked('الأوضة التانية للباب لازم تكون في نفس المشروع.');
            }
        });
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(TakeoffSpace::class, 'takeoff_space_id');
    }

    public function otherSpace(): BelongsTo
    {
        return $this->belongsTo(TakeoffSpace::class, 'other_space_id');
    }

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class)->withTrashed();
    }
}
