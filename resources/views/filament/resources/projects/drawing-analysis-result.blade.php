{{-- What Claude read from the drawings. Expects $analysis (DrawingAnalysis). --}}
@php
    $result = $analysis->result ?? [];
    $spaces = $result['spaces'] ?? [];
    $fmt = fn ($v) => $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    $confidence = ['high' => ['عالية', '#16a34a'], 'medium' => ['متوسطة', '#d97706'], 'low' => ['منخفضة', '#dc2626']];
    $tile = 'flex:1 1 140px;padding:10px 12px;border-radius:12px;border:1px solid rgba(148,163,184,.25);';
    $label = 'font-size:11px;font-weight:700;opacity:.7;';
    $value = 'font-size:16px;font-weight:900;margin-top:2px;';
    $cell = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.2);vertical-align:top;text-align:start';
@endphp

<div dir="rtl" style="display:flex;flex-direction:column;gap:14px;font-size:13px;">
    @if ($analysis->error)
        <div style="padding:10px 12px;border-radius:10px;background:rgba(239,68,68,.1);color:#dc2626;">{{ $analysis->error }}</div>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:8px;">
        <div style="{{ $tile }}"><div style="{{ $label }}">الأوض</div><div style="{{ $value }}">{{ count($spaces) }}</div></div>
        <div style="{{ $tile }}"><div style="{{ $label }}">البنود / الفتحات</div><div style="{{ $value }}">{{ collect($spaces)->sum(fn ($s) => count($s['items'] ?? [])) }} / {{ collect($spaces)->sum(fn ($s) => count($s['openings'] ?? [])) }}</div></div>
        <div style="{{ $tile }}"><div style="{{ $label }}">أسئلة مفتوحة</div><div style="{{ $value }}">{{ count($result['questions'] ?? []) }}</div></div>
        <div style="{{ $tile }}"><div style="{{ $label }}">التكلفة</div><div style="{{ $value }}">${{ number_format((float) $analysis->cost_usd, 2) }}</div>
            <div style="font-size:11px;opacity:.6;">{{ number_format($analysis->input_tokens + $analysis->cache_read_tokens + $analysis->cache_write_tokens) }} داخل · {{ number_format($analysis->output_tokens) }} خارج</div></div>
        <div style="{{ $tile }}"><div style="{{ $label }}">الموديل</div><div style="font-size:13px;font-weight:700;margin-top:4px;">{{ $analysis->model ?? '—' }}</div>
            @if ($analysis->started_at && $analysis->completed_at)
                <div style="font-size:11px;opacity:.6;">{{ $analysis->started_at->diffInSeconds($analysis->completed_at) }} ثانية</div>
            @endif
        </div>
    </div>

    @if (filled($result['summary'] ?? null))
        <div style="padding:10px 12px;border-radius:10px;background:rgba(59,130,246,.08);line-height:1.8;">{{ $result['summary'] }}</div>
    @endif

    @if ($analysis->versionCount() > 1)
        <div style="padding:8px 12px;border-radius:10px;background:rgba(16,185,129,.08);">
            <b>النسخة {{ $analysis->versionCount() }}</b> بعد المحادثة مع Claude (التفاصيل من زرار "المحادثة").
            @if (! empty($result['changes']))
                <ul style="margin:4px 0 0;padding-inline-start:18px;">
                    @foreach ($result['changes'] as $change)
                        <li>{{ $change }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if (! empty($result['questions']))
        <div>
            <div style="font-weight:800;margin-bottom:6px;">أسئلة لازم تتقفل قبل المقايسة</div>
            <ol style="margin:0;padding-inline-start:20px;line-height:1.9;">
                @foreach ($result['questions'] as $q)
                    <li><b>{{ $q['question'] }}</b> <span style="opacity:.7;">— {{ $q['reason'] }}@if (! empty($q['page'])) (صفحة {{ $q['page'] }})@endif</span></li>
                @endforeach
            </ol>
        </div>
    @endif

    @if (! empty($result['assumptions']))
        <details>
            <summary style="font-weight:800;cursor:pointer;">الافتراضات ({{ count($result['assumptions']) }})</summary>
            <ul style="margin:6px 0 0;padding-inline-start:20px;line-height:1.9;opacity:.85;">
                @foreach ($result['assumptions'] as $assumption)
                    <li>{{ $assumption }}</li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($spaces)
        <div>
            <div style="font-weight:800;margin-bottom:6px;">الأوض المقروءة</div>
            <table style="width:100%;border-collapse:collapse;">
                <thead><tr style="opacity:.7;">
                    <th style="{{ $cell }}">الأوضة</th><th style="{{ $cell }}">الأبعاد (ط × ع × ارتفاع)</th><th style="{{ $cell }}">المساحة</th>
                    <th style="{{ $cell }}">بنود</th><th style="{{ $cell }}">فتحات</th><th style="{{ $cell }}">الثقة</th>
                </tr></thead>
                <tbody>
                    @foreach ($spaces as $space)
                        @php [$confLabel, $confColor] = $confidence[$space['confidence'] ?? ''] ?? ['—', 'inherit']; @endphp
                        <tr>
                            <td style="{{ $cell }}"><div style="font-weight:700;">{{ $space['name'] }}@if (($space['count'] ?? 1) > 1) ×{{ $space['count'] }}@endif</div>
                                <div style="font-size:11px;opacity:.7;">{{ \App\Enums\TakeoffSpaceType::tryFrom($space['type'] ?? '')?->getLabel() }}@if (filled($space['notes'] ?? null)) · {{ $space['notes'] }}@endif</div></td>
                            <td style="{{ $cell }};white-space:nowrap;">{{ $fmt($space['length'] ?? null) }} × {{ $fmt($space['width'] ?? null) }} × {{ $fmt($space['height'] ?? null) }}</td>
                            <td style="{{ $cell }};white-space:nowrap;">{{ $fmt($space['area'] ?? (($space['length'] ?? 0) * ($space['width'] ?? 0) ?: null)) }} م²</td>
                            <td style="{{ $cell }}">{{ count($space['items'] ?? []) }}</td>
                            <td style="{{ $cell }}">{{ count($space['openings'] ?? []) }}</td>
                            <td style="{{ $cell }};color:{{ $confColor }};font-weight:700;">{{ $confLabel }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
