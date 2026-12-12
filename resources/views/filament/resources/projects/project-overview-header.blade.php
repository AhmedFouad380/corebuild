{{--
    Summary header on the project page (admin and client portal): identity, then KPI tiles.
    Every tile follows the same permissions as the rest of the system:
    progress → canSeeProjectProgress, money → canSeeProjectFinancials, craftsmen → view_craftsman_assignments.
--}}
@php
    $user = auth()->user();
    $canSeeMoney = (bool) $user?->canSeeProjectFinancials();
    $canSeeProgress = (bool) $user?->canSeeProjectProgress();
    $canSeeCrew = (bool) $user?->can('view_craftsman_assignments') && $project->relationLoaded('craftsmanAssignments');

    $progress = (float) $project->progress_percentage;
    $elapsed = $project->timeElapsedPercent();
    $daysLeft = $project->daysToDelivery();
    $isDelayed = $project->isScheduleDelayed();
    $currentPhase = $project->currentPhase();
    $phasesDone = $project->phases->filter(fn ($p) => $p->status === 'completed' || (float) $p->progress_percentage >= 100)->count();

    $typeLabel = match ($project->project_type) {
        'construction' => '🏗️ بناء ومقاولات',
        'renovation' => '🔨 ترميم وتجديد',
        'commercial' => '🏢 تجاري وإداري',
        default => '🎨 تشطيب وديكور',
    };

    $status = match (true) {
        $project->status === 'cancelled' => ['ملغي', '#f87171'],
        $project->status === 'completed' => ['مكتمل ومسلّم', '#34d399'],
        $project->status === 'on_hold' => ['متوقف مؤقتاً', '#fbbf24'],
        $isDelayed => ['متأخر', '#f87171'],
        $project->status === 'in_progress' => ['قيد التنفيذ', '#60a5fa'],
        default => ['لم يبدأ', '#94a3b8'],
    };

    $progressColor = match (true) {
        $progress >= 100 => '#10b981',
        $elapsed !== null && $elapsed - $progress > 15 => '#f87171',
        $progress > 0 => '#3b82f6',
        default => '#64748b',
    };

    $deliveryText = match (true) {
        $project->status === 'completed' => 'اتسلّم'.($project->actual_end_date ? ' '.$project->actual_end_date->format('d/m/Y') : ''),
        $daysLeft === null => 'مفيش ميعاد تسليم',
        $daysLeft < 0 => 'متأخر '.abs($daysLeft).' يوم',
        $daysLeft === 0 => 'التسليم النهارده',
        default => 'باقي '.$daysLeft.' يوم',
    };
    $deliveryColor = $daysLeft !== null && $daysLeft < 0 ? '#f87171' : ($daysLeft !== null && $daysLeft <= 14 ? '#fbbf24' : '#34d399');

    if ($canSeeCrew) {
        $crew = $project->craftsmanAssignments;
        $onSite = $crew->where('status', \App\Enums\CraftsmanAssignmentStatus::Active);
        $lateCrew = $crew->filter->isLate();
        $nextUp = $crew->where('status', \App\Enums\CraftsmanAssignmentStatus::Planned)->filter(fn ($a) => $a->start_date->gte(today()))->sortBy('start_date')->first();
    }

    $estimate = $project->approvedEstimate;
    $spent = (float) $project->total_expenses_amount;

    $tile = 'background:rgba(15,23,42,.6);border:1px solid rgba(255,255,255,.07);border-radius:18px;padding:14px 16px;display:flex;flex-direction:column;gap:6px;min-width:0;';
    $tileLabel = 'font-size:11px;font-weight:800;color:#94a3b8;';
    $tileValue = 'font-size:20px;font-weight:900;color:#fff;line-height:1.2;';
    $tileSub = 'font-size:11px;color:#94a3b8;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
    $bar = fn ($percent, $color, $height = 6) => '<div style="height:'.$height.'px;border-radius:99px;background:rgba(148,163,184,.15);overflow:hidden;"><div style="height:100%;width:'.max(0, min(100, $percent)).'%;background:'.$color.';border-radius:99px;"></div></div>';
@endphp

<div dir="rtl" style="background:rgba(30,41,59,.9);border:1px solid rgba(255,255,255,.1);border-radius:24px;padding:22px 24px;position:relative;overflow:hidden;box-shadow:0 15px 35px -5px rgba(0,0,0,.45);color:#e2e8f0;">
    <div style="position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,#f59e0b,#ec4899,#3b82f6);"></div>

    {{-- Identity --}}
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;">
        <div style="min-width:0;">
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                <span style="font-size:11px;font-weight:800;padding:3px 10px;border-radius:8px;background:rgba(148,163,184,.12);border:1px solid rgba(148,163,184,.2);">{{ $typeLabel }}</span>
                <span style="font-size:11px;font-weight:800;padding:3px 10px;border-radius:8px;color:{{ $status[1] }};background:{{ $status[1] }}1f;border:1px solid {{ $status[1] }}55;">● {{ $status[0] }}</span>
                @if ($canSeeMoney)
                    <span style="font-size:11px;font-weight:800;padding:3px 10px;border-radius:8px;color:#38bdf8;background:rgba(56,189,248,.12);border:1px solid rgba(56,189,248,.25);">
                        {{ ($project->contract?->pricing_model ?? 'cost_plus_percent') === 'fixed_price' ? 'عقد سعر مقطوع' : 'عقد نسبة إشراف '.number_format((float) $project->management_fee_percentage, 0).'%' }}
                    </span>
                @endif
                @if ($estimate)
                    <span style="font-size:11px;font-weight:800;padding:3px 10px;border-radius:8px;color:#34d399;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);">✔ مقايسة معتمدة v{{ $estimate->version }}</span>
                @endif
            </div>
            <h2 style="font-size:24px;font-weight:900;color:#fff;margin:0 0 6px;line-height:1.3;">{{ $project->name }}</h2>
            <div style="font-size:13px;color:#94a3b8;display:flex;gap:6px 14px;flex-wrap:wrap;">
                <span>كود: <strong style="color:#f1f5f9;font-family:ui-monospace,monospace;">{{ $project->project_code }}</strong></span>
                <span>👤 العميل: <strong style="color:#f1f5f9;">{{ $project->client?->name ?? '—' }}</strong></span>
                @if ($project->projectManager)
                    <span>🧑‍💼 المدير: <strong style="color:#f1f5f9;">{{ $project->projectManager->name }}</strong></span>
                @endif
                <span>📍 {{ $project->location_address ?: 'العنوان في العقد' }}</span>
                @if ($project->latitude && $project->longitude)
                    <a href="https://www.google.com/maps?q={{ $project->latitude }},{{ $project->longitude }}" target="_blank" style="color:#60a5fa;font-weight:700;text-decoration:none;">فتح الخريطة ↗</a>
                @endif
            </div>
        </div>
    </div>

    {{-- KPI tiles --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-top:18px;">

        @if ($canSeeProgress)
            <div style="{{ $tile }}">
                <span style="{{ $tileLabel }}">نسبة الإنجاز الكلية</span>
                <span style="{{ $tileValue }}color:{{ $progressColor }};">{{ number_format($progress, 0) }}%</span>
                {!! $bar($progress, $progressColor) !!}
                @if ($elapsed !== null)
                    <span style="{{ $tileSub }}">الوقت المستهلك {{ $elapsed }}%
                        @if ($elapsed - $progress > 15)
                            <strong style="color:#f87171;">· الإنجاز ورا الجدول</strong>
                        @endif
                    </span>
                @endif
            </div>
        @endif

        <div style="{{ $tile }}">
            <span style="{{ $tileLabel }}">التسليم</span>
            <span style="{{ $tileValue }}color:{{ $deliveryColor }};">{{ $deliveryText }}</span>
            <span style="{{ $tileSub }}">{{ $project->start_date?->format('d/m/Y') ?? '—' }} ← {{ $project->expected_end_date?->format('d/m/Y') ?? '—' }}</span>
            @if ($project->delayed_sub_phases_count > 0)
                <span style="font-size:11px;font-weight:800;color:#f87171;">{{ $project->delayed_sub_phases_count }} بند متأخر عن ميعاده</span>
            @endif
        </div>

        <div style="{{ $tile }}">
            <span style="{{ $tileLabel }}">المرحلة الحالية</span>
            <span style="{{ $tileValue }}font-size:16px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $currentPhase?->name ?? ($project->phases->isEmpty() ? 'مفيش مراحل لسه' : 'كل المراحل خلصت') }}</span>
            @if ($project->phases->isNotEmpty())
                {!! $bar($phasesDone / max(1, $project->phases->count()) * 100, '#a78bfa', 4) !!}
                <span style="{{ $tileSub }}">{{ $phasesDone }} من {{ $project->phases->count() }} مراحل خلصت</span>
            @endif
        </div>

        @if ($canSeeCrew)
            <div style="{{ $tile }}">
                <span style="{{ $tileLabel }}">الصنايعية في الموقع</span>
                <span style="{{ $tileValue }}">{{ $onSite->count() }} <span style="font-size:12px;color:#94a3b8;font-weight:700;">من {{ $crew->whereNotIn('status', [\App\Enums\CraftsmanAssignmentStatus::Cancelled])->count() }}</span></span>
                <span style="{{ $tileSub }}" title="{{ $onSite->map(fn ($a) => $a->craftsman?->name)->join('، ') }}">
                    {{ $onSite->isNotEmpty() ? $onSite->map(fn ($a) => $a->craftsman?->name)->take(3)->join('، ') : 'محدش شغال النهارده' }}
                </span>
                @if ($lateCrew->isNotEmpty())
                    <span style="font-size:11px;font-weight:800;color:#f87171;">⚠ {{ $lateCrew->count() }} متأخر عن مدته</span>
                @elseif ($nextUp)
                    <span style="font-size:11px;font-weight:700;color:#fbbf24;">الجاي: {{ $nextUp->craftsman?->name }} يوم {{ $nextUp->start_date->format('d/m') }}</span>
                @endif
            </div>
        @endif

        @if ($canSeeMoney)
            <div style="{{ $tile }}">
                @if ($estimate)
                    @php
                        $budget = (float) $estimate->cost_total;
                        $ceiling = $budget + (float) $estimate->risk_total;
                        $budgetColor = $spent > $ceiling ? '#ef4444' : ($spent > $budget ? '#f59e0b' : '#10b981');
                    @endphp
                    <span style="{{ $tileLabel }}">المصروف من الميزانية</span>
                    <span style="{{ $tileValue }}color:{{ $budgetColor }};">{{ $budget > 0 ? number_format($spent / $budget * 100, 0) : 0 }}%</span>
                    {!! $bar($budget > 0 ? $spent / $budget * 100 : 0, $budgetColor) !!}
                    <span style="{{ $tileSub }}">{{ number_format($spent, 0) }} من {{ number_format($budget, 0) }} ج.م · احتياطي {{ number_format((float) $estimate->risk_total, 0) }}</span>
                @else
                    <span style="{{ $tileLabel }}">المصروفات الفعلية</span>
                    <span style="{{ $tileValue }}">{{ number_format($spent, 0) }} <span style="font-size:12px;color:#94a3b8;">ج.م</span></span>
                    <span style="{{ $tileSub }}">مفيش مقايسة معتمدة للمقارنة</span>
                @endif
            </div>

            <div style="{{ $tile }}">
                <span style="{{ $tileLabel }}">رصيد العهدة</span>
                <span style="{{ $tileValue }}color:{{ (float) $project->client_balance >= 0 ? '#34d399' : '#f87171' }};">{{ number_format((float) $project->client_balance, 0) }} <span style="font-size:12px;color:#94a3b8;">ج.م</span></span>
                <span style="{{ $tileSub }}">مدفوع {{ number_format((float) $project->total_paid_by_client, 0) }} · أتعاب {{ number_format((float) $project->total_management_fees, 0) }}</span>
                @if (isset($custody) && $custody['need'] > 0)
                    @if ($custody['status'] === \App\Services\CustodyForecast::OK)
                        <span style="font-size:11px;font-weight:700;color:#34d399;">✔ تكفي الـ {{ $custody['days'] }} يوم الجايين ({{ number_format($custody['need'], 0) }})</span>
                    @else
                        <span style="font-size:11px;font-weight:800;color:{{ $custody['status'] === 'empty' ? '#f87171' : '#fbbf24' }};" title="{{ collect($custody['needs'])->map(fn ($v, $k) => $k.': '.number_format($v, 0))->join(' · ') }}">
                            ⚠ الـ {{ $custody['days'] }} يوم الجايين محتاجين {{ number_format($custody['need'], 0) }} · اطلب {{ number_format($custody['request'], 0) }}
                        </span>
                    @endif
                @endif
            </div>
        @endif
    </div>
</div>
