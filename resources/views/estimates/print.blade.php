<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $estimate->number }}</title>
    <style>
        body { font-family: "Cairo", "Segoe UI", Tahoma, sans-serif; color: #111827; margin: 0; background: #f3f4f6; }
        .page { max-width: 960px; margin: 24px auto; background: #fff; padding: 32px 40px; border-radius: 12px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #f59e0b; padding-bottom: 16px; }
        .brand { font-size: 24px; font-weight: 800; }
        .meta td { padding: 2px 8px; font-size: 13px; }
        .est-section { font-size: 15px; margin: 22px 0 6px; color: #b45309; }
        .est-table, .est-totals { width: 100%; border-collapse: collapse; font-size: 13px; }
        .est-table th { background: #f9fafb; text-align: start; padding: 7px; border-bottom: 1px solid #e5e7eb; }
        .est-table td { padding: 7px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .est-totals { margin-top: 24px; max-width: 520px; margin-inline-start: auto; }
        .est-totals td { padding: 6px 8px; border-bottom: 1px solid #f1f5f9; }
        .est-totals td:last-child { text-align: end; white-space: nowrap; }
        .est-strong td { font-weight: 700; }
        .est-grand td { font-weight: 800; font-size: 16px; background: #fffbeb; }
        .est-muted { color: #6b7280; font-size: 12px; }
        .est-box { margin-top: 16px; padding: 10px 12px; background: #f9fafb; border-radius: 8px; font-size: 12px; }
        .est-terms { font-size: 13px; line-height: 1.8; }
        .status { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #fef3c7; font-size: 12px; }
        .toolbar { text-align: center; margin: 16px; }
        .toolbar button { background: #f59e0b; color: #fff; border: 0; padding: 10px 22px; border-radius: 8px; font-size: 15px; cursor: pointer; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; border-radius: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar"><button onclick="window.print()">طباعة / حفظ PDF</button></div>
<div class="page">
    <div class="head">
        <div>
            <div class="brand">إتقان</div>
            <div class="est-muted">{{ $internal ? 'نسخة داخلية' : 'مقايسة تقديرية' }}</div>
        </div>
        <table class="meta">
            <tr><td>رقم المقايسة</td><td><strong>{{ $estimate->number }}</strong></td></tr>
            <tr><td>المشروع</td><td>{{ $estimate->project?->name }}</td></tr>
            <tr><td>العميل</td><td>{{ $estimate->project?->client?->name }}</td></tr>
            <tr><td>طريقة التسعير</td><td>{{ $estimate->pricingModelLabel() }}</td></tr>
            <tr><td>تاريخ الإصدار</td><td>{{ $estimate->issued_at?->format('Y-m-d') }}</td></tr>
            @if ($estimate->valid_until)
                <tr><td>سارية حتى</td><td>{{ $estimate->valid_until->format('Y-m-d') }}</td></tr>
            @endif
            <tr><td>الحالة</td><td><span class="status">{{ $estimate->status->getLabel() }}</span></td></tr>
        </table>
    </div>

    @include('estimates.document', ['estimate' => $estimate, 'internal' => $internal])

    @if ($estimate->decided_at)
        <div class="est-box">
            قرار العميل: <strong>{{ $estimate->status->getLabel() }}</strong>
            بتاريخ {{ $estimate->decided_at->format('Y-m-d H:i') }}
            @if ($estimate->decider) بواسطة {{ $estimate->decider->name }} @endif
            @if ($estimate->decision_note)<div>{{ $estimate->decision_note }}</div>@endif
        </div>
    @endif
</div>
</body>
</html>
