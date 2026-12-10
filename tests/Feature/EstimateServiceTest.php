<?php

namespace Tests\Feature;

use App\Enums\EstimateStatus;
use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Models\Estimate;
use App\Models\Material;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\EstimateService;
use App\Services\ProjectItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class EstimateServiceTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private EstimateService $service;

    /** Settings with round numbers: 5% base, 2% a month, 3% labor, 10% fee, 4 months. */
    private array $settings = [
        'expected_start_date' => '2026-12-01',
        'duration_months' => 4,
        'material_risk_percent' => 5,
        'labor_risk_percent' => 3,
        'monthly_escalation_percent' => 2,
        'fee_percent' => 10,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->project = $this->makeProject(); // cost_plus_percent contract
        $this->service = app(EstimateService::class);

        // Plumbing (first section, month 0) and painting (later section).
        $pipe = Material::create(['name' => 'ماسورة', 'unit' => MaterialUnit::LinearMeter, 'current_price' => 100]);
        $paint = Material::create(['name' => 'دهان', 'unit' => MaterialUnit::Liter, 'current_price' => 50]);

        $plumbing = WorkItem::create(['name' => 'تأسيس سباكة', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Plumbing, 'labor_rate' => 100]);
        $plumbing->materials()->create(['material_id' => $pipe->id, 'quantity_per_unit' => 10, 'waste_percent' => 0]);

        $painting = WorkItem::create(['name' => 'دهانات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting, 'labor_rate' => 10]);
        $painting->materials()->create(['material_id' => $paint->id, 'quantity_per_unit' => 0.2, 'waste_percent' => 0]);

        $items = app(ProjectItemsService::class);
        $items->addFromCatalog($this->project, $plumbing, 2);    // materials 2,000 · labor 200
        $items->addFromCatalog($this->project, $painting, 100);  // materials 1,000 · labor 1,000
    }

    private function issue(): Estimate
    {
        return $this->service->issue($this->project, $this->settings);
    }

    public function test_risk_grows_with_how_late_an_item_starts(): void
    {
        $estimate = $this->issue();
        [$plumbing, $painting] = $estimate->items->all();

        // Plumbing at month 0: 5% on materials (100) + 3% on labor (6).
        $this->assertSame('0.0', $plumbing->months_until_start);
        $this->assertSame('106.00', $plumbing->risk_amount);

        // Painting is the 2nd of 2 sections: month 2 of 4 → 5% + 2% x 2 = 9% on materials (90) + 3% labor (30).
        $this->assertSame('2.0', $painting->months_until_start);
        $this->assertSame('9.00', $painting->materials->first()->risk_percent);
        $this->assertSame('120.00', $painting->risk_amount);
    }

    public function test_fee_is_on_cost_only_and_reserve_is_a_separate_line(): void
    {
        $estimate = $this->issue();

        $this->assertSame('4200.00', $estimate->cost_total);
        $this->assertSame('226.00', $estimate->risk_total);
        $this->assertSame('420.00', $estimate->fee_total);     // 10% of 4,200, not of the reserve
        $this->assertSame('4846.00', $estimate->grand_total);
        $this->assertTrue($estimate->isTransparent());
        $this->assertSame('2200.00', $estimate->items->first()->client_total); // client sees the cost per item
        $this->assertStringContainsString('يُرد للعميل', $estimate->terms);
    }

    public function test_fixed_price_embeds_reserve_and_fee_in_each_item(): void
    {
        $estimate = $this->service->issue($this->project, $this->settings + ['pricing_model' => 'fixed_price']);

        $plumbing = $estimate->items->first();
        $this->assertSame('2526.00', $plumbing->client_total); // 2,200 + 106 + 220
        $this->assertSame('4846.00', $estimate->grand_total);
        $this->assertFalse($estimate->isTransparent());
    }

    public function test_estimate_is_a_snapshot(): void
    {
        $estimate = $this->issue();

        $this->project->items()->first()->update(['quantity' => 50]);

        $this->assertSame('4200.00', $estimate->fresh()->cost_total);

        $this->expectException(BusinessRuleException::class);
        $estimate->update(['fee_percent' => 20]);
    }

    public function test_risk_override_before_sending_only(): void
    {
        $estimate = $this->issue();
        $plumbing = $estimate->items->first();

        $this->service->overrideRisk($plumbing, 10, 'مواسير سعرها بيتحرك');
        $this->assertSame('220.00', $plumbing->fresh()->risk_amount);
        $this->assertSame('340.00', $estimate->fresh()->risk_total);

        $this->service->overrideRisk($plumbing->fresh(), null);
        $this->assertSame('106.00', $plumbing->fresh()->risk_amount);

        $this->service->send($estimate->fresh());
        $this->expectException(BusinessRuleException::class);
        $this->service->overrideRisk($plumbing->fresh(), 20, 'x');
    }

    public function test_versions_and_client_approval(): void
    {
        $first = $this->issue();
        $second = $this->issue();

        $this->assertSame(2, $second->version);
        $this->assertSame('EST-'.$this->project->project_code.'-V2', $second->number);
        $this->assertSame(EstimateStatus::Superseded, $first->fresh()->status);

        $this->service->send($second);
        $client = $this->userWithRole('client');
        $this->service->decide($second->fresh(), EstimateStatus::Approved, $client, null, '10.0.0.1');

        $second->refresh();
        $this->assertSame(EstimateStatus::Approved, $second->status);
        $this->assertSame('10.0.0.1', $second->decision_ip);
        $this->assertSame($second->id, $this->project->fresh()->approved_estimate_id);

        // A newer approved version replaces the old approval.
        $third = $this->issue();
        $this->assertSame(EstimateStatus::Approved, $second->fresh()->status);
        $this->service->send($third);
        $this->service->decide($third->fresh(), EstimateStatus::Approved, $client);
        $this->assertSame(EstimateStatus::Superseded, $second->fresh()->status);
        $this->assertSame($third->id, $this->project->fresh()->approved_estimate_id);
    }

    public function test_rejection_needs_a_reason(): void
    {
        $estimate = $this->issue();
        $this->service->send($estimate);

        $this->expectException(BusinessRuleException::class);
        $this->service->decide($estimate->fresh(), EstimateStatus::Rejected, null);
    }

    public function test_cannot_issue_with_missing_prices_or_no_quantities(): void
    {
        $noPrice = Material::create(['name' => 'خامة بدون سعر', 'unit' => MaterialUnit::Piece]);
        $this->project->items()->first()->materials()->create(['material_id' => $noPrice->id, 'quantity_per_unit' => 1]);

        try {
            $this->issue();
            $this->fail('Expected missing prices to block issuing.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('خامة بدون سعر', $e->getMessage());
        }

        $empty = $this->makeProject();
        $this->expectException(BusinessRuleException::class);
        $this->service->issue($empty, $this->settings);
    }

    public function test_print_page_for_staff_and_client(): void
    {
        $estimate = $this->issue();

        $this->get(route('estimates.print', ['estimate' => $estimate, 'internal' => 1]))
            ->assertOk()
            ->assertSee('نسخة داخلية')
            ->assertSee('قيمة المخاطرة');

        $clientUser = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $clientUser->id]);
        $this->actingAs($clientUser);

        // Not sent yet: the client can't see it.
        $this->get(route('estimates.print', $estimate))->assertForbidden();

        $this->service->send($estimate);
        $this->get(route('estimates.print', ['estimate' => $estimate, 'internal' => 1]))
            ->assertOk()
            ->assertSee('احتياطي تقلب الأسعار')
            ->assertDontSee('قيمة المخاطرة');
    }
}
