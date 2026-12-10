<?php

namespace Tests\Feature;

use App\Enums\MaterialPriceSource;
use App\Enums\MaterialUnit;
use App\Exceptions\BusinessRuleException;
use App\Models\Material;
use App\Models\MaterialPrice;
use App\Models\Supplier;
use App\Services\MaterialPriceBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class MaterialPriceBookTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private function material(array $attributes = []): Material
    {
        return Material::create($attributes + [
            'name' => 'سيراميك 60×60',
            'unit' => MaterialUnit::SquareMeter,
        ]);
    }

    private function invoicePrice(Material $material, float $price, string $daysAgo): MaterialPrice
    {
        return $material->prices()->create([
            'unit_price' => $price,
            'source' => MaterialPriceSource::Invoice,
            'recorded_at' => now()->sub($daysAgo),
        ]);
    }

    public function test_initial_price_on_create_becomes_the_first_history_entry(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        $material = $this->material(['current_price' => 250]);

        $this->assertSame('250.00', $material->current_price);
        $this->assertSame(MaterialPriceSource::Manual, $material->current_price_source);
        $this->assertCount(1, $material->prices);
        $this->assertSame(auth()->id(), $material->prices->first()->recorded_by);
    }

    public function test_current_price_follows_the_newest_recorded_price_only(): void
    {
        $material = $this->material(['current_price' => 250]);
        $book = app(MaterialPriceBook::class);

        $book->record($material, 280, MaterialPriceSource::SupplierQuote);
        $this->assertSame('280.00', $material->fresh()->current_price);

        // A back-dated invoice joins the history but does not replace today's price.
        $this->invoicePrice($material, 200, '40 days');
        $this->assertSame('280.00', $material->fresh()->current_price);
        $this->assertSame(MaterialPriceSource::SupplierQuote, $material->fresh()->current_price_source);
    }

    public function test_editing_the_material_cannot_change_the_cached_price(): void
    {
        $material = $this->material(['current_price' => 250]);

        $material->update(['name' => 'سيراميك 60×60 فرز أول', 'current_price' => 1]);

        $material->refresh();
        $this->assertSame('سيراميك 60×60 فرز أول', $material->name);
        $this->assertSame('250.00', $material->current_price);
    }

    public function test_price_history_is_append_only(): void
    {
        $material = $this->material(['current_price' => 250]);
        $price = $material->prices->first();

        $this->expectException(BusinessRuleException::class);
        $price->update(['unit_price' => 300]);
    }

    public function test_deleting_a_manual_price_restores_the_previous_one(): void
    {
        $material = $this->material(['current_price' => 250]);
        $wrong = app(MaterialPriceBook::class)->record($material, 2500, MaterialPriceSource::Manual);

        $this->assertSame('2500.00', $material->fresh()->current_price);

        $wrong->delete();

        $this->assertSame('250.00', $material->fresh()->current_price);
    }

    public function test_invoice_prices_cannot_be_deleted_from_the_history(): void
    {
        $material = $this->material();
        $invoice = $this->invoicePrice($material, 200, '1 day');

        $this->expectException(BusinessRuleException::class);
        $invoice->delete();
    }

    public function test_zero_price_is_rejected(): void
    {
        $this->expectException(BusinessRuleException::class);

        app(MaterialPriceBook::class)->record($this->material(), 0, MaterialPriceSource::Manual);
    }

    public function test_supplier_name_is_copied_from_the_supplier(): void
    {
        $supplier = Supplier::create(['name' => 'معرض الأمل للسيراميك']);

        $price = app(MaterialPriceBook::class)->record(
            $this->material(), 260, MaterialPriceSource::SupplierQuote, ['supplier_id' => $supplier->id],
        );

        $this->assertSame('معرض الأمل للسيراميك', $price->supplier_name);
    }

    public function test_stats_compare_today_with_past_invoices(): void
    {
        $material = $this->material();
        $this->invoicePrice($material, 200, '150 days');
        $this->invoicePrice($material, 220, '60 days');
        $this->invoicePrice($material, 240, '10 days');
        app(MaterialPriceBook::class)->record($material, 264, MaterialPriceSource::MarketSurvey);

        $stats = app(MaterialPriceBook::class)->stats($material->fresh());

        $this->assertSame(264.0, $stats['current_price']);
        $this->assertSame(240.0, $stats['last_invoice_price']);
        $this->assertSame(10.0, $stats['current_vs_last_invoice_percent']);
        $this->assertSame(230.0, $stats['avg_invoice_price']); // 220 and 240, inside 90 days
        $this->assertSame(2, $stats['invoice_samples']);
        $this->assertSame(200.0, $stats['min_price']);
        $this->assertSame(264.0, $stats['max_price']);
        $this->assertSame(32.0, $stats['trend_percent']);   // 200 -> 264
        $this->assertFalse($stats['is_stale']);
    }

    public function test_price_is_stale_after_the_configured_days(): void
    {
        config(['materials.price_stale_after_days' => 30]);

        $fresh = $this->material(['name' => 'دهان', 'current_price' => 100]);
        $old = $this->material(['name' => 'أسمنت']);
        $this->invoicePrice($old, 90, '45 days');
        $none = $this->material(['name' => 'جبس']);

        $this->assertFalse($fresh->fresh()->isPriceStale());
        $this->assertTrue($old->fresh()->isPriceStale());
        $this->assertTrue($none->fresh()->isPriceStale());
        $this->assertEqualsCanonicalizing(
            [$old->id, $none->id],
            Material::stalePrice()->pluck('id')->all(),
        );
    }
}
