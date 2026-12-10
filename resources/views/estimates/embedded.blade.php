{{-- Estimate document inside a Filament page (admin view and client portal). Expects $estimate, $internal. --}}
<style>
    .est-paper { background: #fff; color: #111827; border-radius: 16px; padding: 24px 28px; overflow-x: auto; }
    .est-paper .est-head { display: flex; flex-wrap: wrap; gap: 8px 24px; justify-content: space-between; border-bottom: 3px solid #f59e0b; padding-bottom: 12px; font-size: 13px; }
    .est-paper .est-head strong { font-size: 18px; }
    @include('estimates.styles')
</style>

<div class="est-paper" dir="rtl">
    <div class="est-head">
        <div>
            <strong>{{ $estimate->number }}</strong>
            <div class="est-muted">{{ $estimate->project?->name }} · {{ $estimate->pricingModelLabel() }}</div>
        </div>
        <div class="est-muted">
            صادرة {{ $estimate->issued_at?->format('Y-m-d') }}
            @if ($estimate->valid_until) · سارية حتى {{ $estimate->valid_until->format('Y-m-d') }} @endif
        </div>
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
