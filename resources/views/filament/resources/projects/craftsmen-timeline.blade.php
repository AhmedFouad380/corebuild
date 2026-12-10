{{-- Gantt-style view of the craftsmen booked on a project. Expects $assignments (with craftsman, phase). --}}
@php
    $rows = $assignments->filter(fn ($a) => $a->status !== \App\Enums\CraftsmanAssignmentStatus::Cancelled)->values();
    $today = today();
@endphp

@if ($rows->isEmpty())
    <div style="padding: 32px; text-align: center; opacity: .7;">مفيش صنايعية مربوطين بمدد لسه.</div>
@else
    @php
        $from = $rows->min(fn ($a) => $a->start_date)->copy()->min($today)->startOfDay();
        $to = $rows->max(fn ($a) => $a->actual_end_date && $a->actual_end_date->gt($a->end_date) ? $a->actual_end_date : $a->end_date)->copy()->max($today);
        $span = max(1, $from->diffInDays($to) + 1);
        $pos = fn ($date) => round($from->diffInDays($date) / $span * 100, 2);
        $todayPos = $pos($today);

        // Month ticks along the top axis.
        $ticks = [];
        for ($d = $from->copy()->startOfMonth(); $d->lte($to); $d->addMonth()) {
            if ($d->gte($from)) {
                $ticks[] = ['left' => $pos($d), 'label' => $d->translatedFormat('M Y')];
            }
        }
        if ($span <= 62) {
            $ticks = [];
            for ($d = $from->copy(); $d->lte($to); $d->addDays(7)) {
                $ticks[] = ['left' => $pos($d), 'label' => $d->format('d/m')];
            }
        }

        $colors = [
            'planned' => ['#94a3b8', 'rgba(148,163,184,.25)'],
            'active' => ['#3b82f6', 'rgba(59,130,246,.25)'],
            'completed' => ['#10b981', 'rgba(16,185,129,.25)'],
            'late' => ['#ef4444', 'rgba(239,68,68,.25)'],
        ];
    @endphp

    <div dir="rtl" style="font-size: 13px;">
        <div style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; font-size: 12px;">
            @foreach (['planned' => 'مخطط', 'active' => 'شغال', 'completed' => 'خلّص', 'late' => 'متأخر'] as $key => $label)
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 10px; border-radius: 3px; background: {{ $colors[$key][0] }};"></span>{{ $label }}
                </span>
            @endforeach
            <span style="display: inline-flex; align-items: center; gap: 6px;">
                <span style="width: 2px; height: 12px; background: #f59e0b;"></span>النهارده {{ $today->format('d/m') }}
            </span>
        </div>

        <div style="display: grid; grid-template-columns: 220px 1fr; row-gap: 6px;">
            <div></div>
            <div style="position: relative; height: 22px; border-bottom: 1px solid rgba(148,163,184,.35);">
                @foreach ($ticks as $tick)
                    <span style="position: absolute; right: {{ $tick['left'] }}%; transform: translateX(50%); font-size: 11px; opacity: .65; white-space: nowrap;">{{ $tick['label'] }}</span>
                @endforeach
            </div>

            @foreach ($rows->groupBy(fn ($a) => $a->phase?->name ?? 'بدون مرحلة') as $phaseName => $phaseRows)
                <div style="grid-column: 1 / -1; margin-top: 8px; font-weight: 800; font-size: 12px; color: #d97706;">{{ $phaseName }}</div>

                @foreach ($phaseRows as $a)
                    @php
                        $key = $a->isLate() ? 'late' : $a->status->value;
                        [$solid, $soft] = $colors[$key] ?? $colors['planned'];
                        $start = $pos($a->start_date);
                        $width = max(1.2, round($a->duration_days / $span * 100, 2));
                        $elapsed = $a->elapsedPercent();
                        $overrun = $a->status === \App\Enums\CraftsmanAssignmentStatus::Completed && $a->actual_end_date && $a->actual_end_date->gt($a->end_date)
                            ? round($a->end_date->diffInDays($a->actual_end_date) / $span * 100, 2)
                            : ($a->isLate() ? round($a->end_date->diffInDays($today) / $span * 100, 2) : 0);
                    @endphp
                    <div style="padding-left: 10px; line-height: 1.3; overflow: hidden;">
                        <div style="font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $a->craftsman?->name }}</div>
                        <div style="font-size: 11px; opacity: .65; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $a->craftsman?->trade?->getLabel() }}@if ($a->scope) · {{ $a->scope }}@endif</div>
                    </div>
                    <div style="position: relative; height: 34px; background: repeating-linear-gradient(90deg, transparent 0 calc(100%/{{ min($span, 60) }} - 1px), rgba(148,163,184,.08) calc(100%/{{ min($span, 60) }} - 1px) calc(100%/{{ min($span, 60) }}));">
                        <div style="position: absolute; top: 0; bottom: 0; right: {{ $todayPos }}%; width: 2px; background: #f59e0b; z-index: 2;"></div>
                        <div title="{{ $a->start_date->format('d/m/Y') }} ← {{ $a->end_date->format('d/m/Y') }} ({{ $a->duration_days }} يوم) — {{ $a->timingLabel() }}"
                             style="position: absolute; top: 6px; height: 22px; right: {{ $start }}%; width: {{ $width }}%; background: {{ $soft }}; border: 1px solid {{ $solid }}; border-radius: 6px; overflow: hidden;">
                            <div style="height: 100%; width: {{ $elapsed }}%; background: {{ $solid }}; opacity: .55;"></div>
                            <span style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; white-space: nowrap;">{{ $a->duration_days }} يوم</span>
                        </div>
                        @if ($overrun > 0)
                            <div title="تأخير" style="position: absolute; top: 12px; height: 10px; right: {{ $start + $width }}%; width: {{ $overrun }}%; background: repeating-linear-gradient(45deg, #ef4444 0 4px, transparent 4px 8px); border-radius: 0 4px 4px 0; opacity: .8;"></div>
                        @endif
                    </div>
                @endforeach
            @endforeach
        </div>
    </div>
@endif
