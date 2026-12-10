{{-- Totals above the budget table. Expects $project, $totals (ProjectBudgetService::summary). --}}
@php
    $money = fn ($v) => number_format((float) $v, 0);
    $percent = $totals['percent'];
    $color = match (true) {
        $totals['spent'] > $totals['ceiling'] => '#ef4444',
        $totals['spent'] > $totals['budget'] => '#f59e0b',
        $percent !== null && $percent >= 80 => '#3b82f6',
        default => '#10b981',
    };
    $reservePercent = $totals['contingency'] > 0 ? round($totals['contingency_used'] / $totals['contingency'] * 100) : 0;
    $tile = 'flex:1 1 160px;min-width:150px;padding:12px 14px;border-radius:14px;border:1px solid rgba(148,163,184,.25);';
    $label = 'font-size:11px;font-weight:700;opacity:.7;';
    $value = 'font-size:18px;font-weight:900;margin-top:2px;';
@endphp

<div dir="rtl" style="padding:16px;display:flex;flex-direction:column;gap:12px;">
    <div style="display:flex;flex-wrap:wrap;gap:10px;">
        <div style="{{ $tile }}">
            <div style="{{ $label }}">الميزانية (التكلفة المعتمدة)</div>
            <div style="{{ $value }}">{{ $money($totals['budget']) }} <span style="font-size:12px;opacity:.6;">ج.م</span></div>
        </div>
        <div style="{{ $tile }}">
            <div style="{{ $label }}">المصروف الفعلي</div>
            <div style="{{ $value }}color:{{ $color }};">{{ $money($totals['spent']) }} <span style="font-size:12px;opacity:.6;">({{ $percent ?? 0 }}%)</span></div>
        </div>
        @if ($totals['committed'] > 0)
            <div style="{{ $tile }}">
                <div style="{{ $label }}">ملتزم بيه (أوامر شراء لسه من غير فاتورة)</div>
                <div style="{{ $value }}color:#6366f1;">{{ $money($totals['committed']) }}</div>
            </div>
        @endif
        <div style="{{ $tile }}">
            <div style="{{ $label }}">المتبقي من الميزانية</div>
            <div style="{{ $value }}color:{{ $totals['remaining'] < 0 ? '#ef4444' : 'inherit' }};">{{ $money($totals['remaining']) }}</div>
        </div>
        <div style="{{ $tile }}">
            <div style="{{ $label }}">احتياطي تقلب الأسعار</div>
            <div style="{{ $value }}color:#d97706;">{{ $money($totals['contingency_left']) }} <span style="font-size:12px;opacity:.6;">متبقي من {{ $money($totals['contingency']) }}</span></div>
        </div>
        <div style="{{ $tile }}">
            <div style="{{ $label }}">البنود</div>
            <div style="{{ $value }}font-size:14px;">
                @if ($totals['over_lines'])<span style="color:#ef4444;">{{ $totals['over_lines'] }} متعدية</span>@endif
                @if ($totals['warning_lines'])<span style="color:#3b82f6;"> · {{ $totals['warning_lines'] }} قربت</span>@endif
                @if (! $totals['over_lines'] && ! $totals['warning_lines'])<span style="color:#10b981;">كلها في الحدود</span>@endif
            </div>
        </div>
    </div>

    <div>
        <div style="height:10px;border-radius:99px;background:rgba(148,163,184,.2);overflow:hidden;position:relative;">
            <div style="height:100%;width:{{ min(100, $percent ?? 0) }}%;background:{{ $color }};border-radius:99px;"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:11px;opacity:.7;margin-top:4px;">
            <span>اتسحب من الاحتياطي {{ $money($totals['contingency_used']) }} ({{ $reservePercent }}%)</span>
            @if ($totals['unassigned'] > 0)
                <span style="color:#d97706;">منهم {{ $money($totals['unassigned']) }} مش مربوط ببند</span>
            @endif
            <span>اتقفلت {{ $project->budget_locked_at?->format('d/m/Y') }}</span>
        </div>
    </div>
</div>
