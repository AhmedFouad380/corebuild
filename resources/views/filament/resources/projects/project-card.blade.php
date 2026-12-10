{{--
    Project card for the projects grid (ProjectResource::table). Relations are eager loaded
    there: client, contract, projectManager, phases.supervisor, phases.subPhases, approvedEstimate,
    plus items_count and active_craftsmen_count.
--}}
@php
    $item = is_callable($getRecord ?? null) ? $getRecord() : ($record ?? null);
    if ($item instanceof \Closure) {
        $item = $item();
    }
@endphp

@if ($item)
@php
    $user = auth()->user();
    $canSeeMoney = (bool) $user?->canSeeProjectFinancials();
    $canSeeProgress = (bool) $user?->canSeeProjectProgress();

    $progress = (float) ($item->progress_percentage ?? 0);
    $elapsed = $item->timeElapsedPercent();
    $daysLeft = $item->daysToDelivery();
    $isDelayed = $item->isScheduleDelayed();
    $delayedCount = $item->delayed_sub_phases_count;
    $currentPhase = $item->currentPhase();
    $phasesDone = $item->phases->filter(fn ($p) => $p->status === 'completed' || (float) $p->progress_percentage >= 100)->count();

    $theme = match ($item->project_type) {
        'construction' => ['name' => 'بناء ومقاولات', 'color' => '#38bdf8', 'soft' => 'rgba(56,189,248,.12)', 'icon' => '🏗️'],
        'renovation' => ['name' => 'ترميم وتجديد', 'color' => '#fbbf24', 'soft' => 'rgba(251,191,36,.12)', 'icon' => '🔨'],
        'commercial' => ['name' => 'تجاري وإداري', 'color' => '#a78bfa', 'soft' => 'rgba(167,139,250,.12)', 'icon' => '🏢'],
        default => ['name' => 'تشطيب وديكور', 'color' => '#fb7185', 'soft' => 'rgba(251,113,133,.12)', 'icon' => '🎨'],
    };

    $status = match (true) {
        $item->status === 'cancelled' => ['ملغي', '#f87171', 'rgba(239,68,68,.15)'],
        $item->status === 'completed' => ['مكتمل ومسلّم', '#34d399', 'rgba(16,185,129,.15)'],
        $item->status === 'on_hold' => ['متوقف مؤقتاً', '#fbbf24', 'rgba(245,158,11,.15)'],
        $isDelayed => ['متأخر', '#f87171', 'rgba(239,68,68,.15)'],
        $item->status === 'in_progress' => ['قيد التنفيذ', '#60a5fa', 'rgba(59,130,246,.15)'],
        default => ['لم يبدأ', '#94a3b8', 'rgba(148,163,184,.15)'],
    };

    $progressColor = match (true) {
        $progress >= 100 => '#10b981',
        $elapsed !== null && $elapsed - $progress > 15 => '#f87171',
        $progress > 0 => '#3b82f6',
        default => '#64748b',
    };

    $deliveryText = match (true) {
        $item->status === 'completed' => $item->actual_end_date ? 'اتسلّم '.$item->actual_end_date->format('d/m/Y') : 'اتسلّم',
        $daysLeft === null => 'من غير ميعاد تسليم',
        $daysLeft < 0 => 'متأخر '.abs($daysLeft).' يوم عن التسليم',
        $daysLeft === 0 => 'التسليم النهارده',
        default => 'باقي '.$daysLeft.' يوم على التسليم',
    };
    $deliveryColor = $daysLeft !== null && $daysLeft < 0 ? '#f87171' : ($daysLeft !== null && $daysLeft <= 14 ? '#fbbf24' : '#cbd5e1');

    $estimate = $item->approvedEstimate;
    $spent = (float) $item->total_expenses_amount;
    $budget = $estimate ? (float) $estimate->cost_total : null;
    $budgetWithReserve = $estimate ? (float) $estimate->cost_total + (float) $estimate->risk_total : null;
    $spentPercent = $budget ? min(100, round($spent / $budget * 100)) : null;
    $budgetColor = match (true) {
        $budget === null => '#64748b',
        $spent > $budgetWithReserve => '#ef4444',
        $spent > $budget => '#f59e0b',
        default => '#10b981',
    };

    $supervisors = $item->phases->pluck('supervisor')->filter()->unique('id');
    $viewUrl = \App\Filament\Resources\ProjectResource::getUrl('view', ['record' => $item]);
    $editUrl = $user?->can('update', $item) ? \App\Filament\Resources\ProjectResource::getUrl('edit', ['record' => $item]) : null;

    $chip = 'display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;background:rgba(148,163,184,.1);border:1px solid rgba(148,163,184,.18);color:#cbd5e1;white-space:nowrap;';
@endphp

<div dir="rtl"
     style="position:relative;display:flex;flex-direction:column;height:100%;width:100%;overflow:hidden;border-radius:20px;background:rgba(30,41,59,.88);border:1px solid rgba(255,255,255,.08);box-shadow:0 10px 28px -8px rgba(0,0,0,.45);color:#e2e8f0;"
     class="transition duration-200 hover:-translate-y-0.5 hover:border-amber-500/40">

    {{-- Accent line in the project type colour --}}
    <div style="height:4px;background:{{ $theme['color'] }};opacity:.85;"></div>

    <div style="padding:18px 18px 14px;display:flex;flex-direction:column;gap:14px;flex:1;">

        {{-- Header: type, code, status --}}
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                <div style="width:42px;height:42px;flex-shrink:0;border-radius:12px;background:{{ $theme['soft'] }};border:1px solid {{ $theme['color'] }}44;display:flex;align-items:center;justify-content:center;font-size:20px;">{{ $theme['icon'] }}</div>
                <div style="min-width:0;">
                    <div style="font-size:11px;font-weight:800;color:{{ $theme['color'] }};">{{ $theme['name'] }}</div>
                    <div style="font-size:11px;color:#94a3b8;font-family:ui-monospace,monospace;">{{ $item->project_code }}</div>
                </div>
            </div>
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:5px;flex-shrink:0;">
                <span style="display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;padding:4px 10px;border-radius:999px;color:{{ $status[1] }};background:{{ $status[2] }};border:1px solid {{ $status[1] }}55;">
                    <span style="width:6px;height:6px;border-radius:50%;background:{{ $status[1] }};"></span>{{ $status[0] }}
                </span>
                @if ($canSeeMoney)
                    <span style="font-size:10px;font-weight:700;color:#fbbf24;">
                        {{ ($item->contract?->pricing_model ?? 'cost_plus_percent') === 'fixed_price' ? 'سعر مقطوع' : 'نسبة إشراف '.number_format((float) $item->management_fee_percentage, 0).'%' }}
                    </span>
                @endif
            </div>
        </div>

        {{-- Name, client, location --}}
        <div style="min-width:0;">
            <a href="{{ $viewUrl }}" style="display:block;font-size:17px;font-weight:900;color:#fff;line-height:1.35;text-decoration:none;" class="hover:text-amber-400">{{ $item->name }}</a>
            <div style="margin-top:4px;font-size:12px;color:#94a3b8;display:flex;flex-wrap:wrap;gap:4px 12px;">
                <span>👤 {{ $item->client?->name ?? '—' }}</span>
                <span style="max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">📍 {{ $item->location_address ?: 'العنوان في العقد' }}</span>
                @if ($item->latitude && $item->longitude)
                    <a href="https://www.google.com/maps?q={{ $item->latitude }},{{ $item->longitude }}" target="_blank" style="color:#60a5fa;font-weight:700;text-decoration:none;">الخريطة ↗</a>
                @endif
            </div>
        </div>

        {{-- Progress vs time used --}}
        @if ($canSeeProgress)
            <div style="background:rgba(15,23,42,.55);border:1px solid rgba(255,255,255,.05);border-radius:14px;padding:12px 14px;display:flex;flex-direction:column;gap:8px;">
                <div>
                    <div style="display:flex;justify-content:space-between;font-size:11px;font-weight:700;margin-bottom:4px;">
                        <span style="color:#94a3b8;">الإنجاز</span>
                        <span style="color:{{ $progressColor }};font-family:ui-monospace,monospace;">{{ number_format($progress, 0) }}%</span>
                    </div>
                    <div style="height:7px;border-radius:99px;background:rgba(148,163,184,.15);overflow:hidden;">
                        <div style="height:100%;width:{{ min(100, $progress) }}%;background:{{ $progressColor }};border-radius:99px;"></div>
                    </div>
                </div>
                @if ($elapsed !== null)
                    <div>
                        <div style="display:flex;justify-content:space-between;font-size:11px;font-weight:700;margin-bottom:4px;">
                            <span style="color:#94a3b8;">الوقت المستهلك</span>
                            <span style="color:#94a3b8;font-family:ui-monospace,monospace;">{{ $elapsed }}%</span>
                        </div>
                        <div style="height:4px;border-radius:99px;background:rgba(148,163,184,.15);overflow:hidden;">
                            <div style="height:100%;width:{{ $elapsed }}%;background:#94a3b8;border-radius:99px;"></div>
                        </div>
                    </div>
                @endif
                @if ($currentPhase)
                    <div style="font-size:11px;color:#94a3b8;display:flex;justify-content:space-between;gap:8px;">
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">المرحلة الحالية: <strong style="color:#e2e8f0;">{{ $currentPhase->name }}</strong></span>
                        <span style="flex-shrink:0;">{{ $phasesDone }}/{{ $item->phases->count() }} مراحل</span>
                    </div>
                @endif
            </div>
        @endif

        {{-- Dates --}}
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:11px;">
            <div style="color:#94a3b8;">البداية<div style="color:#e2e8f0;font-weight:800;font-size:12px;">{{ $item->start_date?->format('d/m/Y') ?? '—' }}</div></div>
            <div style="color:#94a3b8;">التسليم<div style="color:#e2e8f0;font-weight:800;font-size:12px;">{{ $item->expected_end_date?->format('d/m/Y') ?? '—' }}</div></div>
            <div style="grid-column:1 / -1;font-weight:800;color:{{ $deliveryColor }};">⏱ {{ $deliveryText }}@if ($delayedCount > 0) <span style="color:#f87171;">· {{ $delayedCount }} بند متأخر</span>@endif</div>
        </div>

        {{-- Budget (approved estimate) vs spent --}}
        @if ($canSeeMoney)
            <div style="background:rgba(15,23,42,.55);border:1px solid rgba(255,255,255,.05);border-radius:14px;padding:12px 14px;">
                @if ($budget)
                    <div style="display:flex;justify-content:space-between;font-size:11px;font-weight:700;margin-bottom:4px;">
                        <span style="color:#94a3b8;">المصروف من الميزانية</span>
                        <span style="color:{{ $budgetColor }};">{{ number_format($spent, 0) }} / {{ number_format($budget, 0) }} ج.م</span>
                    </div>
                    <div style="height:6px;border-radius:99px;background:rgba(148,163,184,.15);overflow:hidden;">
                        <div style="height:100%;width:{{ $spentPercent }}%;background:{{ $budgetColor }};border-radius:99px;"></div>
                    </div>
                @endif
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-top:{{ $budget ? '10px' : '0' }};text-align:center;">
                    <div><div style="font-size:10px;color:#94a3b8;">المصروفات</div><div style="font-size:12px;font-weight:900;color:#fff;">{{ number_format($spent, 0) }}</div></div>
                    <div><div style="font-size:10px;color:#94a3b8;">أتعاب الإشراف</div><div style="font-size:12px;font-weight:900;color:#fbbf24;">{{ number_format((float) $item->total_management_fees, 0) }}</div></div>
                    <div><div style="font-size:10px;color:#94a3b8;">رصيد العهدة</div><div style="font-size:12px;font-weight:900;color:{{ (float) $item->client_balance >= 0 ? '#34d399' : '#f87171' }};">{{ number_format((float) $item->client_balance, 0) }}</div></div>
                </div>
            </div>
        @endif

        {{-- Quick counts --}}
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <span style="{{ $chip }}">🧱 {{ $item->items_count }} بند</span>
            <span style="{{ $chip }}">👷 {{ $item->active_craftsmen_count }} صنايعي في الموقع</span>
            @if ($estimate)
                <span style="{{ $chip }}color:#34d399;border-color:rgba(16,185,129,.3);">✔ مقايسة معتمدة v{{ $estimate->version }}</span>
            @endif
        </div>
    </div>

    {{-- Footer: team and actions --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 18px;border-top:1px solid rgba(255,255,255,.07);background:rgba(15,23,42,.35);">
        <div style="display:flex;align-items:center;min-width:0;">
            @if ($item->projectManager)
                <span title="مدير المشروع: {{ $item->projectManager->name }}" style="width:30px;height:30px;border-radius:50%;background:#f59e0b;color:#fff;font-size:12px;font-weight:900;display:flex;align-items:center;justify-content:center;border:2px solid #1e293b;">{{ mb_substr($item->projectManager->name, 0, 1) }}</span>
            @endif
            @foreach ($supervisors->take(3) as $sup)
                <span title="مشرف: {{ $sup->name }}" style="width:30px;height:30px;border-radius:50%;background:#3b82f6;color:#fff;font-size:12px;font-weight:900;display:flex;align-items:center;justify-content:center;border:2px solid #1e293b;margin-right:-8px;">{{ mb_substr($sup->name, 0, 1) }}</span>
            @endforeach
            <span style="font-size:11px;color:#94a3b8;margin-right:8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $item->projectManager?->name }}</span>
        </div>
        <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
            @if ($editUrl)
                <a href="{{ $editUrl }}" title="تعديل" style="width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:rgba(148,163,184,.12);border:1px solid rgba(148,163,184,.2);color:#cbd5e1;text-decoration:none;">✎</a>
            @endif
            <a href="{{ $viewUrl }}" style="display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:10px;background:#f59e0b;color:#111827;font-size:13px;font-weight:900;text-decoration:none;" class="hover:opacity-90">
                فتح المشروع <span>←</span>
            </a>
        </div>
    </div>
</div>
@endif
