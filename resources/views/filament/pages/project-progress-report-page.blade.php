<x-filament-panels::page>
    @php
        $stats = $this->getProgressStats();
        $projects = $this->getProjects();
    @endphp

    <style>
        .report-container {
            direction: rtl;
            font-family: 'Cairo', 'Tajawal', sans-serif;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            background: #0f172a;
            border: 1px solid #1e293b;
            padding: 20px;
            border-radius: 16px;
        }

        .report-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: #f8fafc;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .report-subtitle {
            font-size: 0.8rem;
            color: #94a3b8;
            margin-top: 4px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 12px;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            border: none;
        }

        .btn-reset {
            background: #1e293b;
            color: #cbd5e1;
            border: 1px solid #334155;
        }
        .btn-reset:hover {
            background: #334155;
            color: #ffffff;
        }

        .btn-print {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: #0f172a;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.25);
        }
        .btn-print:hover {
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            transform: translateY(-1px);
        }

        .filter-panel {
            background: #0f172a;
            border: 1px solid #1e293b;
            border-radius: 16px;
            padding: 20px;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
        }

        @media (max-width: 1100px) {
            .kpi-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 640px) {
            .kpi-grid {
                grid-template-columns: 1fr;
            }
        }

        .kpi-card {
            background: linear-gradient(145deg, #131d33, #0b1120);
            border: 1px solid #223254;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s ease, border-color 0.2s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            border-color: #3b82f6;
        }

        .kpi-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .kpi-label {
            font-size: 0.82rem;
            font-weight: 600;
            color: #94a3b8;
        }

        .kpi-icon-badge {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }

        .kpi-value {
            font-size: 1.85rem;
            font-weight: 900;
            letter-spacing: -0.5px;
            line-height: 1.2;
            margin-bottom: 6px;
        }

        .kpi-unit {
            font-size: 0.8rem;
            font-weight: 500;
            opacity: 0.85;
            margin-right: 4px;
        }

        .kpi-hint {
            font-size: 0.75rem;
            color: #64748b;
        }

        .report-section {
            background: #0f172a;
            border: 1px solid #1e293b;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
        }

        .report-section-header {
            background: #1e293b;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #334155;
        }

        .section-title {
            font-size: 1rem;
            font-weight: 700;
            color: #f8fafc;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-count {
            background: #334155;
            color: #cbd5e1;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 8px;
        }

        .table-responsive {
            overflow-x: auto;
            width: 100%;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
            font-size: 0.82rem;
        }

        .report-table thead tr {
            background: rgba(15, 23, 42, 0.7);
            border-bottom: 1px solid #334155;
        }

        .report-table th {
            padding: 14px 16px;
            color: #94a3b8;
            font-weight: 600;
            white-space: nowrap;
        }

        .report-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #1e293b;
            color: #e2e8f0;
            white-space: nowrap;
        }

        .report-table tbody tr:hover {
            background: rgba(30, 41, 59, 0.5);
        }

        .progress-bar-bg {
            width: 100%;
            height: 10px;
            background: #1e293b;
            border-radius: 9999px;
            overflow: hidden;
            border: 1px solid #334155;
        }

        .progress-bar-fill {
            height: 100%;
            border-radius: 9999px;
            transition: width 0.5s ease;
        }

        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 700;
        }

        @media print {
            body { background: white !important; color: black !important; }
            .no-print, header, aside, .fi-topbar, .fi-sidebar { display: none !important; }
            .report-container { gap: 12px; }
            .report-header, .report-section, .kpi-card { background: white !important; border: 1px solid #ddd !important; box-shadow: none !important; color: black !important; }
            .kpi-label, .kpi-value, .report-title, .section-title, td, th { color: black !important; }
            .report-table { font-size: 10px !important; }
            .report-table th, .report-table td { padding: 6px 8px !important; border: 1px solid #ddd !important; }
        }
    </style>

    <div class="report-container">
        <!-- Header Bar -->
        <div class="report-header no-print">
            <div>
                <div class="report-title">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-amber-400" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18.375 2.25c-1.035 0-1.875.84-1.875 1.875v15.75c0 1.035.84 1.875 1.875 1.875h.75c1.035 0 1.875-.84 1.875-1.875V4.125c0-1.036-.84-1.875-1.875-1.875h-.75zM9.75 8.625c0-1.036.84-1.875 1.875-1.875h.75c1.036 0 1.875.84 1.875 1.875v11.25c0 1.035-.84 1.875-1.875 1.875h-.75a1.875 1.875 0 01-1.875-1.875V8.625zM3 13.125c0-1.036.84-1.875 1.875-1.875h.75c1.036 0 1.875.84 1.875 1.875v6.75c0 1.035-.84 1.875-1.875 1.875h-.75A1.875 1.875 0 013 19.875v-6.75z"/>
                    </svg>
                    <span>تقارير ومصفوفة نسب إنجاز المشاريع والمراحل</span>
                </div>
                <div class="report-subtitle">متابعة نسب إنجاز المشروعات وحالة الجداول الزمنية ومعدلات اعتماد البنود</div>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" wire:click="resetFilters" class="btn-action btn-reset">
                    <span>🔄 إعادة تعيين الفلاتر</span>
                </button>
                <button type="button" onclick="window.print()" class="btn-action btn-print">
                    <span>🖨️ طباعة تقرير الإنجاز</span>
                </button>
            </div>
        </div>

        <!-- Filter Box -->
        <div class="filter-panel no-print">
            <div style="font-size: 0.85rem; font-weight: 700; color: #fbbf24; margin-bottom: 12px;">
                🔍 فلاتر تصفية المشاريع:
            </div>
            {{ $this->form }}
        </div>

        <!-- 4 KPI Cards Grid -->
        <div class="kpi-grid">
            <!-- 1. Average Progress Circular Card -->
            @php
                $avgVal = (float) $stats['avg_progress'];
                $avgRingColor = match(true) {
                    $avgVal >= 100 => '#10b981',
                    $avgVal >= 50 => '#f59e0b',
                    $avgVal > 0 => '#3b82f6',
                    default => '#64748b'
                };
            @endphp
            <div class="kpi-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; gap: 16px;">
                <div>
                    <span class="kpi-label" style="display: block; margin-bottom: 6px;">متوسط نسبة الإنجاز</span>
                    <div style="font-size: 0.75rem; color: #94a3b8;">لكافة المشاريع الجارية</div>
                </div>
                <div style="position: relative; width: 66px; height: 66px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    <svg style="width: 66px; height: 66px; transform: rotate(-90deg);" viewBox="0 0 36 36">
                        <path style="stroke: rgba(255, 255, 255, 0.08); fill: none; stroke-width: 3.5;"
                              d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                        <path style="stroke: {{ $avgRingColor }}; fill: none; stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: {{ min(100, $avgVal) }}, 100; filter: drop-shadow(0 0 4px {{ $avgRingColor }}66); transition: stroke-dasharray 0.6s ease;"
                              d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                    </svg>
                    <div style="position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                        <span style="font-size: 13px; font-weight: 900; color: #ffffff; font-family: monospace;">{{ number_format($avgVal, 0) }}%</span>
                    </div>
                </div>
            </div>

            <!-- 2. Active Projects -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">مشاريع قيد التنفيذ</span>
                    <div class="kpi-icon-badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
                        🏗️
                    </div>
                </div>
                <div class="kpi-value" style="color: #fbbf24;">
                    {{ $stats['in_progress'] }}
                    <span class="kpi-unit">من {{ $stats['total_projects'] }}</span>
                </div>
                <div class="kpi-hint">المشاريع النشطة بمواقع العمل</div>
            </div>

            <!-- 3. Delayed Projects -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">مشاريع متأخرة عن التسليم</span>
                    <div class="kpi-icon-badge" style="background: {{ $stats['delayed'] > 0 ? 'rgba(244, 63, 94, 0.15)' : 'rgba(16, 185, 129, 0.15)' }}; color: {{ $stats['delayed'] > 0 ? '#fb7185' : '#34d399' }};">
                        ⏰
                    </div>
                </div>
                <div class="kpi-value" style="color: {{ $stats['delayed'] > 0 ? '#fb7185' : '#34d399' }};">
                    {{ $stats['delayed'] }}
                </div>
                <div class="kpi-hint" style="color: {{ $stats['delayed'] > 0 ? '#fb7185' : '#34d399' }}; font-weight: 600;">
                    {{ $stats['delayed'] > 0 ? '⚠️ تجاوزت تاريخ التسليم المتوقع' : '✓ كافة المشاريع ضمن الجدول الزمني' }}
                </div>
            </div>

            <!-- 4. Sub-phases Approved -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">البنود التنفيذية المعتمدة</span>
                    <div class="kpi-icon-badge" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
                        ✅
                    </div>
                </div>
                <div class="kpi-value" style="color: #34d399;">
                    {{ $stats['approved_sub_phases'] }}
                    <span class="kpi-unit">من {{ $stats['total_sub_phases'] }}</span>
                </div>
                <div class="kpi-hint">المراحل المكتملة: {{ $stats['completed_phases'] }} من {{ $stats['total_phases'] }}</div>
            </div>
        </div>

        <!-- Projects Progress Matrix Table -->
        <div class="report-section">
            <div class="report-section-header">
                <div class="section-title">
                    <span>📋 مصفوفة نسب إنجاز ومراحل المشاريع</span>
                </div>
                <span class="section-count">إجمالي المشاريع: {{ $projects->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>المشروع</th>
                            <th>العميل والمشرف</th>
                            <th>النوع والحالة</th>
                            <th style="min-width: 180px;">شريط ونسبة الإنجاز</th>
                            <th style="text-align: center;">المراحل المكتملة</th>
                            <th style="text-align: center;">البنود المعتمدة</th>
                            <th>التسليم المتوقع</th>
                            <th>الموقف الزمني</th>
                            <th style="text-align: center;" class="no-print">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($projects as $proj)
                            @php
                                $totalPhasesCount = $proj->phases->count();
                                $completedPhasesCount = $proj->phases->where('progress_percentage', '>=', 100)->count();

                                $allSubPhases = $proj->phases->flatMap->subPhases;
                                $totalSubsCount = $allSubPhases->count();
                                $approvedSubsCount = $allSubPhases->where('status', 'approved')->count();

                                $isDelayed = $proj->expected_end_date && $proj->expected_end_date->isPast() && $proj->status !== 'completed';
                                $isNearDeadline = $proj->expected_end_date && !$isDelayed && $proj->expected_end_date->diffInDays(now()) <= 15 && $proj->status !== 'completed';

                                $progressVal = (float) $proj->progress_percentage;
                                $fillBg = match (true) {
                                    $progressVal >= 100 => '#10b981',
                                    $progressVal >= 60 => '#f59e0b',
                                    default => '#3b82f6',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div style="font-weight: 700; color: #ffffff; font-size: 0.9rem;">{{ $proj->name }}</div>
                                    <div style="color: #fbbf24; font-family: monospace; font-size: 0.75rem; margin-top: 2px;">{{ $proj->project_code }}</div>
                                </td>
                                <td>
                                    <div style="color: #f1f5f9; font-weight: 600;">{{ $proj->client?->name ?: '—' }}</div>
                                    <div style="color: #94a3b8; font-size: 0.75rem; margin-top: 2px;">
                                        👤 {{ $proj->projectManager?->name ?: 'بدون مشرف' }}
                                    </div>
                                </td>
                                <td>
                                    <div style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="background: #1e293b; color: #cbd5e1; padding: 2px 8px; border-radius: 6px; font-size: 0.7rem; border: 1px solid #334155; width: fit-content;">
                                            {{ match($proj->project_type) {
                                                'finishing' => 'تشطيب وديكور',
                                                'construction' => 'بناء ومقاولات',
                                                'renovation' => 'ترميم وتجديد',
                                                'commercial' => 'تجاري وإداري',
                                                default => $proj->project_type
                                            } }}
                                        </span>
                                        <span class="badge-status" style="width: fit-content; {{ match($proj->status) {
                                            'in_progress' => 'background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.4);',
                                            'completed' => 'background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4);',
                                            'planned' => 'background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4);',
                                            'on_hold' => 'background: rgba(244, 63, 94, 0.15); color: #fb7185; border: 1px solid rgba(244, 63, 94, 0.4);',
                                            default => 'background: #1e293b; color: #94a3b8;'
                                        } }}">
                                            {{ match($proj->status) {
                                                'in_progress' => 'قيد التنفيذ',
                                                'completed' => 'مكتمل ومسلم',
                                                'planned' => 'مخطط',
                                                'on_hold' => 'معلق',
                                                default => $proj->status
                                            } }}
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; justify-content: center;">
                                        <div style="position: relative; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center;">
                                            <svg style="width: 48px; height: 48px; transform: rotate(-90deg);" viewBox="0 0 36 36">
                                                <path style="stroke: rgba(255, 255, 255, 0.08); fill: none; stroke-width: 3.5;"
                                                      d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                                                <path style="stroke: {{ $fillBg }}; fill: none; stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: {{ min(100, $progressVal) }}, 100; filter: drop-shadow(0 0 3px {{ $fillBg }}66); transition: stroke-dasharray 0.6s ease;"
                                                      d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                                            </svg>
                                            <div style="position: absolute; display: flex; align-items: center; justify-content: center;">
                                                <span style="font-size: 11px; font-weight: 900; color: #ffffff; font-family: monospace;">{{ number_format($progressVal, 0) }}%</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-weight: 700; font-size: 0.9rem; color: {{ $completedPhasesCount == $totalPhasesCount && $totalPhasesCount > 0 ? '#34d399' : '#e2e8f0' }};">
                                    {{ $completedPhasesCount }} / {{ $totalPhasesCount }}
                                </td>
                                <td style="text-align: center; font-family: monospace; font-weight: 700; font-size: 0.9rem; color: {{ $approvedSubsCount == $totalSubsCount && $totalSubsCount > 0 ? '#34d399' : '#e2e8f0' }};">
                                    {{ $approvedSubsCount }} / {{ $totalSubsCount }}
                                </td>
                                <td style="font-family: monospace; color: #cbd5e1;">
                                    {{ $proj->expected_end_date?->format('Y-m-d') ?: 'غير محدد' }}
                                </td>
                                <td>
                                    @if ($proj->status === 'completed')
                                        <span class="badge-status" style="background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4);">
                                            ✓ تم التسليم
                                        </span>
                                    @elseif ($isDelayed)
                                        <span class="badge-status" style="background: rgba(244, 63, 94, 0.15); color: #fb7185; border: 1px solid rgba(244, 63, 94, 0.4);">
                                            ⚠️ متأخر
                                        </span>
                                    @elseif ($isNearDeadline)
                                        <span class="badge-status" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.4);">
                                            ⏳ اقتراب التسليم
                                        </span>
                                    @else
                                        <span class="badge-status" style="background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4);">
                                            🟢 في الموعد
                                        </span>
                                    @endif
                                </td>
                                <td style="text-align: center;" class="no-print">
                                    <a href="{{ route('filament.admin.resources.projects.view', ['record' => $proj->id]) }}" style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; border-radius: 8px; background: rgba(245, 158, 11, 0.12); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); font-size: 0.75rem; font-weight: 700; text-decoration: none; transition: all 0.2s ease;">
                                        <span>استعراض المراحل</span>
                                        <span>←</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" style="text-align: center; color: #64748b; padding: 30px;">لا توجد مشاريع مطابقة للفلاتر المحددة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
