<x-filament-panels::page
    @class([
        'fi-resource-view-record-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
        'fi-resource-record-' . $record->getKey(),
    ])
>
    <style>
        .pov-block { border-radius: 1rem; border: 1px solid rgba(var(--gray-950), .06); background: #fff; padding: 1rem 1.25rem; }
        .dark .pov-block { border-color: rgba(255, 255, 255, .08); background: rgb(var(--gray-900)); }
        .pov-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .75rem; }
        .pov-head h3 { display: flex; align-items: center; gap: .5rem; font-size: 1rem; font-weight: 800; }
        .pov-head h3 svg { width: 1.25rem; height: 1.25rem; color: rgb(var(--primary-500)); }
        .pov-count { min-width: 1.5rem; padding: 0 .5rem; border-radius: 999px; font-size: .75rem; line-height: 1.5rem; text-align: center;
            background: rgb(var(--danger-500)); color: #fff; font-weight: 700; }

        .pov-alerts { display: flex; flex-direction: column; gap: .5rem; }
        .pov-alert { display: flex; align-items: center; gap: .75rem; padding: .625rem .875rem; border-radius: .75rem;
            border: 1px solid transparent; border-inline-start-width: 4px; }
        .pov-alert svg { width: 1.375rem; height: 1.375rem; flex-shrink: 0; }
        .pov-alert-body { flex: 1; min-width: 0; }
        .pov-alert-title { font-size: .875rem; font-weight: 700; }
        .pov-alert-detail { font-size: .75rem; color: rgb(var(--gray-500)); }
        .pov-alert-section { font-size: .6875rem; font-weight: 700; padding: .125rem .5rem; border-radius: .375rem;
            background: rgba(var(--gray-500), .12); color: rgb(var(--gray-600)); white-space: nowrap; }
        .dark .pov-alert-section { color: rgb(var(--gray-300)); }
        .pov-alert-open { font-size: .8125rem; font-weight: 700; color: rgb(var(--primary-600)); white-space: nowrap; }
        .dark .pov-alert-open { color: rgb(var(--primary-400)); }
        .pov-alert.is-danger { background: rgba(var(--danger-500), .08); border-color: rgba(var(--danger-500), .25); border-inline-start-color: rgb(var(--danger-500)); }
        .pov-alert.is-danger svg { color: rgb(var(--danger-500)); }
        .pov-alert.is-warning { background: rgba(var(--warning-500), .08); border-color: rgba(var(--warning-500), .25); border-inline-start-color: rgb(var(--warning-500)); }
        .pov-alert.is-warning svg { color: rgb(var(--warning-500)); }
        .pov-alert.is-info { background: rgba(var(--info-500), .06); border-color: rgba(var(--info-500), .2); border-inline-start-color: rgb(var(--info-500)); }
        .pov-alert.is-info svg { color: rgb(var(--info-500)); }
        .pov-empty { display: flex; align-items: center; gap: .5rem; padding: .75rem; font-size: .875rem; font-weight: 600; color: rgb(var(--success-600)); }
        .pov-empty svg { width: 1.25rem; height: 1.25rem; }

        .pov-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: .875rem; }
        .pov-card { position: relative; display: flex; flex-direction: column; gap: .75rem; padding: 1rem 1.125rem; border-radius: 1rem;
            border: 1px solid rgba(var(--gray-950), .06); background: #fff; transition: border-color .15s, transform .15s, box-shadow .15s; }
        .dark .pov-card { border-color: rgba(255, 255, 255, .08); background: rgb(var(--gray-900)); }
        .pov-card:hover { border-color: rgb(var(--primary-500)); transform: translateY(-2px); box-shadow: 0 8px 20px -8px rgba(0, 0, 0, .25); }
        .pov-card.is-current { border-color: rgb(var(--primary-500)); box-shadow: 0 0 0 1px rgb(var(--primary-500)); }
        .pov-card-top { display: flex; align-items: center; gap: .625rem; }
        .pov-card-icon { display: flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem; border-radius: .75rem;
            background: rgba(var(--primary-500), .12); color: rgb(var(--primary-600)); flex-shrink: 0; }
        .dark .pov-card-icon { color: rgb(var(--primary-400)); }
        .pov-card-icon svg { width: 1.375rem; height: 1.375rem; }
        .pov-card-label { flex: 1; font-size: .9375rem; font-weight: 800; }
        .pov-card-now { font-size: .6875rem; font-weight: 700; padding: .125rem .5rem; border-radius: 999px;
            background: rgb(var(--primary-500)); color: #fff; }
        .pov-stats { display: flex; flex-direction: column; gap: .375rem; }
        .pov-stat { display: flex; justify-content: space-between; gap: .5rem; font-size: .8125rem; }
        .pov-stat span:first-child { color: rgb(var(--gray-500)); }
        .pov-stat span:last-child { font-weight: 700; text-align: end; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 60%; }
    </style>

    @php
        $alerts = $this->alerts();
        $cards = $this->sectionCards();
        $sectionLabels = collect(\App\Filament\Resources\ProjectResource\Support\ProjectSections::all())->map(fn ($s) => $s['label']);
        $toDo = collect($alerts)->where('level', '!=', 'info')->count();
    @endphp

    @include('filament.resources.projects.project-overview-header', ['project' => $this->overviewProject(), 'custody' => $this->custody()])

    <section class="pov-block" aria-labelledby="pov-alerts-title">
        <div class="pov-head">
            <h3 id="pov-alerts-title">
                <x-filament::icon icon="heroicon-o-bell-alert" />
                تنبيهات المشروع
                @if ($toDo > 0)
                    <span class="pov-count">{{ $toDo }}</span>
                @endif
            </h3>
        </div>

        @if ($alerts === [])
            <div class="pov-empty">
                <x-filament::icon icon="heroicon-o-check-circle" />
                مفيش حاجة مستنية حد في المشروع دلوقتي
            </div>
        @else
            <div class="pov-alerts">
                @foreach ($alerts as $alert)
                    <a href="{{ $alert['url'] }}" class="pov-alert is-{{ $alert['level'] }}">
                        <x-filament::icon :icon="$alert['icon']" />
                        <div class="pov-alert-body">
                            <div class="pov-alert-title">{{ $alert['title'] }}</div>
                            @if ($alert['detail'])
                                <div class="pov-alert-detail">{{ $alert['detail'] }}</div>
                            @endif
                        </div>
                        <span class="pov-alert-section">{{ $sectionLabels[$alert['section']] ?? '' }}</span>
                        <span class="pov-alert-open">افتح ←</span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section aria-label="أقسام المشروع">
        <div class="pov-cards">
            @foreach ($cards as $card)
                <a href="{{ $card['url'] }}" @class(['pov-card', 'is-current' => $card['current']])>
                    <div class="pov-card-top">
                        <span class="pov-card-icon"><x-filament::icon :icon="$card['icon']" /></span>
                        <span class="pov-card-label">{{ $card['label'] }}</span>
                        @if ($card['current'])
                            <span class="pov-card-now">إحنا هنا</span>
                        @endif
                        @if ($card['badge'] > 0)
                            <span class="pov-count" title="محتاج تتعمل">{{ $card['badge'] }}</span>
                        @endif
                    </div>
                    <div class="pov-stats">
                        @foreach ($card['stats'] as [$label, $value])
                            <div class="pov-stat"><span>{{ $label }}</span><span title="{{ $value }}">{{ $value }}</span></div>
                        @endforeach
                    </div>
                </a>
            @endforeach
        </div>
    </section>

    <p style="font-size: .75rem; color: rgb(var(--gray-500));">
        <a href="{{ \App\Filament\Resources\ProjectResource::getUrl('view-old', ['record' => $record]) }}" style="text-decoration: underline;">الصفحة القديمة</a>
    </p>
</x-filament-panels::page>
