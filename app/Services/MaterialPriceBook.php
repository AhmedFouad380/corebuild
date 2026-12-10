<?php

namespace App\Services;

use App\Enums\MaterialPriceSource;
use App\Models\Material;
use App\Models\MaterialPrice;
use Illuminate\Support\Carbon;

/**
 * Price comparisons for a material: today's price against past invoices.
 *
 * Used by the material screens now, and by estimates (phase 4) and invoice lines (phase 2)
 * to show "estimated vs last invoice vs this price".
 */
class MaterialPriceBook
{
    public const INVOICE_AVERAGE_DAYS = 90;

    public const TREND_DAYS = 180;

    /**
     * @return array{
     *     current_price: ?float, current_at: ?Carbon, current_source: ?MaterialPriceSource, is_stale: bool,
     *     last_invoice_price: ?float, last_invoice_at: ?Carbon,
     *     avg_invoice_price: ?float, invoice_samples: int,
     *     min_price: ?float, max_price: ?float, trend_percent: ?float, trend_samples: int,
     *     current_vs_last_invoice_percent: ?float
     * }
     */
    public function stats(Material $material): array
    {
        $lastInvoice = $material->prices()
            ->where('source', MaterialPriceSource::Invoice)
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->first();

        $invoiceWindow = $material->prices()
            ->where('source', MaterialPriceSource::Invoice)
            ->where('recorded_at', '>=', now()->subDays(self::INVOICE_AVERAGE_DAYS));

        $trend = $material->prices()
            ->where('recorded_at', '>=', now()->subDays(self::TREND_DAYS))
            ->orderBy('recorded_at')->orderBy('id')
            ->get(['unit_price', 'recorded_at']);

        $current = $material->current_price !== null ? (float) $material->current_price : null;
        $lastInvoicePrice = $lastInvoice ? (float) $lastInvoice->unit_price : null;

        return [
            'current_price' => $current,
            'current_at' => $material->current_price_at,
            'current_source' => $material->current_price_source,
            'is_stale' => $material->isPriceStale(),
            'last_invoice_price' => $lastInvoicePrice,
            'last_invoice_at' => $lastInvoice?->recorded_at,
            'avg_invoice_price' => $this->round($invoiceWindow->avg('unit_price')),
            'invoice_samples' => (clone $invoiceWindow)->count(),
            'min_price' => $this->round($trend->min('unit_price')),
            'max_price' => $this->round($trend->max('unit_price')),
            'trend_percent' => $trend->count() >= 2
                ? $this->percentChange((float) $trend->first()->unit_price, (float) $trend->last()->unit_price)
                : null,
            'trend_samples' => $trend->count(),
            'current_vs_last_invoice_percent' => $current !== null && $lastInvoicePrice !== null
                ? $this->percentChange($lastInvoicePrice, $current)
                : null,
        ];
    }

    /**
     * Percentage change from $from to $to, rounded to one decimal (null when $from is 0).
     */
    public function percentChange(float $from, float $to): ?float
    {
        if ($from <= 0) {
            return null;
        }

        return round(($to - $from) / $from * 100, 1);
    }

    /**
     * Records a price by hand (supplier quote, market check or manual update).
     *
     * @param  array{supplier_id?: ?int, supplier_name?: ?string, recorded_at?: mixed, notes?: ?string}  $details
     */
    public function record(Material $material, float $unitPrice, MaterialPriceSource $source, array $details = []): MaterialPrice
    {
        return $material->prices()->create([
            'unit_price' => $unitPrice,
            'source' => $source,
            'supplier_id' => $details['supplier_id'] ?? null,
            'supplier_name' => $details['supplier_name'] ?? null,
            'recorded_at' => $details['recorded_at'] ?? now(),
            'notes' => $details['notes'] ?? null,
        ]);
    }

    private function round(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 2);
    }
}
