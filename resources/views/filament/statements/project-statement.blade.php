<x-filament-panels::page>
    @include('filament.statements._styles')
    @php
        $balanceLabel = fn (float $v) => number_format($v, 2);
        $closing = $statement['closing'];
    @endphp

    <div class="st-print-head">
        <h2 style="font-size: 16pt; font-weight: 700;">كشف حساب المشروع: {{ $project->name }}</h2>
        <div>العميل: {{ $project->client?->name }}
            — {{ $this->from ? 'من '.\Carbon\Carbon::parse($this->from)->format('d/m/Y') : '' }} {{ $this->to ? 'لحد '.\Carbon\Carbon::parse($this->to)->format('d/m/Y') : '' }}
            — اتطبع {{ now()->format('d/m/Y') }}</div>
    </div>

    <div class="st-filters">
        @include('filament.statements._date-filters')
    </div>

    <div class="st-cards">
        @foreach ($document->cards as $card)
            <div class="st-card" @if ($card[0] === 'الرصيد') style="border-color: rgba(var(--{{ ($document->balanceOwed ? $statement['closing'] > 0 : $statement['closing'] < 0) ? 'danger' : 'success' }}-500), .5)" @endif>
                <div class="k">{{ $card[0] }}</div>
                <div class="v">{{ $card[1] }}</div>
                @if (! empty($card[2]))<div class="s">{{ $card[2] }}</div>@endif
            </div>
        @endforeach
    </div>

    @if ($statement['pending_expenses'] > 0)
        <div class="st-muted st-no-print">⚠ فيه {{ $statement['pending_expenses'] }} مصروف مستني مراجعة، ومش داخل في الكشف لحد ما يتعتمد.</div>
    @endif

    <x-filament::section>
        @include('filament.statements._ledger', [
            'debitLabel' => 'مدين (وارد)',
            'creditLabel' => 'دائن (منصرف)',
            'showProject' => false,
            'debitClass' => 'st-credit',
            'creditClass' => 'st-debit',
            'balanceLabel' => $balanceLabel,
        ])
    </x-filament::section>
</x-filament-panels::page>
