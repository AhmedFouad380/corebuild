{{-- Details of a material request. Expects $request (with items, requester, approver, rejecter, budgetLine) and $money (bool). --}}
@php
    $qty = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $chip = 'padding: 4px 10px; border-radius: 999px; background: rgba(148,163,184,.15);';
@endphp
<div dir="rtl" style="display: flex; flex-direction: column; gap: 14px; font-size: 13px;">
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <span style="{{ $chip }}">الحالة: <b>{{ $request->status->getLabel() }}</b></span>
        <span style="{{ $chip }}">طلبه: <b>{{ $request->requester?->name ?? '—' }}</b> · {{ $request->created_at?->format('d/m/Y') }}</span>
        @if ($request->needed_by_date)
            <span style="{{ $chip }}">مطلوب قبل: <b>{{ $request->needed_by_date->format('d/m/Y') }}</b></span>
        @endif
        @if ($request->budgetLine)
            <span style="{{ $chip }}">البند: <b>{{ $request->budgetLine->name }}</b></span>
        @endif
        @if ($money)
            <span style="{{ $chip }}">القيمة التقديرية: <b>{{ number_format($request->estimatedTotal(), 0) }} ج.م</b></span>
        @endif
    </div>

    @if ($request->over_budget)
        <div style="padding: 10px 12px; border-radius: 8px; background: rgba(220,38,38,.10); color: #b91c1c;">
            ⚠️ فوق المقدّر في المقايسة: {{ $request->over_budget_note }}
            @if ($request->override_reason)<div style="margin-top: 4px; color: inherit;">سبب الاعتماد: {{ $request->override_reason }}</div>@endif
        </div>
    @endif
    @if ($request->approved_at)
        <div style="padding: 8px 12px; border-radius: 8px; background: rgba(16,185,129,.10);">اعتمده {{ $request->approver?->name }} · {{ $request->approved_at->format('d/m/Y H:i') }}</div>
    @endif
    @if ($request->rejected_at)
        <div style="padding: 8px 12px; border-radius: 8px; background: rgba(220,38,38,.10);">رفضه {{ $request->rejecter?->name }} · {{ $request->rejected_at->format('d/m/Y H:i') }}: {{ $request->rejection_reason }}</div>
    @endif
    @if ($request->notes)
        <div>ملاحظات: {{ $request->notes }}</div>
    @endif

    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="text-align: right; border-bottom: 1px solid rgba(148,163,184,.4);">
                <th style="padding: 6px;">الخامة</th>
                <th style="padding: 6px;">المطلوب</th>
                <th style="padding: 6px;">المقدّر بالمقايسة</th>
                <th style="padding: 6px;">كان متبقي</th>
                <th style="padding: 6px;">في أوامر شراء</th>
                <th style="padding: 6px;">وصل</th>
                @if ($money)<th style="padding: 6px;">سعر تقديري</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($request->items as $item)
                <tr style="border-bottom: 1px solid rgba(148,163,184,.2); {{ $item->exceedsBudgetQuantity() ? 'background: rgba(220,38,38,.06);' : '' }}">
                    <td style="padding: 6px;">
                        <b>{{ $item->description }}</b>
                        @if ($item->budgetLine && $item->budget_line_id !== $request->budget_line_id)<div style="opacity: .7;">{{ $item->budgetLine->name }}</div>@endif
                    </td>
                    <td style="padding: 6px;">{{ $qty($item->quantity) }} {{ $item->unit?->getLabel() }}</td>
                    <td style="padding: 6px;">{{ $qty($item->budget_quantity) }}</td>
                    <td style="padding: 6px; {{ $item->exceedsBudgetQuantity() ? 'color: #dc2626; font-weight: 700;' : '' }}">{{ $qty($item->budget_quantity_remaining) }}</td>
                    <td style="padding: 6px;">{{ $qty($item->orderedQuantity()) }}</td>
                    <td style="padding: 6px;">{{ $qty($item->receivedQuantity()) }}</td>
                    @if ($money)<td style="padding: 6px;">{{ $item->estimated_unit_price === null ? '—' : number_format((float) $item->estimated_unit_price, 2) }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
