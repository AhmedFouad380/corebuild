{{-- Initial schedule (App\Services\InitialScheduleService::build). Expects $schedule. Shared by the admin and client panels. --}}
@php
    $rows = $schedule['rows'];
    $today = \Carbon\CarbonImmutable::today();
    $colors = [
        'done' => ['#10b981', 'rgba(16,185,129,.25)', 'اتعتمدت'],
        'active' => ['#3b82f6', 'rgba(59,130,246,.25)', 'شغالة'],
        'late' => ['#ef4444', 'rgba(239,68,68,.25)', 'متأخرة'],
        'planned' => ['#94a3b8', 'rgba(148,163,184,.25)', 'لسه'],
        'estimate' => ['#f59e0b', 'rgba(245,158,11,.18)', 'تقديري'],
    ];
    $date = fn ($d) => $d?->format('d/m/Y') ?? '—';
@endphp

<div dir="rtl" style="font-size: 13px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 16px;">
        <div style="padding: 10px 12px; border-radius: 10px; background: rgba(148,163,184,.12);">
            <div style="font-size: 11px; opacity: .7;">البداية</div>
            <div style="font-weight: 800;">{{ $date($schedule['start']) }}</div>
        </div>
        @if ($schedule['design_end'])
            <div style="padding: 10px 12px; border-radius: 10px; background: rgba(59,130,246,.12);">
                <div style="font-size: 11px; opacity: .7;">تسليم التصميم المتوقع</div>
                <div style="font-weight: 800;">{{ $date($schedule['design_end']) }}</div>
            </div>
        @endif
        @if ($schedule['execution_end'])
            <div style="padding: 10px 12px; border-radius: 10px; background: rgba(245,158,11,.14);">
                <div style="font-size: 11px; opacity: .7;">{{ ($schedule['execution_detailed'] ?? false) ? 'نهاية التنفيذ (الجدول التفصيلي)' : 'نهاية التنفيذ (تقديري)' }}</div>
                <div style="font-weight: 800;">{{ $date($schedule['execution_end']) }}</div>
            </div>
        @endif
        <div style="padding: 10px 12px; border-radius: 10px; background: rgba(16,185,129,.12);">
            <div style="font-size: 11px; opacity: .7;">المدة الكلية</div>
            <div style="font-weight: 800;">{{ (int) $schedule['start']->diffInDays($schedule['end']) }} يوم</div>
        </div>
    </div>

    @if ($schedule['needs_design_stages'])
        <div style="padding: 10px 12px; margin-bottom: 10px; border-radius: 8px; background: rgba(59,130,246,.10);">
            المشروع فيه تصميم ومفيش مراحل تصميم متسلسلة لسه. استنسخ قالب "تصميم داخلي" عشان مواعيد التصميم تظهر.
        </div>
    @endif
    @if ($schedule['needs_area'])
        <div style="padding: 10px 12px; margin-bottom: 10px; border-radius: 8px; background: rgba(245,158,11,.12);">
            اكتب المساحة التقريبية للمشروع في بياناته عشان مدة التنفيذ التقريبية تظهر.
        </div>
    @endif

    @if (empty($rows))
        <div style="padding: 32px; text-align: center; opacity: .7;">مفيش مراحل لسه.</div>
    @else
        @php
            $from = collect($rows)->min('start')->min($today);
            $to = collect($rows)->max('end')->max($today);
            $span = max(1, (int) $from->diffInDays($to));
            $pos = fn ($d) => round($from->diffInDays($d) / $span * 100, 2);
            $ticks = [];
            $step = $span <= 62 ? 7 : null;
            if ($step) {
                for ($d = $from; $d->lte($to); $d = $d->addDays($step)) {
                    $ticks[] = ['left' => $pos($d), 'label' => $d->format('d/m')];
                }
            } else {
                for ($d = $from->startOfMonth(); $d->lte($to); $d = $d->addMonth()) {
                    if ($d->gte($from)) {
                        $ticks[] = ['left' => $pos($d), 'label' => $d->translatedFormat('M Y')];
                    }
                }
            }
        @endphp

        <div style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; font-size: 12px;">
            @foreach ($colors as [$solid, $soft, $label])
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 10px; border-radius: 3px; background: {{ $solid }};"></span>{{ $label }}
                </span>
            @endforeach
            <span style="display: inline-flex; align-items: center; gap: 6px;">
                <span style="width: 2px; height: 12px; background: #f59e0b;"></span>النهارده {{ $today->format('d/m') }}
            </span>
        </div>

        <div style="display: grid; grid-template-columns: 240px 1fr; row-gap: 6px;">
            <div></div>
            <div style="position: relative; height: 22px; border-bottom: 1px solid rgba(148,163,184,.35);">
                @foreach ($ticks as $tick)
                    <span style="position: absolute; right: {{ $tick['left'] }}%; transform: translateX(50%); font-size: 11px; opacity: .65; white-space: nowrap;">{{ $tick['label'] }}</span>
                @endforeach
            </div>

            @foreach (collect($rows)->groupBy('group') as $group => $groupRows)
                <div style="grid-column: 1 / -1; margin-top: 8px; font-weight: 800; font-size: 12px; color: #d97706;">{{ $group }}</div>

                @foreach ($groupRows as $row)
                    @php
                        [$solid, $soft, $label] = $colors[$row['state']] ?? $colors['planned'];
                        $start = $pos($row['start']);
                        $width = max(1.2, round($row['start']->diffInDays($row['end']) / $span * 100, 2));
                    @endphp
                    <div style="padding-left: 10px; line-height: 1.3; overflow: hidden;">
                        <div style="font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $row['name'] }}</div>
                        <div style="font-size: 11px; opacity: .65;">{{ $date($row['start']) }} ← {{ $date($row['end']) }}</div>
                    </div>
                    <div style="position: relative; height: 34px;">
                        <div style="position: absolute; top: 0; bottom: 0; right: {{ $pos($today) }}%; width: 2px; background: #f59e0b; z-index: 2;"></div>
                        <div title="{{ $label }} — {{ $date($row['start']) }} ← {{ $date($row['end']) }} ({{ $row['days'] }} يوم)"
                             style="position: absolute; top: 6px; height: 22px; right: {{ $start }}%; width: {{ $width }}%; background: {{ $soft }}; border: 1px {{ $row['state'] === 'estimate' ? 'dashed' : 'solid' }} {{ $solid }}; border-radius: 6px;">
                            <span style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; white-space: nowrap;">{{ $row['days'] }} يوم</span>
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>

        @if ($schedule['execution_end'] && ! ($schedule['execution_detailed'] ?? false))
            <div style="margin-top: 14px; font-size: 12px; opacity: .7;">
                مدة التنفيذ تقديرية من المساحة. الجدول التفصيلي بالبنود بيتعمل بعد المقايسة التفصيلية.
            </div>
        @endif
    @endif
</div>
