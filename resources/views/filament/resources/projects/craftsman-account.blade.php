{{-- One craftsman's account on one booking: the agreement, each payment, and what is left. --}}
@php
    use App\Models\CraftsmanPayment;
    $total = $assignment->contractTotal();
    $paid = (float) $payments->where('status', CraftsmanPayment::PAID)->sum('paid_amount');
    $pending = (float) $payments->where('status', CraftsmanPayment::DUE)->sum('due_amount');
    $retention = round((float) $assignment->agreed_amount * (float) $assignment->retention_percent / 100, 2);
    $money = fn ($v) => number_format((float) $v, 0).' ج.م';
@endphp
<style>
    .ca-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: .625rem; margin-bottom: 1rem; }
    .ca-tile { padding: .625rem .75rem; border-radius: .75rem; background: rgba(var(--gray-500), .08); }
    .ca-tile span { display: block; font-size: .75rem; color: rgb(var(--gray-500)); }
    .ca-tile strong { font-size: 1.0625rem; font-weight: 800; }
    .ca-table { width: 100%; font-size: .8125rem; border-collapse: collapse; }
    .ca-table th { text-align: start; font-weight: 700; color: rgb(var(--gray-500)); padding: .5rem; border-bottom: 1px solid rgba(var(--gray-500), .2); }
    .ca-table td { padding: .5rem; border-bottom: 1px solid rgba(var(--gray-500), .1); }
    .ca-muted { color: rgb(var(--gray-500)); font-size: .75rem; }
</style>

<div class="ca-tiles">
    <div class="ca-tile"><span>{{ $assignment->isSettled() ? 'الحساب النهائي' : 'إجمالي الاتفاق' }}</span><strong>{{ $money($total) }}</strong></div>
    <div class="ca-tile"><span>المقدم</span><strong>{{ $money($assignment->advance_amount) }}</strong></div>
    <div class="ca-tile"><span>المحجوز لحد الاستلام ({{ (float) $assignment->retention_percent }}%)</span><strong>{{ $money($retention) }}</strong></div>
    <div class="ca-tile"><span>اتصرف فعلاً</span><strong style="color: rgb(var(--success-600));">{{ $money($paid) }}</strong></div>
    <div class="ca-tile"><span>مستحق ولسه متصرفش</span><strong style="color: rgb(var(--warning-600));">{{ $money($pending) }}</strong></div>
    <div class="ca-tile"><span>الباقي له</span><strong style="color: {{ $total - $paid < 0 ? 'rgb(var(--danger-600))' : 'inherit' }};">{{ $money($total - $paid) }}</strong></div>
</div>

@if ($payments->isEmpty())
    <p class="ca-muted">مفيش دفعات لسه.</p>
@else
    <table class="ca-table">
        <thead>
            <tr><th>الدفعة</th><th>الميعاد</th><th>المستحق</th><th>اتصرف</th><th>الحالة</th></tr>
        </thead>
        <tbody>
            @foreach ($payments as $payment)
                <tr>
                    <td>
                        {{ $payment->title }}
                        @if ($payment->earned_amount !== null)
                            <div class="ca-muted">قيمة الشغل {{ $money($payment->earned_amount) }}</div>
                        @endif
                    </td>
                    <td>{{ $payment->due_date->format('d/m/Y') }}</td>
                    <td>{{ $money($payment->due_amount) }}</td>
                    <td>
                        {{ $payment->paid_amount !== null ? $money($payment->paid_amount) : '—' }}
                        @if (($diff = $payment->difference()) !== null && abs($diff) >= 0.01)
                            <div class="ca-muted">{{ $diff > 0 ? 'زيادة' : 'أقل' }} {{ $money(abs($diff)) }}</div>
                        @endif
                    </td>
                    <td><x-filament::badge :color="CraftsmanPayment::STATUSES[$payment->status][1]">{{ CraftsmanPayment::STATUSES[$payment->status][0] }}</x-filament::badge></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
