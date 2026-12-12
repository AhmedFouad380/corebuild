<?php

namespace App\Services;

use App\Enums\MaterialRequestStatus;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\BudgetLine;
use App\Models\EstimateItemMaterial;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestItem;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\User;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The supply cycle of a project:
 *
 *   site request (draft → submitted) → approval → purchase order to a supplier (draft → sent)
 *   → deliveries recorded on site with photos → the supplier's invoice, its lines pointing
 *   at the order lines.
 *
 * On submit and on approval, each request line is compared with the estimate: how much of
 * that material the budget line planned and how much is left, and whether the line's money
 * (budget − spent − committed − other pending requests) covers it. Going over marks the
 * request; approving a marked request needs a written reason. (Blocking is phase 7.)
 */
class MaterialSupplyService
{
    public function __construct(private ProjectBudgetService $budget) {}

    // ───────────────────────────── Requests ─────────────────────────────

    /**
     * @param  array{budget_line_id?: ?int, needed_by_date?: ?string, notes?: ?string}  $data
     * @param  list<array{material_id?: ?int, description?: ?string, quantity: float|string, unit?: ?string, budget_line_id?: ?int}>  $items
     */
    public function createRequest(Project $project, array $data, array $items, User $by): MaterialRequest
    {
        $this->authorize($by, 'create_material_requests', $project);

        return DB::transaction(function () use ($project, $data, $items, $by) {
            $request = MaterialRequest::create([
                'project_id' => $project->id,
                'budget_line_id' => $data['budget_line_id'] ?? null,
                'needed_by_date' => $data['needed_by_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'requested_by' => $by->id,
            ]);

            $this->replaceItems($request, $items);

            return $request->fresh('items');
        });
    }

    /**
     * Replaces the lines of a draft. Each line gets its estimated price: the estimate's price
     * of that material on its budget line, otherwise the material's current price.
     */
    public function replaceItems(MaterialRequest $request, array $items): void
    {
        if ($request->status !== MaterialRequestStatus::Draft) {
            throw BusinessRuleException::locked('طلب التوريد اتبعت خلاص، ومينفعش سطوره تتعدل.');
        }

        DB::transaction(function () use ($request, $items) {
            $request->items()->delete();

            foreach (array_values($items) as $index => $row) {
                $lineId = ($row['budget_line_id'] ?? null) ?: $request->budget_line_id;
                $materialId = ($row['material_id'] ?? null) ?: null;

                $request->items()->create([
                    'material_id' => $materialId,
                    'budget_line_id' => $lineId,
                    'description' => $row['description'] ?? null,
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'] ?? null,
                    'estimated_unit_price' => $this->estimatedPrice($lineId, $materialId),
                    'sort_order' => $index + 1,
                ]);
            }
        });
    }

    /**
     * Rows to start a request for a budget line: every material of its estimate item, with
     * what is left of its quantity.
     *
     * @return list<array{material_id: int, description: string, unit: ?string, quantity: float, budget_quantity: float, remaining: float}>
     */
    public function suggestItems(BudgetLine $line): array
    {
        if (! $line->estimate_item_id) {
            return [];
        }

        return EstimateItemMaterial::query()
            ->with('material')
            ->where('estimate_item_id', $line->estimate_item_id)
            ->whereNotNull('material_id')
            ->get()
            ->map(function (EstimateItemMaterial $row) use ($line) {
                $planned = $this->plannedQuantity($line, $row->material_id);
                $remaining = max(0.0, round($planned - $this->usedQuantity($line, $row->material_id), 3));

                return [
                    'material_id' => $row->material_id,
                    'description' => $row->material?->name ?? '',
                    'unit' => $row->material?->unit?->value,
                    'quantity' => $remaining,
                    'budget_quantity' => $planned,
                    'remaining' => $remaining,
                ];
            })
            ->filter(fn (array $row) => $row['remaining'] > 0)
            ->values()
            ->all();
    }

    public function submit(MaterialRequest $request, User $by): void
    {
        $this->authorize($by, 'create_material_requests', $request->project);

        if ($request->status !== MaterialRequestStatus::Draft) {
            throw BusinessRuleException::locked('الطلب ده اتبعت قبل كده.');
        }

        if ($request->items()->doesntExist()) {
            throw BusinessRuleException::locked('ضيف خامة واحدة على الأقل قبل ما تبعت الطلب.');
        }

        DB::transaction(function () use ($request, $by) {
            $request->forceFill([
                'status' => MaterialRequestStatus::Submitted,
                'submitted_at' => now(),
            ])->save();

            $this->evaluate($request);

            ProjectActivityLogger::log(
                $request->project_id,
                'material_request_submitted',
                "طلب توريد {$request->number} اتبعت للاعتماد",
                $request->over_budget ? 'فوق المقدّر: '.$request->over_budget_note : null,
                null,
                $by->id,
            );

            Notifier::send(NotificationType::MaterialRequestSubmitted, Recipients::staff()->permission('approve_material_requests'),
                title: "طلب توريد {$request->number} مستني اعتمادك".($request->over_budget ? ' (فوق المقدّر)' : ''),
                body: $request->over_budget ? 'فوق المقدّر: '.$request->over_budget_note : "من {$by->name}",
                url: Links::project($request->project_id, 'supply'), project: $request->project, actor: $by,
                level: $request->over_budget ? NotificationLevel::Urgent : null);
        });
    }

    /**
     * @param  ?string  $reason  required when the request goes over the estimate
     */
    public function approve(MaterialRequest $request, User $by, ?string $reason = null): void
    {
        $this->authorize($by, 'approve_material_requests', $request->project);

        if ($request->status !== MaterialRequestStatus::Submitted) {
            throw BusinessRuleException::locked('الطلب مش مستني اعتماد.');
        }

        DB::transaction(function () use ($request, $by, $reason) {
            // The budget may have moved since it was sent: compare again.
            $this->evaluate($request);

            if ($request->over_budget && blank($reason)) {
                throw BusinessRuleException::locked('الطلب ده فوق المقدّر في المقايسة ('.$request->over_budget_note.'). اكتب سبب الاعتماد.');
            }

            $request->forceFill([
                'status' => MaterialRequestStatus::Approved,
                'approved_by' => $by->id,
                'approved_at' => now(),
                'override_reason' => $request->over_budget ? $reason : null,
            ])->save();

            ProjectActivityLogger::log(
                $request->project_id,
                'material_request_approved',
                "اعتماد طلب توريد {$request->number}",
                $request->over_budget ? "فوق المقدّر ({$request->over_budget_note}). السبب: {$reason}" : null,
                null,
                $by->id,
            );

            if ($request->over_budget) {
                Notifier::send(NotificationType::MaterialRequestOverBudget, Recipients::staff()->projectTeam(),
                    title: "طلب توريد {$request->number} اتعتمد فوق المقدّر في المقايسة",
                    body: "{$request->over_budget_note}. اعتمده {$by->name}، والسبب: {$reason}",
                    url: Links::project($request->project_id, 'supply'), project: $request->project, actor: $by);
            }
        });
    }

    public function reject(MaterialRequest $request, User $by, string $reason): void
    {
        $this->authorize($by, 'approve_material_requests', $request->project);

        if ($request->status !== MaterialRequestStatus::Submitted) {
            throw BusinessRuleException::locked('الطلب مش مستني اعتماد.');
        }

        if (blank($reason)) {
            throw BusinessRuleException::locked('اكتب سبب الرفض.');
        }

        $request->forceFill([
            'status' => MaterialRequestStatus::Rejected,
            'rejected_by' => $by->id,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ])->save();

        ProjectActivityLogger::log($request->project_id, 'material_request_rejected', "رفض طلب توريد {$request->number}", $reason, null, $by->id);
    }

    public function canCancel(MaterialRequest $request, User $by): bool
    {
        if (! in_array($request->status, [MaterialRequestStatus::Draft, MaterialRequestStatus::Submitted, MaterialRequestStatus::Approved], true)) {
            return false;
        }

        if ($by->can('approve_material_requests') || $by->can('manage_purchase_orders')) {
            return true;
        }

        return $by->can('create_material_requests') && (int) $request->requested_by === (int) $by->id;
    }

    public function cancel(MaterialRequest $request, User $by): void
    {
        if ($request->status->isApproved() && $request->loadMissing('items')->hasOrders()) {
            throw BusinessRuleException::locked('اتعمل أمر شراء للطلب ده. ألغي أمر الشراء الأول.');
        }

        if (! $this->canCancel($request, $by) || ! $by->canAccessProject($request->project_id)) {
            throw BusinessRuleException::locked('مينفعش تلغي الطلب ده.');
        }

        $request->forceFill(['status' => MaterialRequestStatus::Cancelled, 'cancelled_at' => now()])->save();

        ProjectActivityLogger::log($request->project_id, 'material_request_cancelled', "إلغاء طلب توريد {$request->number}", null, null, $by->id);
    }

    /**
     * Snapshots the estimate quantities on each line and marks the request when a line asks
     * for more of a material than the estimate has left, or more money than its budget line
     * has left.
     */
    public function evaluate(MaterialRequest $request): void
    {
        $request->load('items.budgetLine', 'items.material');
        $notes = [];

        foreach ($request->items as $item) {
            $line = $item->budgetLine;
            $planned = $line && $item->material_id ? $this->plannedQuantity($line, $item->material_id) : null;
            $remaining = $planned === null ? null : round($planned - $this->usedQuantity($line, $item->material_id, $request->id), 3);

            $item->forceFill([
                'budget_quantity' => $planned,
                'budget_quantity_remaining' => $remaining,
            ])->saveQuietly();

            if ($remaining !== null && (float) $item->quantity > $remaining + 0.0005) {
                $notes[] = sprintf('%s: مطلوب %s والمتبقي من المقايسة %s', $item->description, $this->qty($item->quantity), $this->qty(max(0, $remaining)));
            }
        }

        $value = $request->items->whereNotNull('budget_line_id')->groupBy('budget_line_id');
        foreach ($value as $lineId => $items) {
            $line = $items->first()->budgetLine;
            $available = $this->availableMoney($line, $request->id);
            $asked = round($items->sum(fn (MaterialRequestItem $item) => $item->estimatedTotal()), 2);

            if ($asked > $available + 0.005) {
                $notes[] = sprintf('بند "%s": الطلب بحوالي %s ج.م والمتاح %s ج.م', $line->name, number_format($asked, 0), number_format(max(0, $available), 0));
            }
        }

        $request->forceFill([
            'over_budget' => $notes !== [],
            'over_budget_note' => $notes === [] ? null : mb_substr(implode(' · ', $notes), 0, 500),
        ])->saveQuietly();
    }

    /** Quantity of a material the estimate planned for a budget line (its estimate item). */
    public function plannedQuantity(BudgetLine $line, int $materialId): float
    {
        if (! $line->estimate_item_id) {
            return 0.0;
        }

        return round((float) EstimateItemMaterial::where('estimate_item_id', $line->estimate_item_id)
            ->where('material_id', $materialId)
            ->sum('quantity'), 3);
    }

    /**
     * Quantity of a material already taken against a budget line: live requests (submitted
     * and on), orders made without a request, and approved invoice lines bought outside any
     * order.
     */
    public function usedQuantity(BudgetLine $line, int $materialId, ?int $exceptRequestId = null): float
    {
        $requested = MaterialRequestItem::query()
            ->where('budget_line_id', $line->id)
            ->where('material_id', $materialId)
            ->whereHas('request', fn ($query) => $query
                ->whereIn('status', collect(MaterialRequestStatus::cases())->filter->isActive()->map->value->all())
                ->when($exceptRequestId, fn ($q) => $q->whereKeyNot($exceptRequestId)))
            ->sum('quantity');

        $ordered = PurchaseOrderItem::query()
            ->with('order')
            ->where('budget_line_id', $line->id)
            ->where('material_id', $materialId)
            ->whereNull('material_request_item_id')
            ->get()
            ->sum(fn (PurchaseOrderItem $item) => $item->order?->status === PurchaseOrderStatus::Cancelled
                ? (float) $item->received_quantity
                : (float) $item->quantity);

        $bought = ProjectExpenseItem::query()
            ->where('budget_line_id', $line->id)
            ->where('material_id', $materialId)
            ->whereNull('purchase_order_item_id')
            ->whereHas('expense', fn ($query) => $query->where('status', 'approved'))
            ->sum('quantity');

        return round((float) $requested + $ordered + (float) $bought, 3);
    }

    /**
     * Money a budget line still has for new requests: budget − spent − committed − what
     * other approved or submitted requests still have to order.
     */
    public function availableMoney(BudgetLine $line, ?int $exceptRequestId = null): float
    {
        $project = $line->project;
        $actual = $this->budget->actuals($project)->get((string) $line->id)['total'] ?? 0.0;
        $committed = $this->budget->committed($project)->get((string) $line->id, 0.0);

        return round((float) $line->cost_budget - $actual - $committed - $this->pendingMoney($line, $exceptRequestId), 2);
    }

    /** Estimated value of request lines on a budget line that are not on an order yet. */
    public function pendingMoney(BudgetLine $line, ?int $exceptRequestId = null): float
    {
        return round(MaterialRequestItem::query()
            ->where('budget_line_id', $line->id)
            ->whereHas('request', fn ($query) => $query
                ->whereIn('status', [MaterialRequestStatus::Submitted->value, MaterialRequestStatus::Approved->value])
                ->when($exceptRequestId, fn ($q) => $q->whereKeyNot($exceptRequestId)))
            ->get()
            ->sum(fn (MaterialRequestItem $item) => $item->remainingToOrder() * (float) $item->estimated_unit_price), 2);
    }

    // ───────────────────────────── Purchase orders ─────────────────────────────

    /**
     * Draft order to one supplier with what the given approved requests still have to order.
     *
     * @param  iterable<MaterialRequest>  $requests
     * @param  array{expected_delivery_date?: ?string, notes?: ?string}  $data
     */
    public function orderFromRequests(Project $project, iterable $requests, int $supplierId, array $data, User $by): PurchaseOrder
    {
        $this->authorize($by, 'manage_purchase_orders', $project);

        return DB::transaction(function () use ($project, $requests, $supplierId, $data, $by) {
            $rows = [];

            foreach ($requests as $request) {
                if ($request->project_id !== $project->id || ! $request->status->isApproved()) {
                    throw BusinessRuleException::locked("طلب التوريد {$request->number} مش معتمد أو مش تبع المشروع.");
                }

                foreach ($request->items()->get() as $item) {
                    $left = $item->remainingToOrder();

                    if ($left > 0) {
                        $rows[] = [
                            'material_request_item_id' => $item->id,
                            'quantity' => $left,
                            'unit_price' => (float) ($item->estimated_unit_price ?? 0),
                        ];
                    }
                }
            }

            if ($rows === []) {
                throw BusinessRuleException::locked('كل خامات الطلبات المختارة اتعمل لها أوامر شراء خلاص.');
            }

            $order = $this->createOrder($project, $supplierId, $data, $rows, $by);

            foreach ($requests as $request) {
                $request->refreshStatus();
            }

            return $order;
        });
    }

    /**
     * @param  list<array{material_request_item_id?: ?int, material_id?: ?int, description?: ?string, quantity: float|string, unit?: ?string, unit_price: float|string, budget_line_id?: ?int}>  $items
     */
    public function createOrder(Project $project, int $supplierId, array $data, array $items, User $by): PurchaseOrder
    {
        $this->authorize($by, 'manage_purchase_orders', $project);

        return DB::transaction(function () use ($project, $supplierId, $data, $items, $by) {
            $order = PurchaseOrder::create([
                'project_id' => $project->id,
                'supplier_id' => $supplierId,
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $by->id,
            ]);

            $this->replaceOrderItems($order, $items);

            return $order->fresh('items');
        });
    }

    /** Replaces the lines of a draft order. */
    public function replaceOrderItems(PurchaseOrder $order, array $items): void
    {
        if ($order->status !== PurchaseOrderStatus::Draft) {
            throw BusinessRuleException::locked('أمر الشراء اتبعت للمورد، ومينفعش سطوره تتعدل.');
        }

        DB::transaction(function () use ($order, $items) {
            $requestIds = $order->requestIds();
            $order->items()->each(fn (PurchaseOrderItem $item) => $item->delete());

            foreach (array_values($items) as $index => $row) {
                $requestItemId = ($row['material_request_item_id'] ?? null) ?: null;

                if ($requestItemId) {
                    $requestItem = MaterialRequestItem::find($requestItemId);

                    if ($requestItem && (float) $row['quantity'] > $requestItem->remainingToOrder() + 0.0005) {
                        throw BusinessRuleException::locked("الكمية في أمر الشراء أكتر من المتبقي من طلب التوريد ({$requestItem->description}: {$this->qty($requestItem->remainingToOrder())}).");
                    }
                }

                $order->items()->create([
                    'material_request_item_id' => $requestItemId,
                    'material_id' => ($row['material_id'] ?? null) ?: null,
                    'budget_line_id' => ($row['budget_line_id'] ?? null) ?: null,
                    'description' => $row['description'] ?? null,
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'] ?? null,
                    'unit_price' => $row['unit_price'] ?? 0,
                    'sort_order' => $index + 1,
                ]);
            }

            $order->recalculateTotal();

            MaterialRequest::whereIn('id', array_unique([...$requestIds, ...$order->requestIds()]))->get()->each->refreshStatus();
        });
    }

    public function send(PurchaseOrder $order, User $by): void
    {
        $this->authorize($by, 'manage_purchase_orders', $order->project);

        if ($order->status !== PurchaseOrderStatus::Draft) {
            throw BusinessRuleException::locked('أمر الشراء ده اتبعت قبل كده.');
        }

        if ($order->items()->doesntExist()) {
            throw BusinessRuleException::locked('أمر الشراء فاضي.');
        }

        if ($order->items()->where('unit_price', '<=', 0)->exists()) {
            throw BusinessRuleException::locked('في سطور في أمر الشراء من غير سعر. اكتب سعر المورد قبل ما تبعته.');
        }

        $order->forceFill([
            'status' => PurchaseOrderStatus::Sent,
            'approved_by' => $by->id,
            'sent_at' => now(),
        ])->save();

        ProjectActivityLogger::log(
            $order->project_id,
            'purchase_order_sent',
            "أمر شراء {$order->number} اتبعت للمورد {$order->supplier?->name}",
            'الإجمالي '.number_format((float) $order->total, 2).' ج.م',
            null,
            $by->id,
        );
    }

    public function canReceive(User $by): bool
    {
        return $by->can('receive_purchase_orders') || $by->can('manage_purchase_orders');
    }

    /**
     * Records a delivery: quantities per order line (by line id), with photos.
     *
     * @param  array<int, float|string|null>  $quantities
     * @param  list<string>  $photos  paths on PurchaseOrderReceipt::DISK
     */
    public function receive(PurchaseOrder $order, array $quantities, array $photos, User $by, ?string $notes = null, ?string $receivedAt = null): PurchaseOrderReceipt
    {
        if (! $this->canReceive($by) || ! $by->canAccessProject($order->project_id)) {
            throw BusinessRuleException::locked('ليس لديك صلاحية تسجيل استلام الخامات.');
        }

        if (! $order->status->isOpen()) {
            throw BusinessRuleException::locked('أمر الشراء ده مش مستني توريد.');
        }

        $quantities = array_filter(array_map(fn ($value) => round((float) $value, 3), $quantities), fn (float $value) => $value != 0.0);

        if ($quantities === []) {
            throw BusinessRuleException::locked('اكتب الكمية اللي وصلت لسطر واحد على الأقل.');
        }

        return DB::transaction(function () use ($order, $quantities, $photos, $by, $notes, $receivedAt) {
            $lines = $order->items()->lockForUpdate()->get()->keyBy('id');

            $receipt = PurchaseOrderReceipt::create([
                'purchase_order_id' => $order->id,
                'received_at' => $receivedAt ?? now(),
                'received_by' => $by->id,
                'photos' => array_values($photos),
                'notes' => $notes,
            ]);

            $summary = [];

            foreach ($quantities as $lineId => $quantity) {
                $line = $lines->get($lineId);

                if (! $line) {
                    throw BusinessRuleException::locked('سطر مش تبع أمر الشراء ده.');
                }

                if ($quantity < 0) {
                    throw BusinessRuleException::locked('الكمية المستلمة مينفعش تكون بالسالب.');
                }

                if ($quantity > $line->remainingToReceive() + 0.0005) {
                    throw BusinessRuleException::locked("{$line->description}: وصل {$this->qty($quantity)} والمتبقي من الأمر {$this->qty($line->remainingToReceive())} بس. لو المورد بعت زيادة، اعمل أمر شراء بالزيادة.");
                }

                $receipt->items()->create(['purchase_order_item_id' => $line->id, 'quantity' => $quantity]);
                $line->forceFill(['received_quantity' => round((float) $line->received_quantity + $quantity, 3)])->saveQuietly();
                $summary[] = "{$line->description}: {$this->qty($quantity)}";
            }

            $order->refreshStatus();
            MaterialRequest::whereIn('id', $order->requestIds())->get()->each->refreshStatus();

            ProjectActivityLogger::log(
                $order->project_id,
                'purchase_order_received',
                "استلام خامات أمر شراء {$order->number}",
                implode(' · ', $summary),
                null,
                $by->id,
            );

            return $receipt;
        });
    }

    public function cancelOrder(PurchaseOrder $order, User $by, string $reason): void
    {
        $this->authorize($by, 'manage_purchase_orders', $order->project);

        if (in_array($order->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled], true)) {
            throw BusinessRuleException::locked('أمر الشراء ده وصل بالكامل أو ملغي خلاص.');
        }

        if (blank($reason)) {
            throw BusinessRuleException::locked('اكتب سبب إلغاء أمر الشراء.');
        }

        DB::transaction(function () use ($order, $by, $reason) {
            $order->forceFill([
                'status' => PurchaseOrderStatus::Cancelled,
                'cancelled_by' => $by->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            MaterialRequest::whereIn('id', $order->requestIds())->get()->each->refreshStatus();

            ProjectActivityLogger::log($order->project_id, 'purchase_order_cancelled', "إلغاء أمر شراء {$order->number}", $reason, null, $by->id);
        });
    }

    /**
     * Lines for the supplier's invoice: what was received and not invoiced yet, at the order price.
     *
     * @return list<array{purchase_order_item_id: int, description: string, quantity: float, unit_price: float}>
     */
    public function invoiceDefaults(PurchaseOrder $order): array
    {
        return $order->items()->get()
            ->map(fn (PurchaseOrderItem $line) => [
                'purchase_order_item_id' => $line->id,
                'description' => $line->description,
                'quantity' => max(0.0, round((float) $line->received_quantity - $line->invoiced()['quantity'], 3)),
                'unit_price' => (float) $line->unit_price,
            ])
            ->filter(fn (array $row) => $row['quantity'] > 0)
            ->values()
            ->all();
    }

    /**
     * Records the supplier's invoice for an order: an expense with the supplier, its lines
     * pointing at the order lines (and their budget lines). Its status follows the usual
     * expense rules (approved only for users who may approve expenses).
     *
     * @param  array{invoice_number?: ?string, expense_date?: ?string, payment_source?: ?string, invoice_receipt_file?: ?string}  $data
     * @param  list<array{purchase_order_item_id: int, quantity: float|string, unit_price: float|string}>  $lines
     */
    public function recordInvoice(PurchaseOrder $order, array $data, array $lines, User $by): ProjectExpense
    {
        if (! $by->can('create_expenses') || ! $by->canAccessProject($order->project_id)) {
            throw BusinessRuleException::locked('ليس لديك صلاحية تسجيل فواتير.');
        }

        if ($order->status === PurchaseOrderStatus::Draft) {
            throw BusinessRuleException::locked('أمر الشراء لسه مسودة.');
        }

        $orderLines = $order->items()->get()->keyBy('id');
        $lines = array_values(array_filter($lines, fn (array $row) => (float) ($row['quantity'] ?? 0) > 0));

        if ($lines === []) {
            throw BusinessRuleException::locked('الفاتورة مفيهاش ولا سطر بكمية.');
        }

        return DB::transaction(function () use ($order, $data, $lines, $orderLines, $by) {
            $expense = ProjectExpense::create([
                'project_id' => $order->project_id,
                'title' => "فاتورة {$order->supplier?->name} – أمر شراء {$order->number}",
                'supplier_id' => $order->supplier_id,
                'purchase_order_id' => $order->id,
                'invoice_number' => $data['invoice_number'] ?? null,
                'expense_date' => $data['expense_date'] ?? now()->toDateString(),
                'amount' => 1, // replaced by the lines' sum below
                'payment_source' => $data['payment_source'] ?? 'company_fund',
                'invoice_receipt_file' => $data['invoice_receipt_file'] ?? null,
                'created_by' => $by->id,
            ]);

            foreach ($lines as $index => $row) {
                $line = $orderLines->get($row['purchase_order_item_id'] ?? null);

                if (! $line) {
                    throw BusinessRuleException::locked('سطر مش تبع أمر الشراء ده.');
                }

                $expense->items()->create([
                    'purchase_order_item_id' => $line->id,
                    'budget_line_id' => $line->budget_line_id,
                    'material_id' => $line->material_id,
                    'description' => $line->description,
                    'quantity' => $row['quantity'],
                    'unit' => $line->unit?->value,
                    'unit_price' => $row['unit_price'],
                    'sort_order' => $index + 1,
                ]);
            }

            $expense->syncAmountFromItems();

            return $expense->fresh('items');
        });
    }

    /**
     * Per order line: ordered, received, invoiced, and the gaps the office should look at.
     *
     * @return Collection<int, array{line: PurchaseOrderItem, ordered: float, received: float, invoiced: float, invoiced_amount: float, invoice_price: ?float, price_diff: ?float, quantity_diff: float}>
     */
    public function reconciliation(PurchaseOrder $order): Collection
    {
        return $order->items()->with('material')->get()->map(function (PurchaseOrderItem $line) {
            $invoiced = $line->invoiced();
            $price = $invoiced['quantity'] > 0 ? round($invoiced['amount'] / $invoiced['quantity'], 2) : null;

            return [
                'line' => $line,
                'ordered' => (float) $line->quantity,
                'received' => (float) $line->received_quantity,
                'invoiced' => $invoiced['quantity'],
                'invoiced_amount' => $invoiced['amount'],
                'invoice_price' => $price,
                'price_diff' => $price === null ? null : round($price - (float) $line->unit_price, 2),
                // Invoiced more than arrived: positive.
                'quantity_diff' => round($invoiced['quantity'] - (float) $line->received_quantity, 3),
            ];
        });
    }

    // ───────────────────────────── Helpers ─────────────────────────────

    /** Estimate price of the material on that budget line, else its current price. */
    private function estimatedPrice(?int $lineId, ?int $materialId): ?float
    {
        if (! $materialId) {
            return null;
        }

        $line = $lineId ? BudgetLine::find($lineId) : null;

        if ($line?->estimate_item_id) {
            $price = EstimateItemMaterial::where('estimate_item_id', $line->estimate_item_id)
                ->where('material_id', $materialId)
                ->value('unit_price');

            if ($price !== null) {
                return (float) $price;
            }
        }

        $current = Material::withTrashed()->find($materialId)?->current_price;

        return $current === null ? null : (float) $current;
    }

    private function authorize(User $user, string $permission, ?Project $project): void
    {
        if (! $user->can($permission) || ($project && ! $user->canAccessProject($project))) {
            throw BusinessRuleException::locked('ليس لديك صلاحية لهذا الإجراء على المشروع ده.');
        }
    }

    private function qty(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }
}
