{{-- What a new payroll will pay, shown on the create form (PayrollService::preview). --}}
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $total = fn ($key) => array_sum(array_column($rows, $key));
    $methods = \App\Models\Employee::PAYMENT_METHODS;
@endphp
<style>
    .pp-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .pp-card { border: 1px solid rgba(var(--gray-400), .3); border-radius: 10px; padding: 10px 14px; }
    .pp-card small { display: block; font-size: 12px; color: rgb(var(--gray-500)); }
    .pp-card b { font-size: 18px; font-variant-numeric: tabular-nums; }
    .pp-card.net { border-color: rgba(var(--success-500), .5); background: rgba(var(--success-500), .08); }
    .pp-card.net b { color: rgb(var(--success-600)); }
    .dark .pp-card.net b { color: rgb(var(--success-400)); }
    .pp-wrap { overflow-x: auto; border: 1px solid rgba(var(--gray-400), .3); border-radius: 10px; }
    .pp-table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .pp-table th { text-align: start; font-weight: 600; font-size: 12.5px; color: rgb(var(--gray-500)); padding: 10px 12px; background: rgba(var(--gray-400), .08); white-space: nowrap; }
    .pp-table td { padding: 10px 12px; border-top: 1px solid rgba(var(--gray-400), .2); white-space: nowrap; }
    .pp-table .num { text-align: left; font-variant-numeric: tabular-nums; }
    .pp-table td small { display: block; font-size: 12px; color: rgb(var(--gray-500)); }
    .pp-table tfoot td { font-weight: 700; background: rgba(var(--gray-400), .08); }
    .pp-adv { color: rgb(var(--warning-600)); }
    .dark .pp-adv { color: rgb(var(--warning-400)); }
    .pp-late { color: rgb(var(--danger-600)); font-size: 12px; display: block; }
    .dark .pp-late { color: rgb(var(--danger-400)); }
    .pp-empty { text-align: center; padding: 26px; color: rgb(var(--gray-500)); }
</style>

@if ($rows === [])
    <div class="pp-wrap pp-empty">
        مفيش موظفين شغالين في الشهر ده.
        <a href="{{ \App\Filament\Resources\EmployeeResource::getUrl('create') }}" style="color: rgb(var(--primary-600)); font-weight: 600">ضيف موظف</a>
    </div>
@else
    <div class="pp-cards">
        <div class="pp-card"><small>عدد الموظفين</small><b>{{ count($rows) }}</b></div>
        <div class="pp-card"><small>المرتبات والبدلات</small><b>{{ $m($total('gross')) }}</b></div>
        <div class="pp-card"><small>استقطاعات ثابتة (-)</small><b>{{ $m($total('fixed')) }}</b></div>
        <div class="pp-card"><small>أقساط سلف (-)</small><b>{{ $m($total('advance')) }}</b></div>
        <div class="pp-card net"><small>إجمالي اللي هيتصرف</small><b>{{ $m($total('net')) }} ج.م</b></div>
    </div>

    <div class="pp-wrap">
        <table class="pp-table">
            <thead>
            <tr>
                <th>الموظف</th>
                <th class="num">المرتب والبدلات</th>
                <th class="num">استقطاعات</th>
                <th class="num">قسط سلفة</th>
                <th class="num">الصافي</th>
                <th>القبض</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><b>{{ $row['employee']->name }}</b><small>{{ collect([$row['employee']->code, $row['employee']->job_title])->filter()->join(' · ') }}</small></td>
                    <td class="num">{{ $m($row['gross']) }}</td>
                    <td class="num">{{ $row['fixed'] ? $m($row['fixed']) : '—' }}</td>
                    <td class="num">
                        <span class="{{ $row['advance'] ? 'pp-adv' : '' }}">{{ $row['advance'] ? $m($row['advance']) : '—' }}</span>
                        @if ($row['postponed'] > 0)<span class="pp-late">هيتأجل {{ $m($row['postponed']) }} (أكبر من المرتب)</span>@endif
                    </td>
                    <td class="num"><b>{{ $m($row['net']) }}</b></td>
                    <td>{{ $methods[$row['employee']->payment_method] ?? '' }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr>
                <td>الإجمالي</td>
                <td class="num">{{ $m($total('gross')) }}</td>
                <td class="num">{{ $m($total('fixed')) }}</td>
                <td class="num">{{ $m($total('advance')) }}</td>
                <td class="num">{{ $m($total('net')) }}</td>
                <td></td>
            </tr>
            </tfoot>
        </table>
    </div>
@endif
