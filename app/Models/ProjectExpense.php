<?php

namespace App\Models;

use App\Enums\MaterialPriceSource;
use App\Enums\NotificationType;
use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectExpenseResource;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use App\Support\TreasuryPosting;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectExpense extends Model
{
    use BelongsToVisibleProject, GuardsStatusPermissions, LogsProjectActivity, PostsToTreasury, SoftDeletes;

    protected $fillable = [
        'budget_line_id',
        'project_id',
        'project_phase_id',
        'project_sub_phase_id',
        'expense_category_id',
        'expense_type_id',
        'treasury_id',
        'created_by',
        'title',
        'description',
        'vendor_name',
        'supplier_id',
        'purchase_order_id',
        'craftsman_id',
        'invoice_number',
        'expense_date',
        'amount',
        'management_fee_rate',
        'management_fee_amount',
        'total_amount_billed',
        'payment_source',
        'status',
        'approved_by',
        'approved_at',
        'invoice_receipt_file',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'management_fee_rate' => 'decimal:2',
        'management_fee_amount' => 'decimal:2',
        'total_amount_billed' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function ($expense) {
            if (empty($expense->created_by)) {
                $expense->created_by = auth()->id() ?? 1;
            }
        });

        static::created(function (ProjectExpense $expense) {
            if ($expense->status !== 'pending_review') {
                return;
            }

            Notifier::send(
                NotificationType::ExpensePendingReview,
                Recipients::staff()->permission('approve_expenses'),
                title: 'مصروف مستني مراجعتك: '.number_format((float) $expense->amount, 0).' ج.م',
                body: collect([$expense->title, $expense->vendor_name ? 'لـ '.$expense->vendor_name : null])->filter()->join(' · ') ?: null,
                url: Links::resource(ProjectExpenseResource::class, 'edit', ['record' => $expense]),
                project: $expense->project,
                actor: $expense->created_by,
            );
        });

        static::saving(function ($expense) {
            // Without the approval permission, a new expense waits for review.
            if (! $expense->exists && blank($expense->status)) {
                $expense->status = static::userCanSetStatus('approved') ? 'approved' : 'pending_review';
            }

            // The fee rate field is hidden from users without view_project_financials:
            // new expenses then take the project's rate.
            if (! $expense->exists && $expense->management_fee_rate === null) {
                $expense->management_fee_rate = $expense->project?->management_fee_percentage ?? 0;
            }

            // Default treasury follows the payment source, unless one was picked explicitly.
            $isNewWithoutTreasury = ! $expense->exists && empty($expense->treasury_id);
            $sourceChanged = $expense->exists && $expense->isDirty('payment_source') && ! $expense->isDirty('treasury_id');
            if ($isNewWithoutTreasury || $sourceChanged) {
                $expense->treasury_id = static::defaultTreasuryIdFor($expense->payment_source);
            }

            // The payee name follows the picked supplier (or craftsman) unless typed by hand.
            if (blank($expense->vendor_name) || $expense->isDirty('supplier_id') || $expense->isDirty('craftsman_id')) {
                $payee = $expense->supplier_id
                    ? Supplier::withTrashed()->find($expense->supplier_id)?->name
                    : ($expense->craftsman_id ? Craftsman::withTrashed()->find($expense->craftsman_id)?->name : null);

                if ($payee !== null && (blank($expense->vendor_name) || ! $expense->isDirty('vendor_name'))) {
                    $expense->vendor_name = $payee;
                }
            }

            if ($expense->isDirty('status') && $expense->status === 'approved' && empty($expense->approved_by)) {
                $expense->approved_by = auth()->id();
                $expense->approved_at = now();
            }
        });

        static::saving(function ($expense) {
            if ($expense->purchase_order_id && $expense->isDirty(['purchase_order_id', 'project_id'])
                && ! PurchaseOrder::whereKey($expense->purchase_order_id)->where('project_id', $expense->project_id)->exists()) {
                throw BusinessRuleException::locked('أمر الشراء المختار مش تبع مشروع الفاتورة.');
            }

            if ($expense->budget_line_id && $expense->isDirty(['budget_line_id', 'project_id'])
                && ! BudgetLine::whereKey($expense->budget_line_id)->where('project_id', $expense->project_id)->exists()) {
                throw BusinessRuleException::locked('بند الميزانية المختار مش تبع مشروع الفاتورة.');
            }
        });

        static::saving(function ($expense) {
            // Auto compute fee and total
            $rate = (float) $expense->management_fee_rate;
            $amount = (float) $expense->amount;
            $expense->management_fee_amount = round($amount * ($rate / 100), 2);
            $expense->total_amount_billed = round($amount + $expense->management_fee_amount, 2);
        });

        static::saved(function ($expense) {
            if ($expense->project) {
                $expense->project->recalculateFinancials();
            }

            $expense->syncInvoicePrices();
        });

        static::deleted(function ($expense) {
            if ($expense->project) {
                $expense->project->recalculateFinancials();
            }

            $expense->syncInvoicePrices();
        });

        static::restored(fn ($expense) => $expense->syncInvoicePrices());
    }

    /**
     * Sets the amount to the sum of the invoice lines, when there are any.
     *
     * Call it once after all lines are saved (the Filament forms do, in their after-save hooks),
     * so the treasury only ever sees the final amount.
     */
    public function syncAmountFromItems(): void
    {
        $items = $this->items()->get(['total']);

        if ($items->isEmpty()) {
            return;
        }

        $sum = $items->sum(fn ($item) => (int) round((float) $item->total * 100)) / 100;

        if (round((float) $this->amount, 2) !== round($sum, 2)) {
            $this->amount = $sum;
            $this->save();
        }
    }

    /**
     * Keeps the material price history in line with this invoice: every line of an approved,
     * live expense that names a material is one "invoice" price, dated on the expense date.
     * Rejected, unapproved or deleted invoices contribute no prices.
     */
    public function syncInvoicePrices(): void
    {
        if (! $this->exists) {
            return;
        }

        $recordedAt = ($this->expense_date ?? $this->created_at ?? now())->copy()->startOfDay();

        $desired = ($this->status === 'approved' && ! $this->trashed())
            ? $this->items()->whereNotNull('material_id')->where('unit_price', '>', 0)->get()
                ->map(fn (ProjectExpenseItem $item) => [
                    'material_id' => (int) $item->material_id,
                    'project_expense_item_id' => (int) $item->id,
                    'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
                    'supplier_id' => $this->supplier_id ? (int) $this->supplier_id : null,
                    'supplier_name' => $this->vendor_name,
                    'project_id' => (int) $this->project_id,
                    'recorded_at' => $recordedAt->toDateTimeString(),
                ])
            : collect();

        $existing = MaterialPrice::where('project_expense_id', $this->id)->get()
            ->map(fn (MaterialPrice $price) => [
                'material_id' => (int) $price->material_id,
                'project_expense_item_id' => $price->project_expense_item_id ? (int) $price->project_expense_item_id : null,
                'unit_price' => number_format((float) $price->unit_price, 2, '.', ''),
                'supplier_id' => $price->supplier_id ? (int) $price->supplier_id : null,
                'supplier_name' => $price->supplier_name,
                'project_id' => $price->project_id ? (int) $price->project_id : null,
                'recorded_at' => $price->recorded_at->toDateTimeString(),
            ]);

        $key = fn (array $row) => implode('|', $row);

        if ($desired->map($key)->sort()->values()->all() === $existing->map($key)->sort()->values()->all()) {
            return;
        }

        $affectedMaterials = $existing->pluck('material_id')->merge($desired->pluck('material_id'))->unique();

        // Query delete: invoice prices are locked against manual deletion (MaterialPrice::deleting).
        MaterialPrice::where('project_expense_id', $this->id)->delete();

        foreach ($desired as $row) {
            MaterialPrice::create($row + [
                'project_expense_id' => $this->id,
                'source' => MaterialPriceSource::Invoice,
                'recorded_by' => $this->approved_by ?? $this->created_by,
                'notes' => trim("فاتورة {$this->invoice_number} - {$this->title}"),
            ]);
        }

        Material::withTrashed()->whereIn('id', $affectedMaterials)->get()
            ->each(fn (Material $material) => $material->refreshCurrentPrice());
    }

    public function items()
    {
        return $this->hasMany(ProjectExpenseItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function craftsman()
    {
        return $this->belongsTo(Craftsman::class)->withTrashed();
    }

    public function treasury()
    {
        return $this->belongsTo(Treasury::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function phase()
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function claimItems()
    {
        return $this->hasMany(ExpenseClaimItem::class);
    }

    protected static function statusPermissions(): array
    {
        return ['approved' => 'approve_expenses'];
    }

    /**
     * Client custody pays from the custody treasury, company funds from the company treasury,
     * and the supervisor's own pocket does not touch any treasury.
     */
    public static function defaultTreasuryIdFor(?string $paymentSource): ?int
    {
        return match ($paymentSource) {
            'client_custody' => Treasury::getClientCustodyTreasury()?->id,
            'company_fund' => Treasury::getCompanyMainTreasury()?->id,
            default => null,
        };
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if ($this->status !== 'approved'
            || ! in_array($this->payment_source, ['client_custody', 'company_fund'], true)
            || empty($this->treasury_id)) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::ProjectExpensePayout,
            direction: TransactionDirection::Outflow,
            amount: (float) $this->amount,
            title: "صرف فاتورة مشروع [{$this->project?->name}] - {$this->title}",
            description: "المورد: {$this->vendor_name} | فاتورة: {$this->invoice_number}",
            projectId: $this->project_id,
            paymentReference: $this->invoice_number,
            receiptFile: $this->invoice_receipt_file,
            createdBy: $this->approved_by ?? $this->created_by,
        );
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function budgetLine()
    {
        return $this->belongsTo(BudgetLine::class);
    }
}
