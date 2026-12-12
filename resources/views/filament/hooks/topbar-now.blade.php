{{-- Today's date (Gregorian and Hijri) and a live Cairo clock, beside the search box. --}}
<style>
    .tb-now { display: none; align-items: center; gap: .625rem; margin-inline-end: .75rem; padding: .375rem .75rem; border-radius: .75rem;
        background: rgba(var(--gray-950), .04); box-shadow: inset 0 0 0 1px rgba(var(--gray-950), .06); }
    .dark .tb-now { background: rgba(255, 255, 255, .04); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .08); }
    @media (min-width: 1024px) { .tb-now { display: flex; } }
    .tb-now svg { width: 1.25rem; height: 1.25rem; color: rgb(var(--primary-500)); flex-shrink: 0; }
    .tb-now-dates { display: flex; flex-direction: column; line-height: 1.25; }
    .tb-now-date { font-size: .8125rem; font-weight: 700; color: rgb(var(--gray-950)); white-space: nowrap; }
    .tb-now-hijri { font-size: .6875rem; color: rgb(var(--gray-500)); white-space: nowrap; }
    .tb-now-sep { width: 1px; height: 2rem; background: rgba(var(--gray-500), .25); }
    .tb-now-time { font-size: 1rem; font-weight: 800; font-variant-numeric: tabular-nums; color: rgb(var(--gray-950)); white-space: nowrap; }
    .dark .tb-now-date, .dark .tb-now-time { color: #fff; }
</style>
<div
    class="tb-now"
    title="التاريخ والوقت بتوقيت القاهرة"
    x-data="{
        now: new Date(),
        fmt(options, calendar = '') {
            return new Intl.DateTimeFormat('ar-EG-u-' + calendar + 'nu-latn', { timeZone: 'Africa/Cairo', ...options }).format(this.now)
        },
    }"
    x-init="setInterval(() => now = new Date(), 1000)"
>
    <x-filament::icon icon="heroicon-o-calendar-days" />
    <div class="tb-now-dates">
        <span class="tb-now-date" x-text="fmt({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></span>
        <span class="tb-now-hijri" x-text="fmt({ day: 'numeric', month: 'long', year: 'numeric' }, 'ca-islamic-umalqura-')"></span>
    </div>
    <span class="tb-now-sep"></span>
    <x-filament::icon icon="heroicon-o-clock" />
    <span class="tb-now-time" dir="ltr" x-text="fmt({ hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true })"></span>
</div>
