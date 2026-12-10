{{-- The conversation with Claude about a drawing analysis. Expects $analysis (with messages.user), $blocker (?string), $repliesLeft (int). --}}
@php
    $messages = $analysis->messages;
    // Analyses from before conversations: their first draft has no message yet.
    $legacyFirst = $messages->isEmpty() && $analysis->result !== null;
    $version = 0;
    $bubble = 'padding:12px 14px;border-radius:14px;max-width:92%;line-height:1.8;';
    $stats = function (?array $result) {
        $spaces = $result['spaces'] ?? [];

        return count($spaces).' أوضة · '.collect($spaces)->sum(fn ($s) => count($s['items'] ?? [])).' بند · '
            .collect($spaces)->sum(fn ($s) => count($s['openings'] ?? [])).' فتحة · '.count($result['questions'] ?? []).' سؤال مفتوح';
    };
@endphp

<div dir="rtl" style="display:flex;flex-direction:column;gap:12px;font-size:13px;">
    <div style="display:flex;flex-wrap:wrap;gap:8px;opacity:.8;font-size:12px;">
        <span>إجمالي التكلفة: <b>${{ number_format((float) $analysis->cost_usd, 2) }}</b></span>
        <span>· الردود المتبقية: <b>{{ $repliesLeft }}</b></span>
        @if ($analysis->imported_at)
            <span style="color:#16a34a;">· اتنقلت للاستمارة {{ $analysis->imported_at->format('d/m/Y H:i') }}</span>
        @endif
    </div>

    @if ($legacyFirst)
        @php $version = 1; @endphp
        <div style="{{ $bubble }}background:rgba(59,130,246,.08);align-self:flex-start;">
            <div style="font-weight:800;margin-bottom:4px;">Claude · النسخة 1</div>
            <div>{{ $analysis->result['summary'] ?? '' }}</div>
            <div style="font-size:11px;opacity:.65;margin-top:6px;">{{ $stats($analysis->result) }}</div>
        </div>
    @endif

    @foreach ($messages as $message)
        @if ($message->isFromClaude())
            @php $version++; @endphp
            <div style="{{ $bubble }}background:rgba(59,130,246,.08);align-self:flex-start;">
                <div style="display:flex;justify-content:space-between;gap:10px;font-weight:800;margin-bottom:4px;">
                    <span>Claude · النسخة {{ $version }}</span>
                    <span style="font-weight:400;font-size:11px;opacity:.6;">{{ $message->created_at->format('d/m H:i') }} · ${{ number_format((float) $message->cost_usd, 2) }}</span>
                </div>
                <div>{{ $message->body ?: ($message->result['summary'] ?? '') }}</div>
                @if (! empty($message->result['changes']))
                    <div style="margin-top:6px;font-weight:700;">اللي اتغير:</div>
                    <ul style="margin:2px 0 0;padding-inline-start:18px;">
                        @foreach ($message->result['changes'] as $change)
                            <li>{{ $change }}</li>
                        @endforeach
                    </ul>
                @endif
                <div style="font-size:11px;opacity:.65;margin-top:6px;">{{ $stats($message->result) }}</div>
            </div>
        @else
            <div style="{{ $bubble }}background:rgba(16,185,129,.10);align-self:flex-end;">
                <div style="display:flex;justify-content:space-between;gap:10px;font-weight:800;margin-bottom:4px;">
                    <span>{{ $message->user?->name ?? 'المهندس' }}</span>
                    <span style="font-weight:400;font-size:11px;opacity:.6;">{{ $message->created_at->format('d/m H:i') }}</span>
                </div>
                @foreach ($message->answers ?? [] as $row)
                    <div style="margin-bottom:4px;">
                        <div style="opacity:.7;">س: {{ $row['question'] }}</div>
                        <div>ج: {!! ! empty($row['unknown']) ? '<i>مش عارف — افترض انت</i>' : e($row['answer']) !!}</div>
                    </div>
                @endforeach
                @if (filled($message->body))
                    <div style="white-space:pre-line;">{{ $message->body }}</div>
                @endif
                @if (! empty($message->files))
                    <div style="font-size:11px;opacity:.75;margin-top:4px;">📎 {{ collect($message->files)->map(fn ($path) => $message->fileName($path))->join('، ') }}</div>
                @endif
            </div>
        @endif
    @endforeach

    @if ($analysis->status->isRunning() && $messages->isNotEmpty())
        <div style="{{ $bubble }}background:rgba(148,163,184,.12);align-self:flex-start;opacity:.8;">Claude بيراجع ردك ويطلّع نسخة جديدة… (الجدول هيتحدث لوحده، افتح المحادثة تاني بعد دقيقة)</div>
    @elseif ($analysis->status === \App\Enums\DrawingAnalysisStatus::Failed && $analysis->error)
        <div style="{{ $bubble }}background:rgba(239,68,68,.1);color:#dc2626;align-self:flex-start;">{{ $analysis->error }}</div>
    @endif

    @if ($blocker)
        <div style="padding:8px 12px;border-radius:10px;background:rgba(245,158,11,.12);">{{ $blocker }}</div>
    @endif
</div>
