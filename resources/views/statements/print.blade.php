{{-- A printable account statement (StatementDocument). --}}
@php
    $s = $document->statement;
    $fmt = fn ($v) => $v ? number_format($v, 2) : '';
    $cols = $document->showProject ? 5 : 4;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: "Cairo", "Segoe UI", Tahoma, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 13px; }
        .page { max-width: 1000px; margin: 24px auto; background: #fff; padding: 28px 36px; border-radius: 12px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 3px solid #f59e0b; padding-bottom: 14px; margin-bottom: 16px; }
        .brand { font-size: 24px; font-weight: 800; }
        .brand small { display: block; font-size: 12px; font-weight: 400; color: #6b7280; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .sub { color: #4b5563; font-size: 12px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin-bottom: 16px; }
        .card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; }
        .card .k { font-size: 11px; color: #6b7280; }
        .card .v { font-size: 15px; font-weight: 800; }
        .card .s { font-size: 10px; color: #9ca3af; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #fef3c7; font-weight: 700; text-align: start; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 7px; vertical-align: top; }
        td.num, th.num { text-align: left; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tr.sum td { font-weight: 800; background: #f9fafb; }
        tr.open td { font-style: italic; color: #4b5563; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .note { margin: 10px 0; padding: 8px 10px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; font-size: 12px; }
        h2 { font-size: 14px; margin: 18px 0 6px; }
        .signs { display: flex; justify-content: space-between; margin-top: 36px; font-size: 12px; color: #4b5563; }
        .signs div { width: 30%; border-top: 1px solid #9ca3af; padding-top: 6px; text-align: center; }
        .toolbar { text-align: center; margin: 16px; }
        .toolbar button, .toolbar a { background: #f59e0b; color: #fff; border: 0; padding: 10px 22px; border-radius: 8px; font-size: 15px; cursor: pointer; text-decoration: none; font-family: inherit; }
        .toolbar a { background: #059669; margin-inline-start: 8px; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; border-radius: 0; max-width: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">طباعة / حفظ PDF</button>
    <a href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">تنزيل Excel</a>
</div>
<div class="page">
    <div class="head">
        <div>
            <h1>{{ $document->title }}</h1>
            <div class="sub">{{ $document->subtitle }}</div>
        </div>
        <div class="brand">إتقان<small>Etqan</small></div>
    </div>

    <div class="cards">
        @foreach ($document->cards as $card)
            <div class="card">
                <div class="k">{{ $card[0] }}</div>
                <div class="v">{{ $card[1] }}</div>
                @if (! empty($card[2]))<div class="s">{{ $card[2] }}</div>@endif
            </div>
        @endforeach
    </div>

    @if ($document->note)
        <div class="note">⚠ {{ $document->note }}</div>
    @endif

    <table>
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>النوع</th>
                <th>البيان</th>
                @if ($document->showProject)<th>المشروع</th>@endif
                <th>المرجع</th>
                <th class="num">{{ $document->debitLabel }}</th>
                <th class="num">{{ $document->creditLabel }}</th>
                <th class="num">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @if ($s['opening'] != 0)
                <tr class="open"><td colspan="{{ $cols }}">رصيد أول المدة</td><td></td><td></td><td class="num">{{ $document->balance($s['opening']) }}</td></tr>
            @endif
            @forelse ($s['lines'] as $line)
                <tr>
                    <td class="num">{{ $line['date']->format('d/m/Y') }}</td>
                    <td>{{ $line['kind'] }}</td>
                    <td>{{ $line['description'] }}</td>
                    @if ($document->showProject)<td>{{ $line['project'] }}</td>@endif
                    <td>{{ $line['reference'] }}</td>
                    <td class="num">{{ $fmt($line['debit']) }}</td>
                    <td class="num">{{ $fmt($line['credit']) }}</td>
                    <td class="num">{{ $document->balance($line['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $cols + 3 }}" style="text-align:center;padding:24px;color:#6b7280;">مفيش حركات في الفترة دي.</td></tr>
            @endforelse
            @if ($s['lines'] !== [])
                <tr class="sum">
                    <td colspan="{{ $cols }}">الإجمالي</td>
                    <td class="num">{{ number_format($s['debit'], 2) }}</td>
                    <td class="num">{{ number_format($s['credit'], 2) }}</td>
                    <td class="num">{{ $document->balance($s['closing']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    @if ($document->pending !== [])
        <h2>دفعات مراحل لسه متحصّلتش (مش داخلة في الرصيد)</h2>
        <table>
            <tbody>
                @foreach ($document->pending as $row)
                    <tr><td>{{ $row['title'] }}</td>@if ($document->showProject)<td>{{ $row['project'] }}</td>@endif<td class="num">{{ number_format($row['amount'], 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="signs"><div>المحاسب</div><div>المدير</div><div>العميل</div></div>
</div>
<script>
    if (new URLSearchParams(location.search).has('autoprint')) window.addEventListener('load', () => window.print());
</script>
</body>
</html>
