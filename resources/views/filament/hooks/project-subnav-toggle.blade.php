{{-- Folds the project's side menu down to its icons, remembered in the browser. --}}
<style>
    .fi-page-sub-navigation-sidebar-ctn { transition: width .2s ease; }
    .fi-page-sub-navigation-sidebar-ctn.pv-subnav-collapsed { width: 3.5rem; }
    .pv-subnav-collapsed .fi-sidebar-item-label { display: none; }
    .pv-subnav-collapsed .fi-sidebar-item-button { justify-content: center; }
    .pv-subnav-collapsed .fi-sidebar-item-button .fi-badge { position: absolute; top: 0; inset-inline-end: 0;
        min-width: 1rem; padding: 0 .25rem; font-size: .625rem; line-height: 1rem; }
    .pv-subnav-toggle { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem; padding: .375rem .5rem; border-radius: .5rem;
        font-size: .75rem; font-weight: 600; color: rgb(var(--gray-500)); }
    .pv-subnav-toggle:hover { background: rgba(var(--gray-500), .1); }
    .pv-subnav-toggle svg { width: 1.25rem; height: 1.25rem; transition: transform .2s; }
    .pv-subnav-collapsed .pv-subnav-toggle svg { transform: rotate(180deg); }
    .pv-subnav-collapsed .pv-subnav-toggle span { display: none; }
</style>
<button
    type="button"
    class="pv-subnav-toggle"
    x-data="{ collapsed: $persist(false).as('projectSubnavCollapsed') }"
    x-init="$nextTick(() => $el.parentElement.querySelectorAll('.fi-sidebar-item-button').forEach(a => a.title = a.querySelector('.fi-sidebar-item-label')?.textContent.trim() ?? ''))"
    x-effect="$el.parentElement.classList.toggle('pv-subnav-collapsed', collapsed)"
    x-on:click="collapsed = ! collapsed"
    x-bind:title="collapsed ? 'افتح القايمة' : 'صغّر القايمة'"
>
    <x-filament::icon icon="heroicon-m-chevron-double-right" />
    <span>صغّر القايمة</span>
</button>
