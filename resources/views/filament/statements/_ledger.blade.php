{{-- $statement, $debitLabel, $creditLabel, $showProject, $balanceLabel (fn float => string) --}}
@php($fmt = fn ($v) => $v ? number_format($v, 2) : '')
@php($dc = $debitClass ?? 'st-debit')
@php($cc = $creditClass ?? 'st-credit')
<div style="overflow-x: auto;">
    <table class="st-table">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>النوع</th>
                <th>البيان</th>
                @if ($showProject)<th>المشروع</th>@endif
                <th>المرجع</th>
                <th class="num">{{ $debitLabel }}</th>
                <th class="num">{{ $creditLabel }}</th>
                <th class="num">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @if ($statement['opening'] != 0)
                <tr class="st-open">
                    <td colspan="{{ $showProject ? 5 : 4 }}">رصيد أول المدة</td>
                    <td class="num"></td><td class="num"></td>
                    <td class="num">{{ $balanceLabel($statement['opening']) }}</td>
                </tr>
            @endif
            @forelse ($statement['lines'] as $line)
                <tr>
                    <td style="white-space: nowrap;">{{ $line['date']->format('d/m/Y') }}</td>
                    <td><span class="st-kind">{{ $line['kind'] }}</span></td>
                    <td>{{ $line['description'] }}</td>
                    @if ($showProject)<td class="st-muted">{{ $line['project'] }}</td>@endif
                    <td class="st-muted" style="white-space: nowrap;">{{ $line['reference'] }}</td>
                    <td class="num {{ $dc }}">{{ $fmt($line['debit']) }}</td>
                    <td class="num {{ $cc }}">{{ $fmt($line['credit']) }}</td>
                    <td class="num">{{ $balanceLabel($line['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $showProject ? 8 : 7 }}" style="text-align: center; padding: 2rem;" class="st-muted">مفيش حركات في الفترة دي.</td></tr>
            @endforelse
            @if ($statement['lines'] !== [])
                <tr class="st-sum">
                    <td colspan="{{ $showProject ? 5 : 4 }}">الإجمالي</td>
                    <td class="num {{ $dc }}">{{ number_format($statement['debit'], 2) }}</td>
                    <td class="num {{ $cc }}">{{ number_format($statement['credit'], 2) }}</td>
                    <td class="num">{{ $balanceLabel($statement['closing']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
