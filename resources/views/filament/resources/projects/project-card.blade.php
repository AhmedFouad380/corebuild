@php
    $item = is_callable($getRecord ?? null) ? $getRecord() : ($record ?? null);
    if ($item instanceof \Closure) {
        $item = $item();
    }

    $pricingModel = $item?->contract?->pricing_model ?? 'cost_plus_percent';
    $feePercent = $item?->management_fee_percentage ?? $item?->contract?->management_fee_percentage ?? 15;
    $progress = (float) ($item?->progress_percentage ?? 0);
    $type = $item?->project_type ?? 'finishing';

    // Theme colors based on project type
    $theme = match($type) {
        'finishing' => [
            'name' => 'تشطيب وديكور',
            'gradient' => 'linear-gradient(135deg, #ec4899 0%, #f43f5e 100%)',
            'bg_light' => 'rgba(244, 63, 94, 0.12)',
            'border' => 'rgba(244, 63, 94, 0.3)',
            'text' => '#fb7185',
            'icon' => '🎨',
        ],
        'construction' => [
            'name' => 'بناء وإنشاءات',
            'gradient' => 'linear-gradient(135deg, #3b82f6 0%, #06b6d4 100%)',
            'bg_light' => 'rgba(59, 130, 246, 0.12)',
            'border' => 'rgba(59, 130, 246, 0.3)',
            'text' => '#60a5fa',
            'icon' => '🏗️',
        ],
        'renovation' => [
            'name' => 'ترميم وتجديد',
            'gradient' => 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)',
            'bg_light' => 'rgba(245, 158, 11, 0.12)',
            'border' => 'rgba(245, 158, 11, 0.3)',
            'text' => '#fbbf24',
            'icon' => '🔨',
        ],
        default => [
            'name' => 'تجاري وإداري',
            'gradient' => 'linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%)',
            'bg_light' => 'rgba(139, 92, 246, 0.12)',
            'border' => 'rgba(139, 92, 246, 0.3)',
            'text' => '#a78bfa',
            'icon' => '🏢',
        ]
    };
@endphp

@if($item)
<div style="background: rgba(30, 41, 59, 0.85); backdrop-filter: blur(14px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 24px; padding: 24px; position: relative; overflow: hidden; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 12px 30px -5px rgba(0, 0, 0, 0.4); width: 100%;"
     class="hover:border-amber-500/40 hover:-translate-y-1 transition-all duration-300 flex flex-col justify-between h-full group text-slate-100">

    <!-- Top Glow Accent Line -->
    <div style="position: absolute; top: 0; left: 0; right: 0; height: 4px; background: {{ $theme['gradient'] }}; box-shadow: 0 2px 8px {{ $theme['text'] }}55;"></div>

    <div>
        <!-- Header: Icon & Badges -->
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px;">
            <!-- Icon Box -->
            <div style="display: flex; align-items: center; gap: 14px;">
                <div style="width: 52px; height: 52px; border-radius: 16px; background: {{ $theme['gradient'] }}; display: flex; align-items: center; justify-content: center; font-size: 24px; box-shadow: 0 8px 16px rgba(0,0,0,0.25); border: 1.5px solid rgba(255,255,255,0.15);">
                    {{ $theme['icon'] }}
                </div>
                <div>
                    <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: {{ $theme['text'] }}; background: {{ $theme['bg_light'] }}; border: 1px solid {{ $theme['border'] }}; padding: 3px 10px; border-radius: 6px; display: inline-block;">
                        {{ $theme['name'] }}
                    </span>
                    <div style="font-size: 11px; color: #94a3b8; margin-top: 4px; font-weight: 600;">
                        كود: <span style="font-weight: 800; color: #cbd5e1;">{{ $item->project_code }}</span>
                    </div>
                </div>
            </div>

            <!-- Status & Contract Pill Stack -->
            <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 6px;">
                @if($item->isScheduleDelayed())
                    <span style="font-size: 12px; font-weight: 800; padding: 4px 12px; border-radius: 9999px; background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.4); display: inline-flex; align-items: center; gap: 6px; animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;">
                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #ef4444;"></span>
                        🔴 متأخر ({{ $item->delayed_sub_phases_count }} بنود متأخرة)
                    </span>
                @elseif($item->status === 'completed' || $progress >= 100)
                    <span style="font-size: 12px; font-weight: 800; padding: 4px 12px; border-radius: 9999px; background: rgba(16, 185, 129, 0.18); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.35); display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #34d399;"></span>
                        مكتملة Completed
                    </span>
                @elseif($item->status === 'in_progress' || $progress > 0)
                    <span style="font-size: 12px; font-weight: 800; padding: 4px 12px; border-radius: 9999px; background: rgba(59, 130, 246, 0.18); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.35); display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #60a5fa;"></span>
                        قيد التنفيذ In Progress
                    </span>
                @else
                    <span style="font-size: 12px; font-weight: 800; padding: 4px 12px; border-radius: 9999px; background: rgba(148, 163, 184, 0.18); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.35); display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #94a3b8;"></span>
                        قادمة Upcoming
                    </span>
                @endif

                @if(auth()->user()?->canSeeProjectFinancials())
                <span style="font-size: 11px; font-weight: 800; padding: 3px 10px; border-radius: 8px; background: rgba(245, 158, 11, 0.12); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.28);">
                    @if($pricingModel === 'cost_plus_percent')
                        نسبة إشراف {{ number_format($feePercent, 0) }}%
                    @else
                        سعر مقطوع
                    @endif
                </span>
                @endif
            </div>
        </div>

        <!-- Project Name & Client -->
        <div style="margin-bottom: 18px;">
            <h3 style="font-size: 19px; font-weight: 900; color: #ffffff; line-height: 1.4; margin-bottom: 6px;" class="group-hover:text-amber-400 transition-colors">
                {{ $item->name }}
            </h3>
            <div style="font-size: 13px; color: #94a3b8; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span>👤 العميل: <strong style="color: #f1f5f9;">{{ $item->client?->name }}</strong></span>
                <span>•</span>
                <span>📍 <strong style="color: #cbd5e1;">{{ $item->location_address ?: 'الموقع محدد بالعقد' }}</strong></span>
                @if($item->latitude && $item->longitude)
                    <a href="https://www.google.com/maps?q={{ $item->latitude }},{{ $item->longitude }}" target="_blank" style="color: #60a5fa; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; text-decoration: none; padding: 2px 8px; border-radius: 6px; background: rgba(59, 130, 246, 0.15); border: 1px solid rgba(59, 130, 246, 0.3);">
                        <span>🗺️ الموقع على الخريطة</span>
                    </a>
                @endif
            </div>
        </div>

        <!-- Circular Progress Ring & Dates Section -->
        <div style="margin-bottom: 20px; background: rgba(15, 23, 42, 0.5); border: 1px solid rgba(255, 255, 255, 0.06); padding: 14px 18px; border-radius: 18px; display: flex; align-items: center; justify-content: space-between; gap: 16px;">
            <div style="flex: 1;">
                <div style="font-size: 11px; font-weight: 800; color: #94a3b8; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;">الجدول الزمني للإنجاز</div>
                <div style="display: flex; flex-direction: column; gap: 4px; font-size: 11px;">
                    <div style="display: flex; align-items: center; gap: 6px; color: #cbd5e1;">
                        <span style="color: #64748b;">📅 البدء:</span>
                        <strong>{{ $item->start_date ? \Carbon\Carbon::parse($item->start_date)->format('d M Y') : 'غير محدد' }}</strong>
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px; color: #cbd5e1;">
                        <span style="color: #64748b;">🏁 التسليم:</span>
                        <strong style="color: #fbbf24;">{{ $item->expected_end_date ? \Carbon\Carbon::parse($item->expected_end_date)->format('d M Y') : 'غير محدد' }}</strong>
                    </div>
                </div>
            </div>

            <!-- Circular Progress Ring (hidden from workers, see User::canSeeProjectProgress) -->
            @if(auth()->user()?->canSeeProjectProgress())
            @php
                $ringColor = match(true) {
                    $progress >= 100 => '#10b981',
                    $progress >= 50 => '#f59e0b',
                    $progress > 0 => '#3b82f6',
                    default => '#64748b'
                };
            @endphp
            <div style="position: relative; width: 66px; height: 66px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <svg style="width: 66px; height: 66px; transform: rotate(-90deg);" viewBox="0 0 36 36">
                    <path style="stroke: rgba(255, 255, 255, 0.08); fill: none; stroke-width: 3.5;"
                          d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                    <path style="stroke: {{ $ringColor }}; fill: none; stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: {{ min(100, $progress) }}, 100; filter: drop-shadow(0 0 4px {{ $ringColor }}66); transition: stroke-dasharray 0.6s ease;"
                          d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                </svg>
                <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                    <span style="font-size: 13px; font-weight: 900; color: #ffffff; font-family: monospace;">{{ number_format($progress, 0) }}%</span>
                    <span style="font-size: 8px; color: #94a3b8; font-weight: 700; margin-top: -2px;">إنجاز</span>
                </div>
            </div>
            @endif
        </div>

        <!-- Financial Mini Stats (view_project_financials only) -->
        @if(auth()->user()?->canSeeProjectFinancials())
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 20px;">
            <div style="background: rgba(15, 23, 42, 0.5); padding: 10px 12px; border-radius: 14px; border: 1px solid rgba(255,255,255,0.05); text-align: center;">
                <div style="font-size: 10px; color: #94a3b8; font-weight: 700;">المصروفات</div>
                <div style="font-size: 13px; font-weight: 900; color: #ffffff; margin-top: 2px;">{{ number_format($item->total_expenses_amount, 0) }} ج.م</div>
            </div>
            <div style="background: rgba(15, 23, 42, 0.5); padding: 10px 12px; border-radius: 14px; border: 1px solid rgba(255,255,255,0.05); text-align: center;">
                <div style="font-size: 10px; color: #fbbf24; font-weight: 700;">أتعاب الإشراف</div>
                <div style="font-size: 13px; font-weight: 900; color: #fbbf24; margin-top: 2px;">{{ number_format($item->total_management_fees, 0) }} ج.م</div>
            </div>
            <div style="background: rgba(15, 23, 42, 0.5); padding: 10px 12px; border-radius: 14px; border: 1px solid rgba(255,255,255,0.05); text-align: center;">
                <div style="font-size: 10px; color: {{ $item->client_balance >= 0 ? '#34d399' : '#f87171' }}; font-weight: 700;">رصيد العهدة</div>
                <div style="font-size: 13px; font-weight: 900; color: {{ $item->client_balance >= 0 ? '#34d399' : '#f87171' }}; margin-top: 2px;">{{ number_format($item->client_balance, 0) }} ج.م</div>
            </div>
        </div>
        @endif
    </div>

    <!-- Footer: Team & Prominent Large Action Button -->
    <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 18px; border-top: 1px solid rgba(255, 255, 255, 0.08); margin-top: auto;">
        <!-- Team Stack -->
        <div style="display: flex; align-items: center; gap: 10px;">
            <div style="display: flex; align-items: center;">
                @if($item->projectManager)
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #f59e0b; color: #fff; font-size: 12px; font-weight: 900; display: flex; align-items: center; justify-content: center; border: 2px solid #1e293b; margin-left: -8px; box-shadow: 0 4px 8px rgba(0,0,0,0.3);" title="مدير المشروع: {{ $item->projectManager->name }}">
                        {{ mb_substr($item->projectManager->name, 0, 1) }}
                    </div>
                @endif
                @php
                    $supervisors = $item->phases->pluck('supervisor')->filter()->unique('id');
                @endphp
                @foreach($supervisors->take(3) as $sup)
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #3b82f6; color: #fff; font-size: 12px; font-weight: 900; display: flex; align-items: center; justify-content: center; border: 2px solid #1e293b; margin-left: -8px; box-shadow: 0 4px 8px rgba(0,0,0,0.3);" title="مشرف: {{ $sup->name }}">
                        {{ mb_substr($sup->name, 0, 1) }}
                    </div>
                @endforeach
            </div>
            <span style="font-size: 12px; color: #94a3b8; font-weight: 700;">
                {{ $item->phases->count() }} مراحل
            </span>
        </div>

        <!-- Prominent Large Action Button (زر كبير وبارز وأنيق يوجه لصفحة الاستعراض) -->
        <a href="{{ route('filament.admin.resources.projects.view', $item) }}"
           style="background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%); color: #ffffff; font-size: 15px; font-weight: 900; padding: 12px 28px; border-radius: 16px; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 10px; box-shadow: 0 8px 24px -4px rgba(245, 158, 11, 0.5); border: 1.5px solid rgba(255,255,255,0.25); cursor: pointer;"
           class="hover:opacity-95 hover:scale-105 active:scale-95 transition-all duration-200">
            <span>استعراض المراحل</span>
            <span style="font-size: 18px; line-height: 1;">←</span>
        </a>
    </div>
</div>
@endif
