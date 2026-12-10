<?php

namespace App\Models;

use App\Enums\MaterialUnit;
use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invoice line: material (optional) x quantity x unit price.
 *
 * The expense's amount is the sum of its lines (ProjectExpense::syncAmountFromItems(), called
 * once after all lines are saved, so intermediate states never reach the treasury).
 * Lines of approved expenses feed the material price history.
 */
class ProjectExpenseItem extends Model
{
    protected $fillable = [
        'budget_line_id',
        'purchase_order_item_id',
        'project_expense_id',
        'material_id',
        'description',
        'quantity',
        'unit',
        'unit_price',
        'total',
        'sort_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit' => MaterialUnit::class,
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (ProjectExpenseItem $item) {
            if ((float) $item->quantity <= 0) {
                throw BusinessRuleException::locked('كمية سطر الفاتورة يجب أن تكون أكبر من صفر.');
            }

            if ((float) $item->unit_price < 0) {
                throw BusinessRuleException::locked('سعر الوحدة في سطر الفاتورة لا يمكن أن يكون سالباً.');
            }

            if ($item->material_id && ($material = Material::withTrashed()->find($item->material_id))) {
                $item->unit ??= $material->unit;
                $item->description = filled($item->description) ? $item->description : $material->name;
            }

            $item->total = static::lineTotal($item->quantity, $item->unit_price);

            if ($item->budget_line_id && $item->isDirty('budget_line_id')
                && ! BudgetLine::whereKey($item->budget_line_id)->where('project_id', $item->expense?->project_id)->exists()) {
                throw BusinessRuleException::locked('بند الميزانية المختار مش تبع مشروع الفاتورة.');
            }

            if ($item->purchase_order_item_id && $item->isDirty('purchase_order_item_id')
                && ! PurchaseOrderItem::whereKey($item->purchase_order_item_id)
                    ->whereHas('order', fn ($query) => $query->where('project_id', $item->expense?->project_id))
                    ->exists()) {
                throw BusinessRuleException::locked('سطر أمر الشراء المختار مش تبع مشروع الفاتورة.');
            }
        });

        static::saved(fn (ProjectExpenseItem $item) => $item->expense?->syncInvoicePrices());
        static::deleted(fn (ProjectExpenseItem $item) => $item->expense?->syncInvoicePrices());
    }

    /**
     * quantity x unit price, rounded to the piastre.
     */
    public static function lineTotal(mixed $quantity, mixed $unitPrice): float
    {
        return round((float) $quantity * (float) $unitPrice, 2);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'project_expense_id')->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function budgetLine()
    {
        return $this->belongsTo(BudgetLine::class);
    }
}
