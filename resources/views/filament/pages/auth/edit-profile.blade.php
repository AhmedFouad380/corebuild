@php
    $user = $this->getUser();
    $summary = $this->summary();
@endphp

<x-dynamic-component :component="static::isSimple() ? 'filament-panels::page.simple' : 'filament-panels::page'">
    <style>
        .pf-card { display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap; padding: 1.25rem 1.5rem; border-radius: 1rem;
            border: 1px solid rgba(var(--gray-950), .06); background: #fff; position: relative; overflow: hidden; }
        .dark .pf-card { border-color: rgba(255, 255, 255, .08); background: rgb(var(--gray-900)); }
        .pf-card::before { content: ''; position: absolute; inset: 0 0 auto 0; height: 4px;
            background: linear-gradient(90deg, rgb(var(--primary-500)), rgb(var(--danger-500)), rgb(var(--info-500))); }
        .pf-avatar { width: 5rem; height: 5rem; border-radius: 999px; object-fit: cover; flex-shrink: 0;
            box-shadow: 0 0 0 3px rgb(var(--primary-500)); }
        .pf-who { flex: 1; min-width: 14rem; }
        .pf-name { font-size: 1.375rem; font-weight: 800; line-height: 1.3; }
        .pf-job { font-size: .875rem; color: rgb(var(--gray-500)); }
        .pf-meta { display: flex; flex-wrap: wrap; gap: .25rem 1rem; margin-top: .5rem; font-size: .8125rem; color: rgb(var(--gray-500)); }
        .pf-meta strong { color: rgb(var(--gray-700)); font-weight: 600; }
        .dark .pf-meta strong { color: rgb(var(--gray-200)); }
        .pf-roles { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .5rem; }
        .pf-stats { display: flex; gap: .75rem; flex-wrap: wrap; }
        .pf-stat { min-width: 6.5rem; padding: .625rem .875rem; border-radius: .75rem; text-align: center;
            background: rgba(var(--gray-500), .08); }
        .pf-stat-value { font-size: 1.25rem; font-weight: 800; }
        .pf-stat-label { font-size: .75rem; color: rgb(var(--gray-500)); }
    </style>

    <div class="pf-card">
        <img class="pf-avatar" src="{{ filament()->getUserAvatarUrl($user) }}" alt="{{ $user->name }}">

        <div class="pf-who">
            <div class="pf-name">{{ $user->name }}</div>
            @if ($user->job_title)
                <div class="pf-job">{{ $user->job_title }}</div>
            @endif
            <div class="pf-roles">
                @foreach ($summary['roles'] as [$label, $color])
                    <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                @endforeach
            </div>
            <div class="pf-meta">
                <span>✉️ <strong>{{ $user->email }}</strong></span>
                @if ($user->phone)
                    <span>📞 <strong dir="ltr">{{ $user->phone }}</strong></span>
                @endif
                <span>🗓 معانا من <strong>{{ $summary['since'] }}</strong></span>
            </div>
        </div>

        <div class="pf-stats">
            <div class="pf-stat">
                <div class="pf-stat-value">{{ $summary['projects'] }}</div>
                <div class="pf-stat-label">مشروع تقدر تشوفه</div>
            </div>
            <div class="pf-stat">
                <div class="pf-stat-value">{{ $summary['unread'] }}</div>
                <div class="pf-stat-label">إشعار مش مقروء</div>
            </div>
        </div>
    </div>

    <x-filament-panels::form id="form" wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions
            :actions="$this->getCachedFormActions()"
            :full-width="$this->hasFullWidthFormActions()"
        />
    </x-filament-panels::form>
</x-dynamic-component>
