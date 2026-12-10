{{-- Estimate body, shared by the print page and the client portal. Expects $estimate, $internal. --}}
@php
    $money = fn ($value) => number_format((float) $value, 2);
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
    $groups = $estimate->items->groupBy(fn ($item) => $item->section?->getLabel() ?? 'بنود أخرى');
    $transparent = $estimate->isTransparent();
@endphp

<div class="est-doc">
    @foreach ($groups as $section => $items)
        <h3 class="est-section">{{ $section }}</h3>
        <table class="est-table">
            <thead>
                <tr>
                    <th style="width:36%">البند</th>
                    <th>الكمية</th>
                    <th>سعر الوحدة</th>
                    <th>الإجمالي</th>
                    @if ($internal)
                        <th>يبدأ بعد</th>
                        <th>المخاطرة</th>
                        <th>قيمة المخاطرة</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    @php $lineTotal = $transparent ? $item->cost_total : $item->client_total; @endphp
                    <tr>
                        <td>
                            <strong>{{ $item->name }}</strong>
                            @if ($internal && $item->craftsman_name)
                                <div class="est-muted">الصنايعي: {{ $item->craftsman_name }}</div>
                            @endif
                        </td>
                        <td>{{ $qty($item->quantity) }} {{ $item->unit?->shortLabel() }}</td>
                        <td>{{ $money((float) $item->quantity > 0 ? (float) $lineTotal / (float) $item->quantity : 0) }}</td>
                        <td><strong>{{ $money($lineTotal) }}</strong></td>
                        @if ($internal)
                            <td>{{ $qty($item->months_until_start) }} شهر</td>
                            <td>{{ $qty($item->risk_percent) }}%@if ($item->risk_overridden) <span class="est-muted">(يدوي)</span>@endif</td>
                            <td>{{ $money($item->risk_amount) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="est-totals">
        @if ($transparent)
            <tr><td>تكلفة الخامات التقديرية</td><td>{{ $money($estimate->materials_total) }} ج.م</td></tr>
            <tr><td>تكلفة المصنعيات التقديرية</td><td>{{ $money($estimate->labor_total) }} ج.م</td></tr>
            <tr class="est-strong"><td>إجمالي التكلفة التقديرية</td><td>{{ $money($estimate->cost_total) }} ج.م</td></tr>
            <tr><td>نسبة الإشراف ({{ $qty($estimate->fee_percent) }}% على المصروف الفعلي)</td><td>{{ $money($estimate->fee_total) }} ج.م</td></tr>
            <tr><td>احتياطي تقلب الأسعار <span class="est-muted">(مسترد بالكامل لو ما اتصرفش)</span></td><td>{{ $money($estimate->risk_total) }} ج.م</td></tr>
        @endif
        <tr class="est-grand"><td>الإجمالي المتوقع</td><td>{{ $money($estimate->grand_total) }} ج.م</td></tr>
    </table>

    @if ($transparent)
        <p class="est-muted" style="margin-top:8px">
            الحساب النهائي بالمصروف الفعلي بالفواتير + نسبة الإشراف عليه. احتياطي تقلب الأسعار بيتحصّل مع الدفعات،
            وأي جزء ما اتصرفش بيرجع للعميل في التسوية النهائية.
        </p>
    @endif

    @if ($internal)
        <div class="est-box">
            <strong>إعدادات المخاطرة:</strong>
            مخاطرة الخامات الأساسية {{ $qty($estimate->material_risk_percent) }}% ·
            زيادة شهرية متوقعة {{ $qty($estimate->monthly_escalation_percent) }}% ·
            مخاطرة المصنعية {{ $qty($estimate->labor_risk_percent) }}% ·
            مدة المشروع {{ $qty($estimate->duration_months) }} شهر
            @if ($estimate->stale_prices_count)
                <div style="color:#b45309;margin-top:4px">⚠ {{ $estimate->stale_prices_count }} سعر خامة كان قديم وقت الإصدار.</div>
            @endif
        </div>
    @endif

    @if ($estimate->terms)
        <h3 class="est-section">الشروط</h3>
        <div class="est-terms">{!! nl2br(e($estimate->terms)) !!}</div>
    @endif
</div>
