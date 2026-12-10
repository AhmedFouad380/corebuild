<?php

namespace Tests\Feature;

use App\Enums\EstimateStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\MaterialUnit;
use App\Enums\PurchaseOrderStatus;
use App\Enums\TreasuryPurpose;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\BudgetRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\MaterialRequestsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PurchaseOrdersRelationManager;
use App\Models\BudgetLine;
use App\Models\Material;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use App\Models\ProjectExpense;
use App\Models\ProjectItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\EstimateService;
use App\Services\MaterialSupplyService;
use App\Services\ProjectBudgetService;
use App\Services\ProjectItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class MaterialSupplyTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $admin;

    private Project $project;

    private Material $pipe;

    private Material $paint;

    private ProjectItem $plumbingItem;

    private ProjectItem $paintingItem;

    private Supplier $supplier;

    private MaterialSupplyService $supply;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->makeTreasury(TreasuryPurpose::CompanyMain, 1_000_000);
        $this->project = $this->makeProject();
        $this->supplier = Supplier::create(['name' => 'مورد السباكة', 'is_active' => true]);
        $this->supply = app(MaterialSupplyService::class);

        $this->pipe = Material::create(['name' => 'ماسورة', 'unit' => MaterialUnit::LinearMeter, 'current_price' => 100]);
        $this->paint = Material::create(['name' => 'دهان', 'unit' => MaterialUnit::Liter, 'current_price' => 50]);

        $plumbing = WorkItem::create(['name' => 'تأسيس سباكة', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Plumbing, 'labor_rate' => 100]);
        $plumbing->materials()->create(['material_id' => $this->pipe->id, 'quantity_per_unit' => 10, 'waste_percent' => 0]);
        $painting = WorkItem::create(['name' => 'دهانات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting, 'labor_rate' => 10]);
        $painting->materials()->create(['material_id' => $this->paint->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 0]);

        $items = app(ProjectItemsService::class);
        $this->plumbingItem = $items->addFromCatalog($this->project, $plumbing, 2);   // 20 m pipe × 100 = 2,000 + labor 200 = 2,200
        $this->paintingItem = $items->addFromCatalog($this->project, $painting, 100); // 20 L paint × 50 = 1,000 + labor 1,000

        $this->approveEstimate();
    }

    private function approveEstimate(): void
    {
        $service = app(EstimateService::class);
        $estimate = $service->issue($this->project, [
            'expected_start_date' => '2026-12-01',
            'duration_months' => 4,
            'material_risk_percent' => 5,
            'labor_risk_percent' => 3,
            'monthly_escalation_percent' => 0,
            'fee_percent' => 10,
        ]);
        $service->send($estimate);
        $service->decide($estimate, EstimateStatus::Approved, $this->admin);
        $this->project->refresh();
    }

    private function line(ProjectItem $item): BudgetLine
    {
        return BudgetLine::where('project_id', $this->project->id)->where('project_item_id', $item->id)->firstOrFail();
    }

    private function request(float $pipes, ?User $by = null, bool $submit = true): MaterialRequest
    {
        $request = $this->supply->createRequest(
            $this->project,
            ['budget_line_id' => $this->line($this->plumbingItem)->id, 'needed_by_date' => '2026-12-20'],
            [['material_id' => $this->pipe->id, 'quantity' => $pipes]],
            $by ?? $this->admin,
        );

        if ($submit) {
            $this->supply->submit($request, $by ?? $this->admin);
        }

        return $request->fresh('items');
    }

    private function approvedRequest(float $pipes): MaterialRequest
    {
        $request = $this->request($pipes);
        $this->supply->approve($request, $this->admin, $request->fresh()->over_budget ? 'ضروري' : null);

        return $request->fresh('items');
    }

    private function sentOrder(float $pipes, float $price = 110): PurchaseOrder
    {
        $request = $this->approvedRequest($pipes);
        $order = $this->supply->orderFromRequests($this->project, [$request], $this->supplier->id, [], $this->admin);
        $order->items()->first()->update(['unit_price' => $price]);
        $this->supply->send($order->fresh(), $this->admin);

        return $order->fresh('items');
    }

    private function assertRefused(callable $action, string $messageContains): void
    {
        try {
            $action();
            $this->fail('Expected the action to be refused.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString($messageContains, $e->getMessage());
        }
    }

    // ───────────── Requests ─────────────

    public function test_a_request_for_a_line_is_filled_from_its_estimate_materials(): void
    {
        $line = $this->line($this->plumbingItem);

        $rows = $this->supply->suggestItems($line);
        $this->assertCount(1, $rows);
        $this->assertSame($this->pipe->id, $rows[0]['material_id']);
        $this->assertSame(20.0, $rows[0]['remaining']);

        $this->request(12);
        $this->assertSame(8.0, $this->supply->suggestItems($line)[0]['remaining'], 'a submitted request takes its share');
    }

    public function test_submitting_snapshots_the_estimate_quantity_and_stays_within_it(): void
    {
        $request = $this->request(12);

        $this->assertSame(MaterialRequestStatus::Submitted, $request->status);
        $this->assertStringStartsWith('MR-', $request->number);
        $this->assertFalse($request->over_budget);

        $item = $request->items->first();
        $this->assertSame('20.000', $item->budget_quantity);
        $this->assertSame('20.000', $item->budget_quantity_remaining);
        $this->assertNotNull($item->estimated_unit_price, 'priced from the estimate');
        $this->assertSame(MaterialUnit::LinearMeter, $item->unit);
        $this->assertTrue(ProjectActivityLog::where('event_type', 'material_request_submitted')->exists());
    }

    public function test_going_over_the_estimate_marks_the_request_and_approval_needs_a_reason(): void
    {
        $this->approvedRequest(15);
        $second = $this->request(10); // only 5 left

        $this->assertTrue($second->over_budget);
        $this->assertStringContainsString('ماسورة: مطلوب 10 والمتبقي من المقايسة 5', $second->over_budget_note);
        $this->assertSame('5.000', $second->items->first()->budget_quantity_remaining);

        $this->assertRefused(fn () => $this->supply->approve($second, $this->admin), 'اكتب سبب الاعتماد');
        $this->assertSame(MaterialRequestStatus::Submitted, $second->fresh()->status);

        $this->supply->approve($second, $this->admin, 'زيادة في طول الخطوط');
        $second->refresh();
        $this->assertSame(MaterialRequestStatus::Approved, $second->status);
        $this->assertSame('زيادة في طول الخطوط', $second->override_reason);
        $this->assertSame($this->admin->id, $second->approved_by);
    }

    public function test_money_left_on_the_line_is_checked_too(): void
    {
        $line = $this->line($this->plumbingItem);
        // Labor paid on the line leaves little money for materials.
        ProjectExpense::create([
            'project_id' => $this->project->id, 'budget_line_id' => $line->id, 'title' => 'مصنعية',
            'expense_date' => now()->toDateString(), 'amount' => 1500, 'payment_source' => 'company_fund', 'status' => 'approved',
        ]);

        $request = $this->request(10); // within the quantity, but ~1,000 against 700 left

        $this->assertTrue($request->over_budget);
        $this->assertStringContainsString('بند "', $request->over_budget_note);
    }

    public function test_rejected_and_cancelled_requests_free_their_quantity(): void
    {
        $line = $this->line($this->plumbingItem);
        $request = $this->request(15);

        $this->assertRefused(fn () => $this->supply->reject($request, $this->admin, ''), 'سبب الرفض');
        $this->supply->reject($request, $this->admin, 'مش وقتها');
        $this->assertSame(MaterialRequestStatus::Rejected, $request->fresh()->status);
        $this->assertSame(20.0, $this->supply->suggestItems($line)[0]['remaining']);

        $other = $this->request(15);
        $this->supply->cancel($other, $this->admin);
        $this->assertSame(MaterialRequestStatus::Cancelled, $other->fresh()->status);
        $this->assertSame(20.0, $this->supply->suggestItems($line)[0]['remaining']);
    }

    public function test_sent_requests_are_locked(): void
    {
        $request = $this->request(5);

        $this->assertRefused(fn () => $request->items->first()->update(['quantity' => 50]), 'ومينفعش سطوره تتعدل');
        $this->assertRefused(fn () => $request->update(['notes' => 'تعديل']), 'ومينفعش يتعدل');
        $this->assertRefused(fn () => $request->delete(), 'تقدر تلغيه');
        $this->assertRefused(fn () => $this->supply->submit($request, $this->admin), 'اتبعت قبل كده');
    }

    public function test_roles_follow_the_default_permissions(): void
    {
        $worker = $this->userWithRole('worker');
        $supervisor = $this->userWithRole('supervisor');
        $manager = $this->userWithRole('project_manager');
        $this->project->update(['project_manager_id' => $manager->id]);

        foreach ([$worker, $supervisor] as $user) {
            $this->assertTrue($user->can('create_material_requests'));
            $this->assertFalse($user->can('approve_material_requests'));
            $this->assertFalse($user->can('manage_purchase_orders'));
        }
        $this->assertTrue($supervisor->can('receive_purchase_orders'));
        $this->assertFalse($worker->can('receive_purchase_orders'));
        $this->assertTrue($manager->can('approve_material_requests') && $manager->can('manage_purchase_orders') && $manager->can('receive_purchase_orders'));

        // A worker cannot ask for materials on a project they are not on.
        $this->assertRefused(fn () => $this->request(5, $worker), 'ليس لديك صلاحية');

        $request = $this->request(5);
        $this->assertRefused(fn () => $this->supply->approve($request, $supervisor), 'ليس لديك صلاحية');
    }

    // ───────────── Purchase orders ─────────────

    public function test_an_approved_request_becomes_a_draft_order_once(): void
    {
        $request = $this->approvedRequest(12);

        $order = $this->supply->orderFromRequests($this->project, [$request], $this->supplier->id, ['expected_delivery_date' => '2026-12-15'], $this->admin);

        $this->assertSame(PurchaseOrderStatus::Draft, $order->status);
        $this->assertStringStartsWith('PO-', $order->number);
        $line = $order->items->first();
        $this->assertSame('12.000', $line->quantity);
        $this->assertSame($this->line($this->plumbingItem)->id, $line->budget_line_id);
        $this->assertSame($this->plumbingItem->project_sub_phase_id, $line->project_sub_phase_id);
        $this->assertSame(MaterialRequestStatus::Ordered, $request->fresh()->status);

        $this->assertRefused(
            fn () => $this->supply->orderFromRequests($this->project, [$request->fresh()], $this->supplier->id, [], $this->admin),
            'اتعمل لها أوامر شراء خلاص',
        );
        $this->assertRefused(fn () => $this->supply->cancel($request->fresh(), $this->admin), 'ألغي أمر الشراء الأول');

        // Deleting the draft gives the request back.
        $order->delete();
        $this->assertSame(MaterialRequestStatus::Approved, $request->fresh()->status);
    }

    public function test_an_order_cannot_take_more_than_the_request_left(): void
    {
        $request = $this->approvedRequest(12);
        $item = $request->items->first();

        $this->assertRefused(fn () => $this->supply->createOrder($this->project, $this->supplier->id, [], [
            ['material_request_item_id' => $item->id, 'quantity' => 13, 'unit_price' => 100],
        ], $this->admin), 'أكتر من المتبقي من طلب التوريد');

        // Split over two suppliers.
        $this->supply->createOrder($this->project, $this->supplier->id, [], [['material_request_item_id' => $item->id, 'quantity' => 8, 'unit_price' => 100]], $this->admin);
        $this->assertSame(MaterialRequestStatus::Approved, $request->fresh()->status);
        $other = Supplier::create(['name' => 'مورد تاني', 'is_active' => true]);
        $this->supply->createOrder($this->project, $other->id, [], [['material_request_item_id' => $item->id, 'quantity' => 4, 'unit_price' => 95]], $this->admin);
        $this->assertSame(MaterialRequestStatus::Ordered, $request->fresh()->status);
    }

    public function test_sending_needs_prices_and_locks_the_order(): void
    {
        $request = $this->approvedRequest(10);
        $order = $this->supply->orderFromRequests($this->project, [$request], $this->supplier->id, [], $this->admin);
        $order->items()->first()->update(['unit_price' => 0]);

        $this->assertRefused(fn () => $this->supply->send($order->fresh(), $this->admin), 'من غير سعر');

        $order->items()->first()->update(['unit_price' => 105]);
        $this->assertSame('1050.00', $order->fresh()->total);
        $this->supply->send($order->fresh(), $this->admin);

        $order->refresh();
        $this->assertSame(PurchaseOrderStatus::Sent, $order->status);
        $this->assertSame($this->admin->id, $order->approved_by);
        $this->assertRefused(fn () => $order->items()->first()->update(['unit_price' => 90]), 'ومينفعش سطوره تتعدل');
        $this->assertRefused(fn () => $order->update(['supplier_id' => Supplier::create(['name' => 'تالت'])->id]), 'ومينفعش يتغير');
        $this->assertRefused(fn () => $order->delete(), 'تقدر تلغيه');
    }

    public function test_a_sent_order_is_committed_in_the_budget_until_its_invoice_is_approved(): void
    {
        $line = $this->line($this->plumbingItem);
        $order = $this->sentOrder(10, 110); // 1,100

        $budget = app(ProjectBudgetService::class);
        $this->assertSame(1100.0, $budget->committed($this->project)[(string) $line->id]);

        $summary = $budget->summary($this->project->fresh());
        $figures = $summary['lines']->firstWhere('line.id', $line->id);
        $this->assertSame(1100.0, $figures['committed']);
        $this->assertSame(1100.0, $figures['remaining']); // 2,200 − 0 − 1,100
        $this->assertSame(1100.0, $summary['totals']['committed']);

        // A new request now sees the committed money: 1,100 left, minus nothing pending.
        $this->assertSame(1100.0, $this->supply->availableMoney($line->fresh()));

        // Deliver all, invoice 6 at the order price (pending review → still committed).
        $this->supply->receive($order, [$order->items->first()->id => 10], ['purchase-receipts/a.jpg'], $this->admin);
        $siteEngineer = $this->userWithRole('supervisor'); // records invoices, cannot approve them
        $this->project->update(['project_manager_id' => $siteEngineer->id]);
        $this->actingAs($siteEngineer);
        $pending = $this->supply->recordInvoice($order->fresh(), ['invoice_number' => 'F-1'], [
            ['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 6, 'unit_price' => 110],
        ], $siteEngineer);
        $this->assertSame('pending_review', $pending->status);
        $this->assertSame(1100.0, $budget->committed($this->project)[(string) $line->id]);

        // Approved: 660 spent, 440 still committed.
        $this->actingAs($this->admin);
        $pending->update(['status' => 'approved']);
        $this->assertSame(440.0, $budget->committed($this->project)[(string) $line->id]);
        $this->assertSame(660.0, $budget->actuals($this->project)[(string) $line->id]['total']);
    }

    public function test_receiving_follows_deliveries_on_order_and_request(): void
    {
        $order = $this->sentOrder(10);
        $line = $order->items->first();
        $request = MaterialRequest::firstOrFail();

        $receipt = $this->supply->receive($order, [$line->id => 4], ['purchase-receipts/1.jpg'], $this->admin, 'ناقص 6');
        $this->assertSame(['purchase-receipts/1.jpg'], $receipt->photos);
        $this->assertSame('4.000', $line->fresh()->received_quantity);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $order->fresh()->status);
        $this->assertSame(MaterialRequestStatus::PartiallyReceived, $request->fresh()->status);

        $this->assertRefused(fn () => $this->supply->receive($order->fresh(), [$line->id => 7], [], $this->admin), 'والمتبقي من الأمر 6');
        $this->assertRefused(fn () => $this->supply->receive($order->fresh(), [$line->id => 0], [], $this->admin), 'لسطر واحد على الأقل');

        $this->supply->receive($order->fresh(), [$line->id => 6], [], $this->admin);
        $this->assertSame(PurchaseOrderStatus::Received, $order->fresh()->status);
        $this->assertSame(MaterialRequestStatus::Received, $request->fresh()->status);
        $this->assertCount(2, $order->fresh()->receipts);
        $this->assertRefused(fn () => $this->supply->receive($order->fresh(), [$line->id => 1], [], $this->admin), 'مش مستني توريد');
    }

    public function test_only_site_and_purchasing_can_record_deliveries(): void
    {
        $order = $this->sentOrder(10);
        $worker = $this->userWithRole('worker');
        $supervisor = $this->userWithRole('supervisor');
        $this->project->update(['project_manager_id' => $supervisor->id]);
        $lineId = $order->items->first()->id;

        $this->assertRefused(fn () => $this->supply->receive($order, [$lineId => 1], [], $worker), 'ليس لديك صلاحية');

        $this->supply->receive($order, [$lineId => 1], [], $supervisor);
        $this->assertSame('1.000', $order->items()->first()->received_quantity);
    }

    public function test_cancelling_an_order_keeps_what_arrived_and_frees_the_rest(): void
    {
        $line = $this->line($this->plumbingItem);
        $order = $this->sentOrder(10, 100);
        $request = MaterialRequest::firstOrFail();
        $this->supply->receive($order, [$order->items->first()->id => 3], [], $this->admin);

        $this->assertRefused(fn () => $this->supply->cancelOrder($order->fresh(), $this->admin, ''), 'سبب إلغاء');
        $this->supply->cancelOrder($order->fresh(), $this->admin, 'المورد اتأخر');

        $this->assertSame(PurchaseOrderStatus::Cancelled, $order->fresh()->status);
        $item = $request->items()->first();
        $this->assertSame(3.0, $item->orderedQuantity());
        $this->assertSame(7.0, $item->remainingToOrder());
        $this->assertSame(MaterialRequestStatus::PartiallyReceived, $request->fresh()->status);
        // Only the 3 received stay committed (not invoiced yet).
        $this->assertSame(300.0, app(ProjectBudgetService::class)->committed($this->project)[(string) $line->id]);

        // The rest goes to another supplier.
        $other = Supplier::create(['name' => 'مورد تاني', 'is_active' => true]);
        $second = $this->supply->orderFromRequests($this->project, [$request->fresh()], $other->id, [], $this->admin);
        $this->assertSame('7.000', $second->items->first()->quantity);
    }

    public function test_the_supplier_invoice_links_to_the_order_and_shows_the_differences(): void
    {
        $line = $this->line($this->plumbingItem);
        $order = $this->sentOrder(10, 100);
        $orderLine = $order->items->first();
        $this->supply->receive($order, [$orderLine->id => 8], [], $this->admin);

        $defaults = $this->supply->invoiceDefaults($order->fresh());
        $this->assertSame([['purchase_order_item_id' => $orderLine->id, 'description' => 'ماسورة', 'quantity' => 8.0, 'unit_price' => 100.0]], $defaults);

        // The supplier billed 9 at 105.
        $expense = $this->supply->recordInvoice($order->fresh(), ['invoice_number' => 'INV-77', 'expense_date' => '2026-12-12'], [
            ['purchase_order_item_id' => $orderLine->id, 'quantity' => 9, 'unit_price' => 105],
        ], $this->admin);

        $this->assertSame('approved', $expense->status);
        $this->assertSame('945.00', $expense->amount);
        $this->assertSame($this->supplier->id, $expense->supplier_id);
        $this->assertSame($order->id, $expense->purchase_order_id);
        $item = $expense->items->first();
        $this->assertSame($orderLine->id, $item->purchase_order_item_id);
        $this->assertSame($line->id, $item->budget_line_id);
        $this->assertSame($this->pipe->id, $item->material_id);

        $row = $this->supply->reconciliation($order->fresh())->first();
        $this->assertSame(105.0, $row['invoice_price']);
        $this->assertSame(5.0, $row['price_diff']);
        $this->assertSame(1.0, $row['quantity_diff'], 'billed one more than arrived');

        // Committed: 10 ordered − 9 invoiced = 1 × 100.
        $this->assertSame(100.0, app(ProjectBudgetService::class)->committed($this->project)[(string) $line->id]);
        $this->assertSame([], $this->supply->invoiceDefaults($order->fresh()), 'nothing received is left to bill');
    }

    public function test_invoice_lines_cannot_point_at_another_projects_order(): void
    {
        $order = $this->sentOrder(5);
        $other = $this->makeProject();
        $expense = ProjectExpense::create([
            'project_id' => $other->id, 'title' => 'فاتورة', 'expense_date' => now()->toDateString(),
            'amount' => 100, 'payment_source' => 'company_fund', 'status' => 'draft',
        ]);

        $this->assertRefused(fn () => $expense->items()->create([
            'purchase_order_item_id' => $order->items->first()->id, 'description' => 'ماسورة', 'quantity' => 1, 'unit_price' => 100,
        ]), 'سطر أمر الشراء المختار مش تبع مشروع الفاتورة');
        $this->assertRefused(fn () => $expense->update(['purchase_order_id' => $order->id]), 'أمر الشراء المختار مش تبع مشروع الفاتورة');
    }

    public function test_a_newer_estimate_version_moves_requests_and_orders_to_the_new_lines(): void
    {
        $old = $this->line($this->plumbingItem);
        $order = $this->sentOrder(10);
        $request = MaterialRequest::firstOrFail();

        $this->plumbingItem->update(['quantity' => 4]);
        $this->approveEstimate();

        $new = $this->line($this->plumbingItem);
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame($new->id, $order->items()->first()->budget_line_id);
        $this->assertSame($new->id, $request->fresh()->budget_line_id);
        $this->assertSame($new->id, $request->items()->first()->budget_line_id);
        $this->assertSame(1100.0, app(ProjectBudgetService::class)->committed($this->project)[(string) $new->id]);
    }

    // ───────────── Screens ─────────────

    public function test_the_site_requests_and_the_office_approves_and_orders_from_the_screens(): void
    {
        $supervisor = $this->userWithRole('supervisor');
        $this->project->update(['project_manager_id' => $supervisor->id]);
        $line = $this->line($this->plumbingItem);
        $this->actingAs($supervisor);

        Livewire::test(MaterialRequestsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->assertTableActionVisible('new_request')
            ->callTableAction('new_request', data: [
                // Lines first: picking the budget line only fills an empty list.
                'items' => [['material_id' => $this->pipe->id, 'description' => 'ماسورة', 'quantity' => 8, 'unit' => 'linear_m']],
                'budget_line_id' => $line->id,
                'needed_by_date' => now()->addDays(3)->toDateString(),
                'submit_now' => true,
            ])
            ->assertHasNoTableActionErrors();

        $request = MaterialRequest::firstOrFail();
        $this->assertSame(MaterialRequestStatus::Submitted, $request->status);
        $this->assertFalse($request->over_budget, (string) $request->over_budget_note);
        $this->assertSame($supervisor->id, $request->requested_by);

        Livewire::test(MaterialRequestsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('approve', $request)
            ->assertTableActionHidden('order', $request);

        $this->actingAs($this->admin);
        Livewire::test(MaterialRequestsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('approve', $request)
            ->assertHasNoTableActionErrors()
            ->callTableAction('order', $request->fresh(), data: ['supplier_id' => $this->supplier->id])
            ->assertHasNoTableActionErrors();

        $order = PurchaseOrder::firstOrFail();
        $this->assertSame(PurchaseOrderStatus::Draft, $order->status);
        $this->assertSame('8.000', $order->items->first()->quantity);
    }

    public function test_orders_are_sent_received_with_photos_and_invoiced_from_the_screens(): void
    {
        $request = $this->approvedRequest(10);
        $order = $this->supply->orderFromRequests($this->project, [$request], $this->supplier->id, [], $this->admin);
        $component = Livewire::test(PurchaseOrdersRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk();

        $component->callTableAction('send', $order->fresh())->assertHasNoTableActionErrors();
        $this->assertSame(PurchaseOrderStatus::Sent, $order->fresh()->status);

        // The supervisor records the delivery with a photo.
        $supervisor = $this->userWithRole('supervisor');
        $this->project->update(['project_manager_id' => $supervisor->id]);
        $this->actingAs($supervisor);
        $line = $order->items()->first();

        Livewire::test(PurchaseOrdersRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('send', $order->fresh())
            ->assertTableActionHidden('invoice', $order->fresh())
            ->callTableAction('receive', $order->fresh(), data: [
                'lines' => [['id' => $line->id, 'label' => 'ماسورة', 'quantity' => 10]],
                'photos' => [UploadedFile::fake()->image('delivery.jpg')],
                'received_at' => now()->format('Y-m-d H:i'),
            ])
            ->assertHasNoTableActionErrors();

        $order->refresh();
        $this->assertSame(PurchaseOrderStatus::Received, $order->status);
        $receipt = $order->receipts()->firstOrFail();
        $this->assertSame($supervisor->id, $receipt->received_by);
        Storage::disk('public')->assertExists($receipt->photos[0]);

        $this->actingAs($this->admin);
        Livewire::test(PurchaseOrdersRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('invoice', $order, data: [
                'invoice_number' => 'S-1',
                'expense_date' => now()->toDateString(),
                'payment_source' => 'company_fund',
                'lines' => [['purchase_order_item_id' => $line->id, 'quantity' => 10, 'unit_price' => 100]],
            ])
            ->assertHasNoTableActionErrors()
            ->mountTableAction('details', $order->fresh())
            ->assertSee('S-1')
            ->assertSee('مرات الاستلام');

        $this->assertSame(1, $order->expenses()->count());

        Livewire::test(BudgetRelationManager::class, ['ownerRecord' => $this->project->fresh(), 'pageClass' => ViewProject::class])
            ->assertOk()
            ->assertSee('ملتزم بيه');
    }

    public function test_picking_a_budget_line_fills_the_request_with_what_is_left(): void
    {
        $this->approvedRequest(15);
        $line = $this->line($this->plumbingItem);

        $component = Livewire::test(MaterialRequestsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('new_request')
            ->setTableActionData(['budget_line_id' => $line->id]);

        $items = array_values($component->get('mountedTableActionsData.0.items'));
        $this->assertCount(1, $items);
        $this->assertSame($this->pipe->id, $items[0]['material_id']);
        $this->assertSame(5.0, (float) $items[0]['quantity']);
    }

    public function test_a_worker_sees_requests_but_not_orders(): void
    {
        $worker = $this->userWithRole('worker');
        $this->project->update(['project_manager_id' => $worker->id]);
        $this->actingAs($worker);

        $this->assertTrue(MaterialRequestsRelationManager::canViewForRecord($this->project, ViewProject::class));
        $this->assertFalse(PurchaseOrdersRelationManager::canViewForRecord($this->project, ViewProject::class));
    }
}
