<x-filament-panels::page>
    @php
        $stats = $this->getSummaryStats();
        $expenses = $this->getExpensesQuery()->get();
        $payments = $this->getPaymentsQuery()->get();
        $projectsSummary = $this->getProjectsSummary();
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
            font-size: 1.65rem;
            font-weight: 900;
            letter-spacing: -0.5px;
            line-height: 1.2;
            margin-bottom: 6px;
            font-family: inherit;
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
            /* Print every row, not only what fits in the scroll box. */
            .table-responsive { max-height: none !important; overflow: visible !important; }
            .report-table thead th { position: static !important; }
            .fi-page-sub-navigation-sidebar-ctn, .fi-header { display: none !important; }
            .kpi-grid { grid-template-columns: repeat(4, 1fr) !important; }
        }
    </style>

    <div class="report-container">
        <!-- Header Bar -->
        <div class="report-header no-print">
            <div>
                <div class="report-title">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-amber-400" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-1.5V4.5a3 3 0 00-3-3h-9a3 3 0 00-3 3v6H1.5a3 3 0 00-3 3V18a3 3 0 003 3h18zM6 4.5a1.5 1.5 0 011.5-1.5h9A1.5 1.5 0 0118 4.5V10.5H6V4.5zM3 13.5h18a1.5 1.5 0 011.5 1.5V18a1.5 1.5 0 01-1.5 1.5H3A1.5 1.5 0 011.5 18v-3a1.5 1.5 0 011.5-1.5z"/>
                    </svg>
                    <span>كشف الحساب والتقرير المالي للمشاريع</span>
                </div>
                <div class="report-subtitle">تصفية واستخراج كشوف الحسابات والمصروفات وأتعاب الإشراف والعهد المسددة</div>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" wire:click="resetFilters" class="btn-action btn-reset">
                    <span>🔄 إعادة تعيين الفلاتر</span>
                </button>
                <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" class="btn-action btn-reset">
                    <span>📊 تصدير Excel</span>
                </button>
                <button type="button" onclick="window.print()" class="btn-action btn-print">
                    <span>🖨️ طباعة / PDF</span>
                </button>
            </div>
        </div>

        <!-- Filter Box -->
        <div class="filter-panel no-print">
            <div style="font-size: 0.85rem; font-weight: 700; color: #fbbf24; margin-bottom: 12px;">
                🔍 فلاتر البحث والتقارير المخصصة:
            </div>
            {{ $this->form }}
        </div>

        <!-- 4 KPI Cards Grid -->
        <div class="kpi-grid">
            <!-- 1. Total Expenses -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">إجمالي المصروفات بالفواتير</span>
                    <div class="kpi-icon-badge" style="background: rgba(244, 63, 94, 0.15); color: #fb7185;">
                        💳
                    </div>
                </div>
                <div class="kpi-value" style="color: #fb7185;">
                    {{ number_format($stats['total_expenses'], 2) }}
                    <span class="kpi-unit">ج.م</span>
                </div>
                <div class="kpi-hint">تكلفة مشتريات ومصنعيات معتمدة</div>
            </div>

            <!-- 2. Management Fees -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">إيرادات الشركة</span>
                    <div class="kpi-icon-badge" style="background: rgba(245, 158, 11, 0.15); color: #f59e0b;">
                        📈
                    </div>
                </div>
                <div class="kpi-value" style="color: #fbbf24;">
                    {{ number_format($stats['revenue'], 2) }}
                    <span class="kpi-unit">ج.م</span>
                </div>
                <div class="kpi-hint">إشراف {{ number_format($stats['total_fees'], 2) }} + رسوم تصميم {{ number_format($stats['design_fees'], 2) }}</div>
            </div>

            <!-- 3. Client Advances -->
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">إجمالي عهد العملاء المسددة</span>
                    <div class="kpi-icon-badge" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
                        💰
                    </div>
                </div>
                <div class="kpi-value" style="color: #34d399;">
                    {{ number_format($stats['total_paid'], 2) }}
                    <span class="kpi-unit">ج.م</span>
                </div>
                <div class="kpi-hint">الدفعات والتحويلات المستلمة فعلياً</div>
            </div>

            <!-- 4. Net Balance -->
            @php($nb = $stats['net_balance'])
            <div class="kpi-card">
                <div class="kpi-top">
                    <span class="kpi-label">صافي الموقف المالي (رصيد العهدة)</span>
                    <div class="kpi-icon-badge" style="background: {{ ($nb ?? 0) >= 0 ? 'rgba(16, 185, 129, 0.15)' : 'rgba(244, 63, 94, 0.15)' }}; color: {{ ($nb ?? 0) >= 0 ? '#34d399' : '#fb7185' }};">
                        ⚖️
                    </div>
                </div>
                @if ($nb === null)
                    <div class="kpi-value" style="color: #94a3b8;">—</div>
                    <div class="kpi-hint">الرصيد مش بيتحسب وفيه فلتر نوع أو تصنيف مصروف، لأنه محتاج كل المصروفات.</div>
                @else
                    <div class="kpi-value" style="color: {{ $nb >= 0 ? '#34d399' : '#fb7185' }};">
                        {{ number_format($nb, 2) }}
                        <span class="kpi-unit">ج.م</span>
                    </div>
                    <div class="kpi-hint" style="color: {{ $nb >= 0 ? '#34d399' : '#fb7185' }}; font-weight: 600;">
                        {{ $nb >= 0 ? '✓ يوجد فائض عهدة لتغطية الأعمال' : '⚠️ مستحق على العميل (طلب دفعة)' }}
                    </div>
                @endif
            </div>
        </div>

        <!-- Section 1: Projects Financial Summary Table -->
        <div class="report-section">
            <div class="report-section-header">
                <div class="section-title">
                    <span>🏢 الموقف المالي المجمع للمشاريع {{ (filled($this->from_date) || filled($this->until_date) || filled($this->expense_category_id) || filled($this->expense_type_id)) ? '(خلال الفترة المحددة)' : '(الإجمالي التراكمي)' }}</span>
                </div>
                <span class="section-count">عدد المشاريع: {{ $projectsSummary->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>كود واسم المشروع</th>
                            <th>العميل</th>
                            <th>نسبة الإشراف</th>
                            <th>المصروفات الفعلية</th>
                            <th>أتعاب الإشراف</th>
                            <th>إجمالي المطالبة</th>
                            <th>العهدة المسددة</th>
                            <th>رسوم تصميم</th>
                            <th>رصيد العميل</th>
                            <th>حالة الرصيد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($projectsSummary as $p)
                            <tr>
                                <td style="font-weight: 700; color: #ffffff;">
                                    <span style="color: #fbbf24; font-family: monospace;">[{{ $p->project_code }}]</span> {{ $p->name }}
                                </td>
                                <td style="color: #cbd5e1;">{{ $p->client?->name }}</td>
                                <td style="color: #fbbf24; font-family: monospace; font-weight: 600;">{{ $p->management_fee_percentage }}%</td>
                                <td style="color: #fb7185; font-family: monospace;">{{ number_format($p->display_expenses, 2) }} ج.م</td>
                                <td style="color: #fbbf24; font-family: monospace;">{{ number_format($p->display_fees, 2) }} ج.م</td>
                                <td style="color: #ffffff; font-family: monospace; font-weight: 700;">{{ number_format($p->display_billed, 2) }} ج.م</td>
                                <td style="color: #34d399; font-family: monospace; font-weight: 700;">{{ number_format($p->display_paid, 2) }} ج.م</td>
                                <td style="color: #fbbf24; font-family: monospace;">{{ number_format($p->display_design_fees, 2) }} ج.م</td>
                                <td style="font-family: monospace; font-weight: 800; color: {{ ($p->display_balance ?? 0) >= 0 ? '#34d399' : '#fb7185' }};">
                                    {{ $p->display_balance === null ? '—' : number_format($p->display_balance, 2).' ج.م' }}
                                </td>
                                <td>
                                    @if ($p->display_balance === null)
                                        <span style="color: #64748b;">—</span>
                                    @elseif ($p->display_balance > 0)
                                        <span class="badge-status" style="background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4);">
                                            فائض عهدة
                                        </span>
                                    @elseif ($p->display_balance < 0)
                                        <span class="badge-status" style="background: rgba(244, 63, 94, 0.15); color: #fb7185; border: 1px solid rgba(244, 63, 94, 0.4);">
                                            مطلوب دفعة
                                        </span>
                                    @else
                                        <span class="badge-status" style="background: #1e293b; color: #94a3b8; border: 1px solid #334155;">
                                            0.00 (متوازن)
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" style="text-align: center; color: #64748b; padding: 30px;">لا توجد مشاريع مطابقة للفلاتر المحددة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section 2: Detailed Expenses Breakdown -->
        <div class="report-section">
            <div class="report-section-header">
                <div class="section-title">
                    <span>🧾 كشف الفواتير والمصروفات المعتمدة تفصيلياً</span>
                </div>
                <span class="section-count">عدد الفواتير: {{ $expenses->count() }}</span>
            </div>
            <div class="table-responsive" style="max-height: 420px;">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>المشروع</th>
                            <th>النوع</th>
                            <th>التصنيف</th>
                            <th>بيان المصروف</th>
                            <th>المورد / الفني</th>
                            <th>المبلغ الفعلي</th>
                            <th>نسبة الإشراف</th>
                            <th>قيمة الإشراف</th>
                            <th>الإجمالي المطلوب</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($expenses as $exp)
                            <tr>
                                <td style="font-family: monospace; color: #94a3b8;">{{ $exp->expense_date?->format('Y-m-d') }}</td>
                                <td style="font-weight: 600; color: #ffffff;">{{ $exp->project?->name }}</td>
                                <td>
                                    @if($exp->type)
                                        <span style="background: rgba(59, 130, 246, 0.15); color: #60a5fa; padding: 2px 8px; border-radius: 6px; font-size: 0.75rem; border: 1px solid rgba(59, 130, 246, 0.3);">
                                            {{ $exp->type->name }}
                                        </span>
                                    @else
                                        <span style="color: #64748b;">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span style="background: #1e293b; color: #cbd5e1; padding: 2px 8px; border-radius: 6px; font-size: 0.75rem; border: 1px solid #334155;">
                                        {{ $exp->category?->name ?: '—' }}
                                    </span>
                                </td>
                                <td style="font-weight: 600; color: #f1f5f9;">{{ $exp->title }}</td>
                                <td style="color: #94a3b8;">{{ $exp->vendor_name ?: '—' }}</td>
                                <td style="color: #fb7185; font-family: monospace; font-weight: 700;">{{ number_format($exp->amount, 2) }} ج.م</td>
                                <td style="color: #fbbf24; font-family: monospace;">{{ $exp->management_fee_rate }}%</td>
                                <td style="color: #fbbf24; font-family: monospace;">{{ number_format($exp->management_fee_amount, 2) }} ج.م</td>
                                <td style="color: #ffffff; font-family: monospace; font-weight: 800; background: rgba(30, 41, 59, 0.4);">{{ number_format($exp->total_amount_billed, 2) }} ج.م</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" style="text-align: center; color: #64748b; padding: 30px;">لا توجد مصروفات مسجلة مطابقة للفلاتر.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section 3: Client Payments Log -->
        <div class="report-section">
            <div class="report-section-header">
                <div class="section-title">
                    <span>💵 كشف سداد دفعات عهدة العميل</span>
                </div>
                <span class="section-count">عدد الدفعات: {{ $payments->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>تاريخ الدفعة</th>
                            <th>المشروع</th>
                            <th>العميل</th>
                            <th>رقم الإيصال / المرجع</th>
                            <th>طريقة السداد</th>
                            <th>مبلغ الدفعة</th>
                            <th>ملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payments as $pay)
                            <tr>
                                <td style="font-family: monospace; color: #94a3b8;">{{ $pay->payment_date?->format('Y-m-d') }}</td>
                                <td style="font-weight: 600; color: #ffffff;">{{ $pay->project?->name }}</td>
                                <td style="color: #cbd5e1;">{{ $pay->client?->name }}</td>
                                <td style="color: #fbbf24; font-family: monospace;">{{ $pay->payment_reference ?: '—' }}</td>
                                <td>
                                    <span class="badge-status" style="background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3);">
                                        {{ match($pay->payment_method) {
                                            'bank_transfer' => 'تحويل بنكي',
                                            'cash' => 'نقداً (كاش)',
                                            'cheque' => 'شيك',
                                            default => 'أخرى'
                                        } }}
                                    </span>
                                </td>
                                <td style="color: #34d399; font-family: monospace; font-weight: 800; font-size: 0.95rem;">{{ number_format($pay->amount, 2) }} ج.م</td>
                                <td style="color: #94a3b8;">{{ $pay->notes ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #64748b; padding: 30px;">لا توجد دفعات عهدة مسجلة مطابقة للفلاتر.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
