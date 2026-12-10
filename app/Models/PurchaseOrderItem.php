<?php

namespace App\Models;

use App\Enums\MaterialUnit;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of a purchase order. received_quantity is the sum of its receipt lines (written by
 * MaterialSupplyService); invoiced figures come from the supplier invoice lines pointing at it.
 */
class PurchaseOrderItem extends Model
{
    private const EDITABLE = ['material_id', 'budget_line_id', 'description', 'quantity', 'unit', 'unit_price', 'material_request_item_id'];

    protected $fillable = [
        'purchase_order_id',
        'material_request_item_id',
        'material_id',
        'budget_line_id',
        'description',
        'quantity',
        'unit',
        'unit_price',
        'sort_order',
    ];

    protected $casts = [
        'unit' => MaterialUnit::class,
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
        'received_quantity' => 'decimal:3',
    ];

    protected static function booted(): void
    {
        static::saving(function (PurchaseOrderItem $item) {
            $order = $item->order;

            if ($order && $order->status !== PurchaseOrderStatus::Draft && $item->isDirty(self::EDITABLE)) {
                throw BusinessRuleException::locked('أمر الشراء اتبعت للمورد، ومينفعش سطوره تتعدل.');
            }

            if ((float) $item->quantity <= 0) {
                throw BusinessRuleException::locked('كمية سطر أمر الشراء لازم تكون أكبر من صفر.');
            }

            if ((float) $item->unit_price < 0) {
                throw BusinessRuleException::locked('سعر الوحدة في أمر الشراء مينفعش يكون سالب.');
            }

            if ($item->material_request_item_id && $item->isDirty('material_request_item_id')) {
                $requestItem = MaterialRequestItem::with('request')->find($item->material_request_item_id);

                if (! $requestItem || $requestItem->request?->project_id !== $order?->project_id || ! $requestItem->request->status->isApproved()) {
                    throw BusinessRuleException::locked('سطر طلب التوريد ده مش معتمد أو مش تبع مشروع أمر الشراء.');
                }

                $item->material_id ??= $requestItem->material_id;
                $item->budget_line_id ??= $requestItem->budget_line_id;
                $item->unit ??= $requestItem->unit;
                $item->description = filled($item->description) ? $item->description : $requestItem->description;
            }

            if ($item->material_id && ($material = Material::withTrashed()->find($item->material_id))) {
                $item->unit ??= $material->unit;
                $item->description = filled($item->description) ? $item->description : $material->name;
            }

            if (blank($item->description)) {
                throw BusinessRuleException::locked('اكتب اسم الخامة في سطر أمر الشراء.');
            }

            if ($item->budget_line_id && $item->isDirty('budget_line_id')) {
                $line = BudgetLine::whereKey($item->budget_line_id)->where('project_id', $order?->project_id)->first();

                if (! $line) {
                    throw BusinessRuleException::locked('بند الميزانية المختار مش تبع مشروع أمر الشراء.');
                }

                $item->project_sub_phase_id = $line->project_sub_phase_id;
            } elseif (! $item->budget_line_id) {
                $item->project_sub_phase_id = null;
            }

            $item->total = round((float) $item->quantity * (float) $item->unit_price, 2);
        });

        static::saved(fn (PurchaseOrderItem $item) => $item->order?->recalculateTotal());
        static::deleting(function (PurchaseOrderItem $item) {
            if ($item->order && $item->order->status !== PurchaseOrderStatus::Draft) {
                throw BusinessRuleException::locked('أمر الشراء اتبعت للمورد، ومينفعش سطوره تتمسح.');
            }
        });
        static::deleted(function (PurchaseOrderItem $item) {
            $item->order?->recalculateTotal();
            $item->requestItem?->request?->refreshStatus();
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(MaterialRequestItem::class, 'material_request_item_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function subPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function receiptItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceiptItem::class);
    }

    public function expenseItems(): HasMany
    {
        return $this->hasMany(ProjectExpenseItem::class);
    }

    public function remainingToReceive(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->received_quantity, 3));
    }

    /**
     * Supplier invoice lines pointing at this line.
     *
     * @param  bool  $approvedOnly  only approved invoices (what the budget counts as spent);
     *                              otherwise every invoice that is not rejected
     * @return array{quantity: float, amount: float}
     */
    public function invoiced(bool $approvedOnly = false): array
    {
        $lines = $this->expenseItems()
            ->whereHas('expense', fn ($query) => $approvedOnly
                ? $query->where('status', 'approved')
                : $query->where('status', '!=', 'rejected'))
            ->get(['quantity', 'total']);

        return [
            'quantity' => round((float) $lines->sum('quantity'), 3),
            'amount' => round((float) $lines->sum('total'), 2),
        ];
    }

    /** What the order still holds in the budget: ordered (or, once cancelled, received) and not invoiced. */
    public function committedAmount(?float $approvedInvoicedQuantity = null): float
    {
        $status = $this->order?->status;

        if ($status === null || ! $status->commits()) {
            return 0.0;
        }

        $quantity = $status === PurchaseOrderStatus::Cancelled ? (float) $this->received_quantity : (float) $this->quantity;
        $open = max(0.0, $quantity - ($approvedInvoicedQuantity ?? $this->invoiced(true)['quantity']));

        return round($open * (float) $this->unit_price, 2);
    }
}
