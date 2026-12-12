@if ($steps !== [])
    <style>
        .dstep-wrap { padding: 1.25rem 1.5rem; border-bottom: 1px solid rgba(var(--gray-500), .15); }
        .dstep-list { display: flex; align-items: flex-start; overflow-x: auto; }
        .dstep { flex: 1 1 0; min-width: 8.5rem; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; }
        .dstep:not(:last-child)::after { content: ''; position: absolute; top: 1rem; inset-inline-start: calc(50% + 1.25rem);
            width: calc(100% - 2.5rem); height: 2px; background: rgba(var(--gray-500), .25); }
        .dstep.is-done:not(:last-child)::after { background: rgb(var(--success-500)); }
        .dstep-dot { width: 2rem; height: 2rem; border-radius: 999px; display: grid; place-items: center; font-size: .8rem; font-weight: 700;
            border: 2px solid rgba(var(--gray-500), .35); color: rgb(var(--gray-500)); background: transparent; }
        .dstep-dot svg { width: 1rem; height: 1rem; }
        .dstep.is-done .dstep-dot { background: rgb(var(--success-500)); border-color: rgb(var(--success-500)); color: #fff; }
        .dstep.is-current .dstep-dot { border-color: rgb(var(--primary-500)); color: rgb(var(--primary-500));
            box-shadow: 0 0 0 4px rgba(var(--primary-500), .15); }
        .dstep.is-locked { opacity: .55; }
        .dstep-name { margin-top: .5rem; font-size: .8rem; font-weight: 600; line-height: 1.3; max-width: 11rem; }
        .dstep.is-current .dstep-name { color: rgb(var(--primary-500)); }
        .dstep-hint { margin-top: .125rem; font-size: .7rem; color: rgb(var(--gray-500)); }
        .dstep-add { margin-top: .5rem; display: inline-flex; align-items: center; gap: .25rem; padding: .2rem .6rem; border-radius: 999px;
            font-size: .7rem; font-weight: 600; color: rgb(var(--primary-500)); border: 1px dashed rgba(var(--primary-500), .6); white-space: nowrap; }
        .dstep-add:hover { background: rgba(var(--primary-500), .1); }
        .dstep-add svg { width: .85rem; height: .85rem; }
    </style>

    <div class="dstep-wrap">
        <ol class="dstep-list">
            @foreach ($steps as $i => $step)
                <li @class(['dstep', 'is-' . $step['state']])>
                    <span class="dstep-dot">
                        @if ($step['state'] === 'done')
                            <x-filament::icon icon="heroicon-m-check" />
                        @elseif ($step['state'] === 'locked')
                            <x-filament::icon icon="heroicon-m-lock-closed" />
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span class="dstep-name">{{ $step['name'] }}</span>
                    <span class="dstep-hint">
                        @if ($step['total'] > 0 && $step['state'] !== 'done')
                            {{ $step['approved'] }} من {{ $step['total'] }} معتمد
                        @else
                            {{ $step['hint'] }}
                        @endif
                    </span>
                    @if ($step['add'])
                        <button type="button" class="dstep-add"
                            wire:click="mountTableAction('add_deliverables', null, {{ \Illuminate\Support\Js::from(['stage_id' => $step['add']['stage_id']]) }})">
                            <x-filament::icon icon="heroicon-m-plus" />
                            {{ $step['add']['label'] }}
                        </button>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
@endif
