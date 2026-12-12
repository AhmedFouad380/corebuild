<?php

namespace App\Models;

use App\Enums\MaterialRequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * A request for materials from the site. Written by MaterialSupplyService: lines can only
 * change while it is a draft; from approval on, its status follows the purchase orders.
 */
class MaterialRequest extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'budget_line_id',
        'project_sub_phase_id',
        'needed_by_date',
        'notes',
        'requested_by',
    ];

    protected $casts = [
        'status' => MaterialRequestStatus::class,
        'needed_by_date' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'over_budget' => 'boolean',
        'auto_generated' => 'boolean',
        'engineer_reminded_at' => 'datetime',
        'admin_reminded_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected static function booted(): void
    {
        static::creating(function (MaterialRequest $request) {
            $request->requested_by ??= auth()->id();
        });

        static::created(function (MaterialRequest $request) {
            $request->forceFill(['number' => 'MR-'.str_pad((string) $request->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
        });

        // A new date is a new deadline: its purchase reminders go out again.
        static::saving(function (MaterialRequest $request) {
            if ($request->exists && $request->isDirty('needed_by_date')) {
                $request->engineer_reminded_at = null;
                $request->admin_reminded_at = null;
            }
        });

        static::saving(function (MaterialRequest $request) {
            if ($request->exists && $request->isDirty(['project_id', 'budget_line_id', 'needed_by_date', 'notes'])
                && $request->getOriginal('status') !== MaterialRequestStatus::Draft) {
                throw BusinessRuleException::locked('طلب التوريد اتبعت خلاص، ومينفعش يتعدل.');
            }

            if ($request->budget_line_id && $request->isDirty(['budget_line_id', 'project_id'])) {
                $line = BudgetLine::whereKey($request->budget_line_id)->where('project_id', $request->project_id)->first();

                if (! $line) {
                    throw BusinessRuleException::locked('بند الميزانية المختار مش تبع مشروع الطلب.');
                }

                $request->project_sub_phase_id = $line->project_sub_phase_id;
            }
        });

        static::deleting(function (MaterialRequest $request) {
            if ($request->status !== MaterialRequestStatus::Draft) {
                throw BusinessRuleException::locked('مينفعش تمسح طلب توريد اتبعت. تقدر تلغيه.');
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function subPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialRequestItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function purchaseOrderItems(): HasManyThrough
    {
        return $this->hasManyThrough(PurchaseOrderItem::class, MaterialRequestItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** Estimated value: quantity × estimated price of every line. */
    public function estimatedTotal(): float
    {
        return round($this->items->sum(fn (MaterialRequestItem $item) => $item->estimatedTotal()), 2);
    }

    /**
     * Something was ordered for it on a purchase order that is not cancelled (or that
     * delivered before being cancelled).
     */
    public function hasOrders(): bool
    {
        return $this->items->contains(fn (MaterialRequestItem $item) => $item->orderedQuantity() > 0);
    }

    /**
     * From approval on, the status follows the orders: approved (something left to order),
     * ordered, partially received, received.
     */
    public function refreshStatus(): void
    {
        if (! $this->status->isApproved()) {
            return;
        }

        $items = $this->items()->get();
        $received = $items->sum(fn (MaterialRequestItem $item) => $item->receivedQuantity());

        $status = match (true) {
            $items->isNotEmpty() && $items->every(fn (MaterialRequestItem $item) => $item->receivedQuantity() + 0.0005 >= (float) $item->quantity) => MaterialRequestStatus::Received,
            $received > 0 => MaterialRequestStatus::PartiallyReceived,
            $items->isNotEmpty() && $items->every(fn (MaterialRequestItem $item) => $item->remainingToOrder() <= 0) => MaterialRequestStatus::Ordered,
            default => MaterialRequestStatus::Approved,
        };

        if ($status !== $this->status) {
            $this->forceFill(['status' => $status])->saveQuietly();
        }
    }
}
