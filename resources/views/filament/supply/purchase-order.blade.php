{{-- Details of a purchase order. Expects $order (with supplier, receipts.items.orderItem, receipts.receiver, expenses), $rows (MaterialSupplyService::reconciliation) and $money (bool). --}}
@php
    $qty = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $chip = 'padding: 4px 10px; border-radius: 999px; background: rgba(148,163,184,.15);';
    $disk = \Illuminate\Support\Facades\Storage::disk(\App\Models\PurchaseOrderReceipt::DISK);
@endphp
<div dir="rtl" style="display: flex; flex-direction: column; gap: 14px; font-size: 13px;">
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <span style="{{ $chip }}">المورد: <b>{{ $order->supplier?->name }}</b>@if ($order->supplier?->phone) · <span dir="ltr">{{ $order->supplier->phone }}</span>@endif</span>
        <span style="{{ $chip }}">الحالة: <b>{{ $order->status->getLabel() }}</b></span>
        @if ($order->expected_delivery_date)<span style="{{ $chip }}">التوريد المتوقع: <b>{{ $order->expected_delivery_date->format('d/m/Y') }}</b></span>@endif
        @if ($order->sent_at)<span style="{{ $chip }}">اتبعت {{ $order->sent_at->format('d/m/Y') }} · {{ $order->approver?->name }}</span>@endif
        @if ($money)<span style="{{ $chip }}">الإجمالي: <b>{{ number_format((float) $order->total, 2) }} ج.م</b></span>@endif
    </div>

    @if ($order->cancelled_at)
        <div style="padding: 8px 12px; border-radius: 8px; background: rgba(220,38,38,.10);">اتلغى {{ $order->cancelled_at->format('d/m/Y') }} · {{ $order->canceller?->name }}: {{ $order->cancel_reason }}</div>
    @endif
    @if ($order->notes)
        <div>ملاحظات: {{ $order->notes }}</div>
    @endif

    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="text-align: right; border-bottom: 1px solid rgba(148,163,184,.4);">
                <th style="padding: 6px;">الخامة</th>
                <th style="padding: 6px;">المطلوب</th>
                <th style="padding: 6px;">وصل</th>
                <th style="padding: 6px;">في فواتير</th>
                @if ($money)
                    <th style="padding: 6px;">سعر الأمر</th>
                    <th style="padding: 6px;">سعر الفاتورة</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @php $line = $row['line']; @endphp
                <tr style="border-bottom: 1px solid rgba(148,163,184,.2);">
                    <td style="padding: 6px;"><b>{{ $line->description }}</b>@if ($line->budgetLine)<div style="opacity: .7;">{{ $line->budgetLine->name }}</div>@endif</td>
                    <td style="padding: 6px;">{{ $qty($row['ordered']) }} {{ $line->unit?->getLabel() }}</td>
                    <td style="padding: 6px; {{ $row['received'] + 0.0005 < $row['ordered'] ? 'color: #d97706;' : 'color: #059669;' }}">{{ $qty($row['received']) }}</td>
                    <td style="padding: 6px; {{ $row['quantity_diff'] > 0.0005 ? 'color: #dc2626; font-weight: 700;' : '' }}">
                        {{ $qty($row['invoiced']) }}
                        @if ($row['quantity_diff'] > 0.0005)<div style="font-size: 11px;">فاتورة أكتر من اللي وصل بـ {{ $qty($row['quantity_diff']) }}</div>@endif
                    </td>
                    @if ($money)
                        <td style="padding: 6px;">{{ number_format((float) $line->unit_price, 2) }}</td>
                        <td style="padding: 6px; {{ ($row['price_diff'] ?? 0) > 0 ? 'color: #dc2626; font-weight: 700;' : (($row['price_diff'] ?? 0) < 0 ? 'color: #059669;' : '') }}">
                            {{ $row['invoice_price'] === null ? '—' : number_format($row['invoice_price'], 2) }}
                            @if ($row['price_diff'])<div style="font-size: 11px;" dir="ltr">{{ $row['price_diff'] > 0 ? '+' : '' }}{{ number_format($row['price_diff'], 2) }}</div>@endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <div>
        <b>مرات الاستلام</b>
        @forelse ($order->receipts as $receipt)
            <div style="border: 1px solid rgba(148,163,184,.3); border-radius: 10px; padding: 10px; margin-top: 8px;">
                <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px;">
                    <span>{{ $receipt->received_at->format('d/m/Y H:i') }} · استلمها {{ $receipt->receiver?->name ?? '—' }}</span>
                    <span style="opacity: .8;">{{ $receipt->items->map(fn ($i) => $i->orderItem?->description.': '.$qty($i->quantity))->join(' · ') }}</span>
                </div>
                @if ($receipt->notes)<div style="margin-top: 4px;">{{ $receipt->notes }}</div>@endif
                @if (! empty($receipt->photos))
                    <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px;">
                        @foreach ($receipt->photos as $photo)
                            <a href="{{ $disk->url($photo) }}" target="_blank"><img src="{{ $disk->url($photo) }}" alt="" style="width: 110px; height: 80px; object-fit: cover; border-radius: 6px;"></a>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div style="opacity: .7; margin-top: 6px;">لسه مفيش خامات وصلت.</div>
        @endforelse
    </div>

    @if ($order->expenses->isNotEmpty())
        <div>
            <b>فواتير المورد</b>
            @foreach ($order->expenses as $expense)
                <div style="margin-top: 6px;">
                    {{ $expense->expense_date?->format('d/m/Y') }} · {{ $expense->invoice_number ? 'فاتورة رقم '.$expense->invoice_number : $expense->title }}
                    @if ($money) · <b>{{ number_format((float) $expense->amount, 2) }} ج.م</b>@endif
                    · {{ ['approved' => 'معتمدة', 'pending_review' => 'مستنية المراجعة', 'draft' => 'مسودة', 'rejected' => 'مرفوضة'][$expense->status] ?? $expense->status }}
                </div>
            @endforeach
        </div>
    @endif
</div>
