<style>
    .st-filters { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; }
    .st-filters label { display: block; font-size: .75rem; color: rgb(var(--gray-500)); margin-bottom: .25rem; }
    .st-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .75rem; }
    .st-card { border-radius: .75rem; padding: .9rem 1rem; background: rgba(var(--gray-500), .06); border: 1px solid rgba(var(--gray-500), .15); }
    .st-card .k { font-size: .75rem; color: rgb(var(--gray-500)); }
    .st-card .v { font-size: 1.25rem; font-weight: 700; margin-top: .2rem; white-space: nowrap; }
    .st-card .s { font-size: .7rem; color: rgb(var(--gray-500)); margin-top: .1rem; }
    .st-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
    .st-table th { text-align: start; font-weight: 600; font-size: .75rem; color: rgb(var(--gray-500)); padding: .6rem .75rem; border-bottom: 1px solid rgba(var(--gray-500), .25); white-space: nowrap; }
    .st-table td { padding: .55rem .75rem; border-bottom: 1px solid rgba(var(--gray-500), .12); vertical-align: top; }
    .st-table td.num, .st-table th.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .st-table tr.st-sum td { font-weight: 700; border-top: 2px solid rgba(var(--gray-500), .35); }
    .st-table tr.st-open td { color: rgb(var(--gray-500)); font-style: italic; }
    .st-kind { display: inline-block; font-size: .7rem; padding: .1rem .5rem; border-radius: 999px; background: rgba(var(--gray-500), .12); white-space: nowrap; }
    .st-debit { color: rgb(var(--danger-600)); }
    .st-credit { color: rgb(var(--success-600)); }
    .st-muted { color: rgb(var(--gray-500)); font-size: .75rem; }
    .st-print-head { display: none; }
    @media print {
        .fi-sidebar, .fi-topbar, .fi-header-actions, .fi-breadcrumbs, .st-filters, .st-no-print,
        .fi-page-sub-navigation-sidebar-ctn, .fi-page-sub-navigation-select, .pv-subnav-toggle { display: none !important; }
        .fi-main { padding: 0 !important; max-width: none !important; }
        .st-print-head { display: block; margin-bottom: 1rem; }
        .st-table { font-size: 10pt; }
        body { background: #fff !important; color: #000 !important; }
        .st-card { border-color: #999; }
    }
</style>
