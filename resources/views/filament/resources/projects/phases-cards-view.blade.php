<div style="display: flex; flex-direction: column; gap: 24px; width: 100%; margin-bottom: 24px;">

    <!-- Top Project Overview Banner -->
    <div style="background: rgba(30, 41, 59, 0.9); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 28px; padding: 28px 32px; position: relative; overflow: hidden; box-shadow: 0 15px 35px -5px rgba(0, 0, 0, 0.45);">
        <!-- Top Accent Line -->
        <div style="position: absolute; top: 0; left: 0; right: 0; height: 5px; background: linear-gradient(90deg, #f59e0b, #ec4899, #3b82f6); box-shadow: 0 2px 10px rgba(245, 158, 11, 0.5);"></div>

        <div style="display: flex; flex-direction: row; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                    <span style="font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #fbbf24; background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3); padding: 4px 12px; border-radius: 8px;">
                        مخطط ومراحل المشروع التنفيذي
                    </span>
                    @if(auth()->user()?->canSeeProjectFinancials())
                    <span style="font-size: 12px; font-weight: 800; color: #38bdf8; background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.25); padding: 4px 12px; border-radius: 8px;">
                        {{ $project->contract?->pricing_model === 'cost_plus_percent' ? 'عقد نسبة إشراف ' . number_format($project->management_fee_percentage, 0) . '%' : 'عقد سعر مقطوع' }}
                    </span>
                    @endif
                </div>
                
                <h2 style="font-size: 24px; font-weight: 900; color: #ffffff; margin: 0 0 6px 0; line-height: 1.3;">
                    {{ $project->name }}
                </h2>
                
                <div style="font-size: 13px; color: #94a3b8; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <span>كود: <strong style="color: #f1f5f9;">{{ $project->project_code }}</strong></span>
                    <span>•</span>
                    <span>👤 العميل: <strong style="color: #f1f5f9;">{{ $project->client?->name }}</strong></span>
                    <span>•</span>
                    <span>📍 <strong style="color: #cbd5e1;">{{ $project->location_address ?: 'الموقع محدد بالعقد' }}</strong></span>
                </div>
            </div>

            <!-- Big Circular Progress Box (hidden from workers, see User::canSeeProjectProgress) -->
            @if(auth()->user()?->canSeeProjectProgress())
            @php
                $overallProg = (float) $project->progress_percentage;
                $overallRingColor = match(true) {
                    $overallProg >= 100 => '#10b981',
                    $overallProg >= 50 => '#f59e0b',
                    $overallProg > 0 => '#3b82f6',
                    default => '#64748b'
                };
            @endphp
            <div style="background: rgba(15, 23, 42, 0.7); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 20px; padding: 14px 24px; display: flex; align-items: center; gap: 18px; box-shadow: 0 8px 20px rgba(0,0,0,0.3);">
                <div>
                    <div style="font-size: 12px; font-weight: 700; color: #94a3b8; margin-bottom: 2px;">نسبة الإنجاز الكلية</div>
                    <div style="font-size: 11px; color: #64748b;">مجموع أوزان المراحل</div>
                </div>
                <div style="position: relative; width: 68px; height: 68px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    <svg style="width: 68px; height: 68px; transform: rotate(-90deg);" viewBox="0 0 36 36">
                        <path style="stroke: rgba(255, 255, 255, 0.08); fill: none; stroke-width: 3.5;"
                              d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                        <path style="stroke: {{ $overallRingColor }}; fill: none; stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: {{ min(100, $overallProg) }}, 100; filter: drop-shadow(0 0 4px {{ $overallRingColor }}66); transition: stroke-dasharray 0.6s ease;"
                              d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                    </svg>
                    <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                        <span style="font-size: 14px; font-weight: 900; color: #ffffff; font-family: monospace;">{{ number_format($overallProg, 0) }}%</span>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Phases Cards Grid (مشروعين أو مرحلتين جنب بعض بتصميم مطابق) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px; width: 100%;">
        @forelse($project->phases as $index => $phase)
            @php
                $isCompleted = ($phase->progress_percentage >= 100 || $phase->status === 'completed');
                $inProgress = ($phase->progress_percentage > 0 || $phase->status === 'in_progress');
                $phaseGradient = $isCompleted ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : ($inProgress ? 'linear-gradient(135deg, #3b82f6 0%, #0284c7 100%)' : 'linear-gradient(135deg, #64748b 0%, #475569 100%)');
                $phaseGlow = $isCompleted ? '#10b981' : ($inProgress ? '#3b82f6' : '#64748b');
            @endphp

            <div style="background: rgba(30, 41, 59, 0.85); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 28px; padding: 28px 30px; position: relative; overflow: hidden; transition: all 0.3s ease; box-shadow: 0 15px 35px -5px rgba(0, 0, 0, 0.45);"
                 class="hover:border-amber-500/50 hover:-translate-y-1 transition-all duration-300 flex flex-col justify-between h-full group text-slate-100">

                <!-- Top Accent Line -->
                <div style="position: absolute; top: 0; left: 0; right: 0; height: 5px; background: {{ $phaseGradient }}; box-shadow: 0 2px 10px {{ $phaseGlow }}66;"></div>

                <div>
                    <!-- Top Row: Phase Icon & Status Badge -->
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
                        <!-- Phase Number Icon -->
                        <div style="display: flex; align-items: center; gap: 14px;">
                            <div style="width: 54px; height: 54px; border-radius: 18px; background: {{ $phaseGradient }}; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 900; color: #ffffff; box-shadow: 0 8px 16px rgba(0,0,0,0.3); border: 2px solid rgba(255,255,255,0.15);">
                                0{{ $index + 1 }}
                            </div>
                            <div>
                                <span style="font-size: 12px; font-weight: 800; color: #fbbf24; background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3); padding: 3px 10px; border-radius: 8px;">
                                    الوزن: {{ number_format($phase->weight, 0) }}% من المشروع
                                </span>
                            </div>
                        </div>

                        <!-- Status Pill Badge -->
                        <div>
                            @if($isCompleted)
                                <span style="font-size: 13px; font-weight: 800; padding: 5px 14px; border-radius: 9999px; background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4); display: inline-flex; align-items: center; gap: 6px;">
                                    <span style="width: 7px; height: 7px; border-radius: 50%; background: #34d399; box-shadow: 0 0 8px #34d399;"></span>
                                    مكتملة Completed
                                </span>
                            @elseif($inProgress)
                                <span style="font-size: 13px; font-weight: 800; padding: 5px 14px; border-radius: 9999px; background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4); display: inline-flex; align-items: center; gap: 6px;">
                                    <span style="width: 7px; height: 7px; border-radius: 50%; background: #60a5fa; box-shadow: 0 0 8px #60a5fa;"></span>
                                    قيد التنفيذ In Progress
                                </span>
                            @else
                                <span style="font-size: 13px; font-weight: 800; padding: 5px 14px; border-radius: 9999px; background: rgba(148, 163, 184, 0.2); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.4); display: inline-flex; align-items: center; gap: 6px;">
                                    <span style="width: 7px; height: 7px; border-radius: 50%; background: #94a3b8;"></span>
                                    قادمة Upcoming
                                </span>
                            @endif
                        </div>
                    </div>

                    <!-- Phase Title & Description -->
                    <div style="margin-bottom: 20px;">
                        <h3 style="font-size: 19px; font-weight: 900; color: #ffffff; line-height: 1.4; margin-bottom: 6px;">
                            {{ $phase->name }}
                        </h3>
                        @if($phase->description)
                            <p style="font-size: 13px; color: #94a3b8; margin: 0; line-height: 1.5;">{{ $phase->description }}</p>
                        @endif
                    </div>

                    <!-- Circular Progress & Phase Status Box (hidden from workers) -->
                    @if(auth()->user()?->canSeeProjectProgress())
                    @php
                        $phaseProg = (float) $phase->progress_percentage;
                        $phaseRingColor = $isCompleted ? '#10b981' : ($inProgress ? '#3b82f6' : '#64748b');
                    @endphp
                    <div style="background: rgba(15, 23, 42, 0.6); border: 1px solid rgba(255, 255, 255, 0.06); padding: 14px 18px; border-radius: 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 14px;">
                        <div>
                            <div style="font-size: 13px; font-weight: 800; color: #f8fafc; margin-bottom: 2px;">نسبة إنجاز المرحلة</div>
                            <div style="font-size: 11px; color: #94a3b8;">من إجمالي بنود المرحلة</div>
                        </div>
                        <div style="position: relative; width: 62px; height: 62px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg style="width: 62px; height: 62px; transform: rotate(-90deg);" viewBox="0 0 36 36">
                                <path style="stroke: rgba(255, 255, 255, 0.08); fill: none; stroke-width: 3.5;"
                                      d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                                <path style="stroke: {{ $phaseRingColor }}; fill: none; stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: {{ min(100, $phaseProg) }}, 100; filter: drop-shadow(0 0 4px {{ $phaseRingColor }}66); transition: stroke-dasharray 0.6s ease;"
                                      d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                            </svg>
                            <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                <span style="font-size: 13px; font-weight: 900; color: #ffffff; font-family: monospace;">{{ number_format($phaseProg, 0) }}%</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Sub-Phases Checklist Cards -->
                    <div style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 20px;">
                        <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px; margin-bottom: 2px;">
                            البنود والمراحل الداخلية ({{ $phase->subPhases->count() }}):
                        </div>

                        @foreach($phase->subPhases as $sub)
                            @php
                                $subDone = ($sub->status === 'approved' || $sub->is_completed);
                                $subPending = ($sub->status === 'submitted');
                                $sched = $sub->getScheduleStatus();
                                $isSubDelayed = ($sched['code'] === 'delayed');
                            @endphp
                            <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border-radius: 14px; font-size: 13px; font-weight: 700; transition: all 0.2s ease;
                                background: {{ $subDone ? 'rgba(16, 185, 129, 0.1)' : ($isSubDelayed ? 'rgba(239, 68, 68, 0.12)' : ($subPending ? 'rgba(245, 158, 11, 0.1)' : 'rgba(15, 23, 42, 0.5)')) }};
                                border: 1px solid {{ $subDone ? 'rgba(16, 185, 129, 0.3)' : ($isSubDelayed ? 'rgba(239, 68, 68, 0.4)' : ($subPending ? 'rgba(245, 158, 11, 0.3)' : 'rgba(255, 255, 255, 0.05)')) }};
                                color: {{ $subDone ? '#34d399' : ($isSubDelayed ? '#f87171' : ($subPending ? '#fbbf24' : '#cbd5e1')) }};">

                                <div style="display: flex; align-items: center; gap: 10px; flex: 1; min-width: 0;">
                                    @if($subDone)
                                        <div style="width: 22px; height: 22px; border-radius: 50%; background: #10b981; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; flex-shrink: 0;">✓</div>
                                    @elseif($isSubDelayed)
                                        <div style="width: 22px; height: 22px; border-radius: 50%; background: #ef4444; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 900; flex-shrink: 0;">⚠️</div>
                                    @elseif($subPending)
                                        <div style="width: 22px; height: 22px; border-radius: 50%; background: #f59e0b; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 900; flex-shrink: 0;">⏳</div>
                                    @elseif($sub->status === 'in_progress')
                                        <div style="width: 22px; height: 22px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 900; flex-shrink: 0;">🔨</div>
                                    @else
                                        <div style="width: 22px; height: 22px; border-radius: 50%; background: rgba(255,255,255,0.1); color: #94a3b8; display: flex; align-items: center; justify-content: center; font-size: 10px; flex-shrink: 0;">⚪</div>
                                    @endif

                                    <div style="display: flex; flex-direction: column; gap: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $sub->name }}</span>
                                        @if($sub->start_date && $sub->expected_end_date)
                                            <span style="font-size: 10px; color: #94a3b8; font-weight: 500;">
                                                📅 {{ $sub->start_date->format('d M') }} → {{ $sub->expected_end_date->format('d M') }} ({{ $sub->duration_days }} أيام)
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                    <span style="font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px; {{ match($sched['color']) {
                                        'danger' => 'background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.4);',
                                        'warning' => 'background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.4);',
                                        'success' => 'background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4);',
                                        'info' => 'background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4);',
                                        default => 'background: rgba(255, 255, 255, 0.05); color: #94a3b8; border: 1px solid rgba(255, 255, 255, 0.1);'
                                    } }}">
                                        {{ $sched['label'] }}
                                    </span>
                                    <span style="font-size: 12px; font-weight: 800; color: #fbbf24; background: rgba(0,0,0,0.3); padding: 2px 8px; border-radius: 6px;">
                                        {{ number_format($sub->weight, 0) }}%
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Footer: Supervisor Info & Progress Summary -->
                <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 18px; border-top: 1px solid rgba(255, 255, 255, 0.08); margin-top: auto;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 50%; background: #3b82f6; color: #fff; font-size: 13px; font-weight: 900; display: flex; align-items: center; justify-content: center; border: 2px solid #1e293b; box-shadow: 0 4px 8px rgba(0,0,0,0.3);">
                            {{ mb_substr($phase->supervisor?->name ?? 'م', 0, 1) }}
                        </div>
                        <div>
                            <div style="font-size: 10px; color: #64748b; font-weight: 700;">المشرف المسؤول</div>
                            <div style="font-size: 12px; font-weight: 800; color: #f1f5f9;">{{ $phase->supervisor?->name ?? 'غير معين' }}</div>
                        </div>
                    </div>

                    <span style="font-size: 12px; font-weight: 800; color: #94a3b8; background: rgba(15, 23, 42, 0.6); padding: 6px 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.05);">
                        {{ $phase->subPhases->where('status', 'approved')->count() }} من {{ $phase->subPhases->count() }} بند مكتمل
                    </span>
                </div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; padding: 48px; text-align: center; background: rgba(30, 41, 59, 0.5); border-radius: 28px; border: 2px dashed rgba(255, 255, 255, 0.1);">
                <p style="color: #94a3b8; font-weight: 600; font-size: 16px; margin: 0;">لم يتم إنشاء أو استنساخ مراحل لهذا المشروع بعد.</p>
            </div>
        @endforelse
    </div>
</div>
