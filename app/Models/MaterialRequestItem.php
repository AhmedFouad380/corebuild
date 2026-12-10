<?php

namespace App\Models;

use App\Enums\MaterialRequestStatus;
use App\Enums\MaterialUnit;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialRequestItem extends Model
{
    private const EDITABLE = ['material_id', 'budget_line_id', 'description', 'quantity', 'unit', 'estimated_unit_price'];

    protected $fillable = [
        'material_request_id',
        'material_id',
        'budget_line_id',
        'description',
        'quantity',
        'unit',
        'estimated_unit_price',
        'sort_order',
    ];

    protected $casts = [
        'unit' => MaterialUnit::class,
        'quantity' => 'decimal:3',
        'estimated_unit_price' => 'decimal:2',
        'budget_quantity' => 'decimal:3',
        'budget_quantity_remaining' => 'decimal:3',
    ];

    protected static function booted(): void
    {
        static::saving(function (MaterialRequestItem $item) {
            $request = $item->request;

            if ($request && $request->status !== MaterialRequestStatus::Draft && $item->isDirty(self::EDITABLE)) {
                throw BusinessRuleException::locked('طلب التوريد اتبعت خلاص، ومينفعش سطوره تتعدل.');
            }

            if ((float) $item->quantity <= 0) {
                throw BusinessRuleException::locked('الكمية المطلوبة لازم تكون أكبر من صفر.');
            }

            if ($item->material_id && ($material = Material::withTrashed()->find($item->material_id))) {
                $item->unit ??= $material->unit;
                $item->description = filled($item->description) ? $item->description : $material->name;
            }

            if (blank($item->description)) {
                throw BusinessRuleException::locked('اكتب اسم الخامة المطلوبة.');
            }

            $item->budget_line_id ??= $request?->budget_line_id;

            if ($item->budget_line_id && $item->isDirty('budget_line_id')
                && ! BudgetLine::whereKey($item->budget_line_id)->where('project_id', $request?->project_id)->exists()) {
                throw BusinessRuleException::locked('بند الميزانية المختار مش تبع مشروع الطلب.');
            }
        });

        static::deleting(function (MaterialRequestItem $item) {
            if ($item->request && $item->request->status !== MaterialRequestStatus::Draft) {
                throw BusinessRuleException::locked('طلب التوريد اتبعت خلاص، ومينفعش سطوره تتمسح.');
            }
        });
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function estimatedTotal(): float
    {
        return round((float) $this->quantity * (float) $this->estimated_unit_price, 2);
    }

    /**
     * Quantity on purchase orders: whole lines of live orders (drafts included, so the same
     * line is not ordered twice) and what cancelled orders delivered before being cancelled.
     */
    public function orderedQuantity(): float
    {
        return round($this->purchaseOrderItems()->with('order')->get()
            ->sum(fn (PurchaseOrderItem $line) => $line->order?->status === PurchaseOrderStatus::Cancelled
                ? (float) $line->received_quantity
                : (float) $line->quantity), 3);
    }

    public function receivedQuantity(): float
    {
        return round((float) $this->purchaseOrderItems()->sum('received_quantity'), 3);
    }

    public function remainingToOrder(): float
    {
        return max(0.0, round((float) $this->quantity - $this->orderedQuantity(), 3));
    }

    /** Asked for more than the estimate left of this material on its budget line. */
    public function exceedsBudgetQuantity(): bool
    {
        return $this->budget_quantity_remaining !== null
            && (float) $this->quantity > (float) $this->budget_quantity_remaining + 0.0005;
    }
}
