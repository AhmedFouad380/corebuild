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
        @include('estimates.styles')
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
