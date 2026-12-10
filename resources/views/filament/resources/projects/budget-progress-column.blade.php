{{-- Spent share of one budget line, with the reserve as a lighter band. $getState() = lineFigures(). --}}
@php
    $f = $getState();
    $budget = max(0.01, $f['budget'] + $f['contingency']);
    $used = min(100, $f['actual'] / $budget * 100);
    $budgetMark = $f['budget'] / $budget * 100;
    $color = match ($f['status']) {
        'over_reserve' => '#ef4444',
        'over' => '#f59e0b',
        'warning' => '#3b82f6',
        default => '#10b981',
    };
@endphp
<div style="min-width:120px;padding:0 12px;">
    <div style="position:relative;height:8px;border-radius:99px;background:rgba(148,163,184,.2);overflow:hidden;">
        <div style="position:absolute;inset:0;right:{{ $budgetMark }}%;background:rgba(245,158,11,.25);"></div>
        <div style="position:absolute;top:0;bottom:0;right:0;width:{{ $used }}%;background:{{ $color }};border-radius:99px;"></div>
    </div>
    <div style="font-size:11px;margin-top:3px;opacity:.75;">{{ $f['percent'] === null ? 'بدون ميزانية' : $f['percent'].'%' }}</div>
</div>
