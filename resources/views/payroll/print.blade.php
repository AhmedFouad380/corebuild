{{-- A payroll sheet to sign, or one pay slip per employee. --}}
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $statuses = ['draft' => 'مسودة', 'approved' => 'معتمد', 'paid' => 'اتصرف', 'cancelled' => 'ملغي'];
    $totals = [
        'basic' => $items->sum('basic_salary'),
        'allowances' => $items->sum(fn ($i) => $i->allowancesTotal()),
        'bonus' => $items->sum('bonus_amount'),
        'deductions' => $items->sum(fn ($i) => (float) $i->fixed_deductions + (float) $i->penalties_amount),
        'advances' => $items->sum('advance_deduction'),
        'net' => $items->sum('net_salary'),
    ];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $mode === 'slips' ? 'قسايم المرتب - ' : '' }}{{ $payroll->title }}</title>
    <style>
        @page { size: A4 {{ $mode === 'slips' ? 'portrait' : 'landscape' }}; margin: 10mm; }
        body { font-family: "Cairo", "Segoe UI", Tahoma, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 12.5px; }
        .page { max-width: 1180px; margin: 24px auto; background: #fff; padding: 26px 32px; border-radius: 12px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 3px solid #f59e0b; padding-bottom: 12px; margin-bottom: 14px; }
        .brand { font-size: 24px; font-weight: 800; }
        .brand small { display: block; font-size: 11px; font-weight: 400; color: #6b7280; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .sub { color: #4b5563; font-size: 12px; }
        .cards { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; margin-bottom: 14px; }
        .card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 7px 10px; }
        .card .k { font-size: 11px; color: #6b7280; }
        .card .v { font-size: 15px; font-weight: 800; }
        .card.net { background: #ecfdf5; border-color: #a7f3d0; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #fef3c7; font-weight: 700; font-size: 11.5px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: right; }
        td.num, th.num { text-align: left; white-space: nowrap; font-variant-numeric: tabular-nums; }
        td.sign { width: 110px; }
        tr.sum td { font-weight: 800; background: #f9fafb; }
        td small { color: #6b7280; display: block; font-size: 10.5px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .signs { display: flex; justify-content: space-between; margin-top: 34px; font-size: 12px; color: #4b5563; }
        .signs div { width: 28%; border-top: 1px solid #9ca3af; padding-top: 6px; text-align: center; }
        .slips { display: grid; grid-template-columns: 1fr; gap: 0; }
        .slip { border: 1.5px dashed #9ca3af; border-radius: 10px; padding: 16px 20px; margin-bottom: 14px; page-break-inside: avoid; }
        .slip-head { display: flex; justify-content: space-between; border-bottom: 2px solid #f59e0b; padding-bottom: 8px; margin-bottom: 10px; }
        .slip-head b { font-size: 16px; }
        .slip-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .slip table td { padding: 4px 8px; }
        .slip .net { margin-top: 10px; display: flex; justify-content: space-between; align-items: center; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; padding: 8px 12px; font-size: 15px; font-weight: 800; }
        .slip .sign-line { margin-top: 18px; display: flex; justify-content: space-between; font-size: 11.5px; color: #4b5563; }
        .slip:nth-child(2n) { page-break-after: always; }
        .toolbar { text-align: center; margin: 16px; }
        .toolbar button, .toolbar a { background: #f59e0b; color: #fff; border: 0; padding: 10px 20px; border-radius: 8px; font-size: 14px; cursor: pointer; text-decoration: none; font-family: inherit; margin: 0 4px; display: inline-block; }
        .toolbar a.alt { background: #374151; }
        .toolbar a.xl { background: #059669; }
        .draft { color: #b45309; font-weight: 700; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; border-radius: 0; max-width: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">طباعة / حفظ PDF</button>
    @if ($mode === 'slips')
        <a class="alt" href="{{ route('payrolls.print', $payroll) }}">كشف المسير</a>
    @else
        <a class="alt" href="{{ route('payrolls.print', ['payroll' => $payroll, 'mode' => 'slips']) }}">قسايم المرتب</a>
    @endif
    <a class="xl" href="{{ route('payrolls.print', ['payroll' => $payroll, 'format' => 'xlsx']) }}">تنزيل Excel</a>
</div>

<div class="page">
    <div class="head">
        <div>
            <h1>{{ $mode === 'slips' ? 'قسايم المرتب · ' : '' }}{{ $payroll->title }}</h1>
            <div class="sub">
                رقم المسير <bdi>{{ $payroll->reference_number }}</bdi> · <bdi>{{ $items->count() }} موظف</bdi> ·
                الحالة: <span class="{{ $payroll->status === 'paid' ? '' : 'draft' }}">{{ $statuses[$payroll->status] ?? $payroll->status }}</span>
                @if ($payroll->payment_date && $payroll->status === 'paid') · اتصرف يوم {{ $payroll->payment_date->format('d/m/Y') }} @endif
                @if ($payroll->treasury) · من {{ $payroll->treasury->name }} @endif
            </div>
        </div>
        <div class="brand">إتقان<small>Etqan</small></div>
    </div>

    @if ($mode === 'sheet')
        <div class="cards">
            <div class="card"><div class="k">الأساسي</div><div class="v">{{ $m($totals['basic']) }}</div></div>
            <div class="card"><div class="k">البدلات</div><div class="v">{{ $m($totals['allowances']) }}</div></div>
            <div class="card"><div class="k">مكافآت (+)</div><div class="v">{{ $m($totals['bonus']) }}</div></div>
            <div class="card"><div class="k">خصومات (-)</div><div class="v">{{ $m($totals['deductions']) }}</div></div>
            <div class="card"><div class="k">أقساط سلف (-)</div><div class="v">{{ $m($totals['advances']) }}</div></div>
            <div class="card net"><div class="k">إجمالي اللي هيتصرف</div><div class="v">{{ $m($totals['net']) }} ج.م</div></div>
        </div>

        <table>
            <thead>
            <tr>
                <th style="width:28px">م</th>
                <th>الموظف</th>
                <th class="num">الأساسي</th>
                <th class="num">البدلات</th>
                <th class="num">مكافآت</th>
                <th class="num">استقطاعات</th>
                <th class="num">غياب وجزاءات</th>
                <th class="num">قسط سلفة</th>
                <th class="num">الصافي</th>
                <th>القبض</th>
                <th>توقيع المستلم</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><b>{{ $item->employee?->name }}</b><small>{{ collect([$item->employee?->code, $item->employee?->job_title])->filter()->join(' · ') }}</small></td>
                    <td class="num">{{ $m($item->basic_salary) }}</td>
                    <td class="num">{{ $m($item->allowancesTotal()) }}</td>
                    <td class="num">{{ (float) $item->bonus_amount ? $m($item->bonus_amount) : '—' }}</td>
                    <td class="num">{{ (float) $item->fixed_deductions ? $m($item->fixed_deductions) : '—' }}</td>
                    <td class="num">{{ (float) $item->penalties_amount ? $m($item->penalties_amount) : '—' }}</td>
                    <td class="num">{{ (float) $item->advance_deduction ? $m($item->advance_deduction) : '—' }}</td>
                    <td class="num"><b>{{ $m($item->net_salary) }}</b></td>
                    <td>{{ $methods[$item->employee?->payment_method] ?? '' }}<small>{{ $item->employee?->account_number }}</small></td>
                    <td class="sign"></td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center;color:#6b7280;padding:20px">مفيش موظفين في المسير ده.</td></tr>
            @endforelse
            <tr class="sum">
                <td colspan="2">الإجمالي</td>
                <td class="num">{{ $m($totals['basic']) }}</td>
                <td class="num">{{ $m($totals['allowances']) }}</td>
                <td class="num">{{ $m($totals['bonus']) }}</td>
                <td class="num">{{ $m($items->sum('fixed_deductions')) }}</td>
                <td class="num">{{ $m($items->sum('penalties_amount')) }}</td>
                <td class="num">{{ $m($totals['advances']) }}</td>
                <td class="num">{{ $m($totals['net']) }}</td>
                <td colspan="2"></td>
            </tr>
            </tbody>
        </table>

        <div class="signs">
            <div>أعدّه{{ $payroll->creator ? ': '.$payroll->creator->name : '' }}</div>
            <div>راجعه (الحسابات)</div>
            <div>اعتمده{{ $payroll->approver ? ': '.$payroll->approver->name : '' }}</div>
        </div>
    @else
        <div class="slips">
            @foreach ($items as $item)
                <div class="slip">
                    <div class="slip-head">
                        <div><b>{{ $item->employee?->name }}</b><div class="sub">{{ collect([$item->employee?->code, $item->employee?->job_title, $item->employee?->department])->filter()->join(' · ') }}</div></div>
                        <div class="sub" style="text-align:left">{{ $payroll->title }}<br>{{ $payroll->reference_number }}</div>
                    </div>
                    <div class="slip-grid">
                        <table>
                            <tr><th colspan="2">المستحقات</th></tr>
                            <tr><td>المرتب الأساسي</td><td class="num">{{ $m($item->basic_salary) }}</td></tr>
                            <tr><td>البدلات</td><td class="num">{{ $m($item->allowancesTotal()) }}</td></tr>
                            <tr><td>مكافأة / إضافي @if ($item->bonus_reason)<small>{{ $item->bonus_reason }}</small>@endif</td><td class="num">{{ $m($item->bonus_amount) }}</td></tr>
                            <tr class="sum"><td>الإجمالي</td><td class="num">{{ $m((float) $item->total_gross_salary + (float) $item->bonus_amount) }}</td></tr>
                        </table>
                        <table>
                            <tr><th colspan="2">الخصومات</th></tr>
                            <tr><td>استقطاعات ثابتة</td><td class="num">{{ $m($item->fixed_deductions) }}</td></tr>
                            <tr><td>غياب وجزاءات @if ($item->penalties_reason)<small>{{ $item->penalties_reason }}</small>@endif</td><td class="num">{{ $m($item->penalties_amount) }}</td></tr>
                            <tr><td>قسط سلفة</td><td class="num">{{ $m($item->advance_deduction) }}</td></tr>
                            <tr class="sum"><td>الإجمالي</td><td class="num">{{ $m($item->deductionsTotal()) }}</td></tr>
                        </table>
                    </div>
                    <div class="net"><span>صافي المرتب</span><span>{{ $m($item->net_salary) }} ج.م</span></div>
                    <div class="sign-line">
                        <span>طريقة القبض: {{ $methods[$item->employee?->payment_method] ?? '—' }} {{ $item->employee?->account_number }}</span>
                        <span>توقيع المستلم: ............................</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
</body>
</html>
