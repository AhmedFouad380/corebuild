<?php

namespace App\Models;

use App\Enums\TakeoffBasis;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A finish or work item of a takeoff space, and how its quantity is measured
 * (floor area, a band of the walls, the perimeter, a fixed count...).
 */
class TakeoffSpaceItem extends Model
{
    protected $fillable = [
        'takeoff_space_id',
        'work_item_id',
        'basis',
        'from_height',
        'to_height',
        'quantity',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'basis' => TakeoffBasis::class,
        'from_height' => 'decimal:2',
        'to_height' => 'decimal:2',
        'quantity' => 'decimal:3',
    ];

    protected static function booted(): void
    {
        // Any change to the takeoff cancels its two approvals (TakeoffApprovalService).
        $invalidate = fn (TakeoffSpaceItem $item) => \App\Services\TakeoffApprovalService::invalidate($item->space?->project_id ?? TakeoffSpace::whereKey($item->takeoff_space_id)->value('project_id'));
        static::saved($invalidate);
        static::deleted($invalidate);

        static::saving(function (TakeoffSpaceItem $item) {
            if ($item->basis !== TakeoffBasis::WallArea) {
                $item->from_height = null;
                $item->to_height = null;
            }

            if ($item->basis !== TakeoffBasis::Fixed) {
                $item->quantity = null;
            }

            if ($item->from_height !== null && $item->to_height !== null && (float) $item->to_height <= (float) $item->from_height) {
                throw BusinessRuleException::locked('نهاية حزام الحيطة لازم تكون أعلى من بدايته.');
            }

            if ((float) $item->quantity < 0) {
                throw BusinessRuleException::locked('الكمية لا يمكن أن تكون سالبة.');
            }
        });
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(TakeoffSpace::class, 'takeoff_space_id');
    }

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class)->withTrashed();
    }
}
