{{-- Materials of one estimate line with the price history used for its risk. Expects $item. --}}
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
@endphp

@if ($item->materials->isEmpty())
    <p style="opacity:.7;">البند ده مافيهوش خامات (مصنعية بس).</p>
@else
    <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead>
                <tr style="text-align:start;opacity:.75;">
                    <th style="padding:6px;text-align:start;">الخامة</th>
                    <th style="padding:6px;text-align:start;">الكمية</th>
                    <th style="padding:6px;text-align:start;">السعر وقت الإصدار</th>
                    <th style="padding:6px;text-align:start;">آخر فاتورة</th>
                    <th style="padding:6px;text-align:start;">متوسط الفواتير</th>
                    <th style="padding:6px;text-align:start;">اتجاه السعر (6 شهور)</th>
                    <th style="padding:6px;text-align:start;">الإجمالي</th>
                    <th style="padding:6px;text-align:start;">المخاطرة</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($item->materials as $line)
                    @php $trend = $line->trend_percent === null ? null : (float) $line->trend_percent; @endphp
                    <tr style="border-top:1px solid rgba(148,163,184,.2);">
                        <td style="padding:6px;font-weight:700;">{{ $line->name }}</td>
                        <td style="padding:6px;">{{ $qty($line->quantity) }} {{ \App\Enums\MaterialUnit::tryFrom((string) $line->unit)?->shortLabel() }}</td>
                        <td style="padding:6px;">{{ $money($line->unit_price) }}</td>
                        <td style="padding:6px;">{{ $money($line->last_invoice_price) }}</td>
                        <td style="padding:6px;">{{ $money($line->avg_invoice_price) }}</td>
                        <td style="padding:6px;color:{{ $trend === null ? 'inherit' : ($trend > 0 ? '#dc2626' : '#059669') }};">
                            {{ $trend === null ? '—' : ($trend > 0 ? '▲ ' : '▼ ').abs($trend).'%' }}
                        </td>
                        <td style="padding:6px;">{{ $money($line->total) }}</td>
                        <td style="padding:6px;color:#d97706;font-weight:700;">{{ $qty($line->risk_percent) }}% · {{ $money($line->risk_amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p style="font-size:12px;opacity:.7;margin-top:10px;">
        مخاطرة الخامة = الأكبر بين مخاطرة المقايسة ومخاطرة الخامة نفسها + (الزيادة الشهرية أو اتجاه السعر ÷ 6) × الشهور لحد ما البند يبدأ، بحد أقصى 50%.
        @if ((float) $item->labor_total > 0) المصنعية عليها مخاطرة المقايسة للمصنعية. @endif
    </p>
@endif
