<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An order to one supplier, for one project. Editable while a draft; sending it fixes the
 * lines and holds their money in the budget ("committed") until the supplier's invoice is
 * approved. Status changes go through MaterialSupplyService.
 */
class PurchaseOrder extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'supplier_id',
        'expected_delivery_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'status' => PurchaseOrderStatus::class,
        'expected_delivery_date' => 'date',
        'total' => 'decimal:2',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrder $order) {
            $order->created_by ??= auth()->id();
        });

        static::created(function (PurchaseOrder $order) {
            $order->forceFill(['number' => 'PO-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
        });

        static::saving(function (PurchaseOrder $order) {
            if ($order->exists && $order->isDirty(['project_id', 'supplier_id'])
                && $order->getOriginal('status') !== PurchaseOrderStatus::Draft) {
                throw BusinessRuleException::locked('أمر الشراء اتبعت للمورد، ومينفعش يتغير مورده أو مشروعه.');
            }
        });

        static::deleting(function (PurchaseOrder $order) {
            if ($order->status !== PurchaseOrderStatus::Draft) {
                throw BusinessRuleException::locked('مينفعش تمسح أمر شراء اتبعت للمورد. تقدر تلغيه.');
            }

            $order->requestIds = $order->requestIds();
        });

        static::deleted(function (PurchaseOrder $order) {
            // Its lines are gone (cascade): the requests they came from have that much left to order.
            MaterialRequest::whereIn('id', $order->requestIds)->get()->each->refreshStatus();
        });
    }

    /** @var list<int> requests to refresh after deleting */
    public array $requestIds = [];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceipt::class)->orderByDesc('received_at')->orderByDesc('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return list<int> material requests its lines came from */
    public function requestIds(): array
    {
        return MaterialRequestItem::query()
            ->whereIn('id', $this->items()->whereNotNull('material_request_item_id')->select('material_request_item_id'))
            ->distinct()
            ->pluck('material_request_id')
            ->all();
    }

    public function recalculateTotal(): void
    {
        $this->forceFill(['total' => round((float) $this->items()->sum('total'), 2)])->saveQuietly();
    }

    /** Sent orders follow their deliveries: sent → partially received → received. */
    public function refreshStatus(): void
    {
        if (! in_array($this->status, [PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received], true)) {
            return;
        }

        $items = $this->items()->get();

        $status = match (true) {
            $items->isNotEmpty() && $items->every(fn (PurchaseOrderItem $item) => $item->remainingToReceive() <= 0) => PurchaseOrderStatus::Received,
            $items->sum(fn (PurchaseOrderItem $item) => (float) $item->received_quantity) > 0 => PurchaseOrderStatus::PartiallyReceived,
            default => PurchaseOrderStatus::Sent,
        };

        if ($status !== $this->status) {
            $this->forceFill(['status' => $status])->saveQuietly();
        }
    }

    /** Received share of the ordered quantities, 0–100. */
    public function receivedPercent(): float
    {
        $items = $this->items;
        $ordered = $items->sum(fn (PurchaseOrderItem $item) => (float) $item->quantity);

        return $ordered > 0 ? round(min(100, $items->sum(fn (PurchaseOrderItem $item) => (float) $item->received_quantity) / $ordered * 100), 1) : 0.0;
    }
}
