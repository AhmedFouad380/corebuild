<x-filament-panels::page>
    @include('filament.statements._styles')
    @php
        $balanceLabel = fn (float $v) => $v == 0 ? '0.00' : number_format(abs($v), 2).($v > 0 ? ' عليه' : ' له');
        $closing = $statement['closing'];
    @endphp

    <div class="st-print-head">
        <h2 style="font-size: 16pt; font-weight: 700;">كشف حساب العميل: {{ $client->name }}</h2>
        <div>{{ $client->phone }} — {{ $this->project ? ($projects[(int) $this->project] ?? '') : 'كل المشاريع' }}
            — {{ $this->from ? 'من '.\Carbon\Carbon::parse($this->from)->format('d/m/Y') : '' }} {{ $this->to ? 'لحد '.\Carbon\Carbon::parse($this->to)->format('d/m/Y') : '' }}
            — اتطبع {{ now()->format('d/m/Y') }}</div>
    </div>

    <div class="st-filters">
        <div style="min-width: 14rem;">
            <label>المشروع</label>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="project">
                    <option value="">كل المشاريع ({{ count($projects) }})</option>
                    @foreach ($projects as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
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

    <x-filament::section>
        @include('filament.statements._ledger', [
            'debitLabel' => 'مدين (عليه)',
            'creditLabel' => 'دائن (له)',
            'showProject' => ! $this->project && count($projects) > 1,
            'balanceLabel' => $balanceLabel,
        ])
    </x-filament::section>

    @if ($statement['pending'] !== [])
        <x-filament::section heading="دفعات مراحل لسه متحصّلتش" description="مش داخلة في الرصيد اللي فوق لحد ما تتحصّل.">
            <table class="st-table">
                <tbody>
                    @foreach ($statement['pending'] as $row)
                        <tr>
                            <td>{{ $row['title'] }}</td>
                            @if (count($projects) > 1)<td class="st-muted">{{ $row['project'] }}</td>@endif
                            <td class="num">{{ number_format($row['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
