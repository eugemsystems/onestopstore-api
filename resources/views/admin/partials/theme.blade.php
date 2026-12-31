{{-- The admin's look. Loaded after every page's own styles so it has the last word. Design only. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
<style data-theme-sheet>
/* ── Tokens ─────────────────────────────────────────────── */
html[data-theme] {
    --a-accent: #f06b74;
    --a-accent-2: #ea5a26;
    --a-grad: linear-gradient(135deg, #f06b74 0%, #ef5f68 55%, #ea5a26 120%);
    --a-radius: 18px;
    --primary-color: #e0454f;
    --secondary-color: #ef5f68;
}
html[data-theme="dark"] {
    color-scheme: dark;
    --a-bg: #100d0d; --a-surface: #1f1919; --a-surface-2: #2a2323; --a-line: rgba(184,168,169,.14);
    --a-text: #f2edee; --a-dim: #aba1a2; --a-link: #f6a6ab;
    --a-glow-1: rgba(240,107,116,.16); --a-glow-2: rgba(234,90,38,.09);
    --a-shadow: 0 18px 40px -22px rgba(0,0,0,.9);
}
html[data-theme="light"] {
    color-scheme: light;
    --a-bg: #f7f5f5; --a-surface: #ffffff; --a-surface-2: #faf8f8; --a-line: rgba(140,62,67,.12);
    --a-text: #2b2324; --a-dim: #7d7474; --a-link: #c93943;
    --a-glow-1: rgba(240,107,116,.11); --a-glow-2: rgba(234,90,38,.10);
    --a-shadow: 0 16px 36px -26px rgba(130,40,46,.45);
}
@media print { html[data-theme] { color-scheme: light; } }

/* Bootstrap reads these, so most components follow by themselves. */
html[data-theme] body {
    --bs-body-bg: var(--a-bg); --bs-body-color: var(--a-text); --bs-border-color: var(--a-line);
    --bs-secondary-color: var(--a-dim); --bs-tertiary-bg: var(--a-surface-2); --bs-secondary-bg: var(--a-surface-2);
    --bs-emphasis-color: var(--a-text);
    --bs-link-color: var(--a-link); --bs-link-hover-color: var(--a-accent-2);
    --bs-link-color-rgb: 124,92,255;
}

@media screen {
/* ── Canvas and type ────────────────────────────────────── */
html[data-theme] body {
    color: var(--a-text);
    background:
        radial-gradient(900px 520px at 88% -8%, var(--a-glow-1), transparent 65%),
        radial-gradient(760px 460px at 0% 108%, var(--a-glow-2), transparent 65%),
        var(--a-bg);
    background-attachment: fixed;
}
html[data-theme] .content-wrapper, html[data-theme] .main-content { background: transparent; }
html[data-theme] .content-wrapper { padding: 1.2rem 1.1rem; }
/* long figures shrink a little rather than being cut off */
html[data-theme] .kpi-value { font-size: clamp(1.15rem, 1.6vw, 1.65rem); }
html[data-theme] :is(h1,h2,h3,h4,h5,h6,.card-header,.btn,.rail-label,.flyout-link,.flyout-title,.hx-title) { font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
html[data-theme] :is(h1,h2,h3,h4,h5,h6) { font-weight: 700; letter-spacing: -.015em; }
html[data-theme] .text-muted { color: var(--a-dim) !important; }
html[data-theme] hr { border-color: var(--a-line); opacity: 1; }
html[data-theme] ::selection { background: rgba(240,107,116,.35); }
html[data-theme] * { scrollbar-width: thin; scrollbar-color: rgba(240,107,116,.35) transparent; }

/* ── Cards and panels ───────────────────────────────────── */
html[data-theme] .card {
    --bs-card-bg: var(--a-surface); --bs-card-cap-bg: transparent; --bs-card-border-color: var(--a-line);
    background-color: var(--a-surface); border: 1px solid var(--a-line); border-radius: var(--a-radius);
    box-shadow: var(--a-shadow);
}
html[data-theme] .card > .card-header:first-child { border-radius: calc(var(--a-radius) - 1px) calc(var(--a-radius) - 1px) 0 0; }
html[data-theme] .card > .card-footer:last-child { border-radius: 0 0 calc(var(--a-radius) - 1px) calc(var(--a-radius) - 1px); }
html[data-theme] .card-header { border-bottom: 1px solid var(--a-line); padding-top: .85rem; padding-bottom: .85rem; font-weight: 700; }
html[data-theme] .card-header:not([class*="bg-"]):not([style*="background"]) {
    background: linear-gradient(90deg, rgba(240,107,116,.10), transparent 60%); color: var(--a-text);
}
html[data-theme] .card-footer { border-top-color: var(--a-line); background: transparent; }
html[data-theme] .shadow-sm, html[data-theme] .shadow { box-shadow: var(--a-shadow) !important; }

/* Bootstrap's fixed light helpers */
html[data-theme] .bg-white { background-color: var(--a-surface) !important; }
html[data-theme] .bg-light, html[data-theme] .bg-body-tertiary { background-color: var(--a-surface-2) !important; }
html[data-theme] .text-dark:not(.badge):not(.bg-warning):not(.bg-info):not(.btn) { color: var(--a-text) !important; }
html[data-theme] .badge.bg-light, html[data-theme] .badge.bg-white { color: var(--a-text) !important; border: 1px solid var(--a-line); }
html[data-theme] :is(.border,.border-top,.border-bottom,.border-start,.border-end) { border-color: var(--a-line) !important; }

/* ── Tables ─────────────────────────────────────────────── */
html[data-theme] .table {
    --bs-table-bg: transparent; --bs-table-color: var(--a-text); --bs-table-border-color: var(--a-line);
    --bs-table-striped-bg: rgba(240,107,116,.045); --bs-table-striped-color: var(--a-text);
    --bs-table-hover-bg: rgba(240,107,116,.09); --bs-table-hover-color: var(--a-text);
}
html[data-theme] .table > thead > tr > th, html[data-theme] .table-light > tr > th, html[data-theme] thead.table-light th {
    background: var(--a-surface-2); color: var(--a-dim); border-bottom: 1px solid var(--a-line);
    font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
}
html[data-theme] .table-light { --bs-table-bg: var(--a-surface-2); --bs-table-color: var(--a-text); --bs-table-border-color: var(--a-line); }
html[data-theme] .table > :not(caption) > * > * { padding-top: .7rem; padding-bottom: .7rem; }
html[data-theme="dark"] :is(.table-success,.table-warning,.table-danger,.table-info,.table-primary,.table-secondary) {
    --bs-table-color: #f2edee;
}
html[data-theme="dark"] .table-success { --bs-table-bg: #12301f; } html[data-theme="dark"] .table-warning { --bs-table-bg: #332a10; }
html[data-theme="dark"] .table-danger { --bs-table-bg: #361820; } html[data-theme="dark"] .table-info { --bs-table-bg: #2b1f20; }
html[data-theme="dark"] .table-primary { --bs-table-bg: #3c2c2d; } html[data-theme="dark"] .table-secondary { --bs-table-bg: #372d2e; }

/* ── Buttons ────────────────────────────────────────────── */
html[data-theme] .btn { border-radius: 11px; font-weight: 600; letter-spacing: .005em; }
html[data-theme] .btn:not(.btn-link):not(:disabled):hover { transform: translateY(-1px); }
html[data-theme] .btn-primary {
    --bs-btn-color: #fff; --bs-btn-hover-color: #fff; --bs-btn-active-color: #fff; --bs-btn-disabled-color: #fff;
    background: var(--a-grad); border: 0; color: #fff; box-shadow: 0 8px 20px -10px rgba(240,107,116,.85);
}
html[data-theme] .btn-primary:hover, html[data-theme] .btn-primary:focus { background: var(--a-grad); filter: brightness(1.1); color: #fff; }
html[data-theme] .btn-outline-primary { --bs-btn-color: var(--a-link); --bs-btn-border-color: rgba(240,107,116,.55); --bs-btn-hover-bg: var(--a-accent); --bs-btn-hover-border-color: var(--a-accent); --bs-btn-active-bg: var(--a-accent); }
html[data-theme] .btn-light, html[data-theme] .btn-outline-light.text-dark {
    --bs-btn-color: var(--a-text); --bs-btn-bg: var(--a-surface-2); --bs-btn-border-color: var(--a-line);
    --bs-btn-hover-color: var(--a-text); --bs-btn-hover-bg: var(--a-surface-2); --bs-btn-hover-border-color: var(--a-accent);
}
html[data-theme="dark"] .btn-outline-dark { --bs-btn-color: #f2edee; --bs-btn-border-color: rgba(184,168,169,.45); --bs-btn-hover-bg: #433738; --bs-btn-hover-color: #fff; }

/* ── Forms ──────────────────────────────────────────────── */
html[data-theme] :is(.form-control,.form-select,.input-group-text), html[data-theme] .select2-container--bootstrap-5 .select2-selection,
html[data-theme] .content-wrapper :is(input:not([type=checkbox]):not([type=radio]):not([type=range]):not([type=color]):not([type=submit]):not([type=button]),select,textarea):not([class*="hx"]):not(.hx *) {
    background-color: var(--a-surface-2); color: var(--a-text); border-color: var(--a-line); border-radius: 11px;
}
html[data-theme] .input-group > :not(:first-child):not(.dropdown-menu) { border-top-left-radius: 0; border-bottom-left-radius: 0; }
html[data-theme] .input-group > :not(:last-child):not(.dropdown-toggle):not(.dropdown-menu) { border-top-right-radius: 0; border-bottom-right-radius: 0; }
html[data-theme] :is(.form-control,.form-select):focus { border-color: var(--a-accent); box-shadow: 0 0 0 4px rgba(240,107,116,.18); }
html[data-theme] :is(.form-control:disabled,.form-control[readonly],.form-select:disabled) { opacity: .65; }
html[data-theme] ::placeholder { color: var(--a-dim); opacity: .75; }
html[data-theme] .form-check-input:not(:checked) { background-color: var(--a-surface-2); border-color: rgba(184,168,169,.45); }
html[data-theme] .form-check-input:checked { background-color: var(--a-accent); border-color: var(--a-accent); }
html[data-theme] .form-label { font-weight: 600; font-size: .85em; color: var(--a-dim); }

/* ── Menus, modals, tabs, lists, alerts ─────────────────── */
html[data-theme] :is(.modal-content,.offcanvas) { background: var(--a-surface); color: var(--a-text); border: 1px solid var(--a-line); border-radius: 22px; box-shadow: 0 40px 80px -30px rgba(0,0,0,.6); }
html[data-theme] :is(.modal-header,.modal-footer) { border-color: var(--a-line); }
html[data-theme] .dropdown-menu { --bs-dropdown-bg: var(--a-surface); --bs-dropdown-color: var(--a-text); --bs-dropdown-link-color: var(--a-text); --bs-dropdown-border-color: var(--a-line); --bs-dropdown-link-hover-bg: rgba(240,107,116,.14); --bs-dropdown-link-hover-color: var(--a-text); border-radius: 14px; box-shadow: var(--a-shadow); }
html[data-theme] .list-group { --bs-list-group-bg: var(--a-surface); --bs-list-group-color: var(--a-text); --bs-list-group-border-color: var(--a-line); --bs-list-group-action-hover-bg: var(--a-surface-2); --bs-list-group-action-hover-color: var(--a-text); --bs-list-group-border-radius: 14px; }
html[data-theme] .nav-tabs { border-bottom-color: var(--a-line); gap: 4px; }
html[data-theme] .nav-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; color: var(--a-dim); background: transparent; border-radius: 10px 10px 0 0; }
html[data-theme] .nav-tabs .nav-link.active { color: var(--a-text); border-bottom-color: var(--a-accent); background: rgba(240,107,116,.10); }
html[data-theme] .nav-pills .nav-link { border-radius: 999px; color: var(--a-dim); }
html[data-theme] .nav-pills .nav-link.active { background: var(--a-grad); color: #fff; }
html[data-theme] .accordion { --bs-accordion-bg: var(--a-surface); --bs-accordion-border-color: var(--a-line); --bs-accordion-active-bg: rgba(240,107,116,.14); --bs-accordion-btn-color: var(--a-text); --bs-accordion-active-color: var(--a-text); }
html[data-theme] .alert { border-radius: 14px; }
html[data-theme] .badge { border-radius: 999px; font-weight: 700; padding: .42em .75em; }
html[data-theme] .pagination { --bs-pagination-bg: var(--a-surface); --bs-pagination-color: var(--a-text); --bs-pagination-border-color: var(--a-line); --bs-pagination-hover-bg: var(--a-surface-2); --bs-pagination-hover-color: var(--a-link); --bs-pagination-disabled-bg: var(--a-surface); --bs-pagination-disabled-border-color: var(--a-line); --bs-pagination-active-bg: var(--a-accent); --bs-pagination-active-border-color: var(--a-accent); gap: 4px; }
html[data-theme] .pagination .page-link { border-radius: 10px; }
html[data-theme] .progress { background: var(--a-surface-2); border-radius: 999px; }

/* ── Third-party widgets ────────────────────────────────── */
html[data-theme] .select2-dropdown { background: var(--a-surface); color: var(--a-text); border-color: var(--a-line); border-radius: 12px; }
html[data-theme] .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered,
html[data-theme] .select2-container--bootstrap-5 .select2-results__option { color: var(--a-text); background-color: transparent; }
html[data-theme] .select2-container--bootstrap-5 .select2-results__option--highlighted { background: var(--a-accent); color: #fff; }
html[data-theme] .select2-container--bootstrap-5 .select2-selection__choice { background: rgba(240,107,116,.2); border-color: transparent; color: var(--a-text); }
/* ── One Stop Store loader: page overlay, in-page spinners and pop-up loading ── */
/* the animation's own near-black, so no edge of it can be seen */
html[data-theme] .loading-overlay { background: #020407; backdrop-filter: none; }
.raines-loader img { display: block; width: min(560px, 100vw); height: auto; }
html[data-theme] .spinner-border:not(.spinner-border-sm):not(.btn *),
html[data-theme] .swal2-popup .swal2-loader:not(.swal2-styled .swal2-loader) {
    width: 300px !important; max-width: 100% !important; height: auto !important; aspect-ratio: 508 / 335;
    border: 0 !important; border-radius: 0; animation: none !important; vertical-align: middle;
    background: url("{!! \App\Support\LoaderImage::custom() ?? asset('images/onestop-loader-inline.webp') !!}") center / contain no-repeat;
}

/* ── Pop-ups stand well clear of the page in dark mode ── */
html[data-theme="dark"] :is(.modal-content,.offcanvas,.swal2-popup,.m-box,.modal-box) {
    background: #3b3031 !important; border: 1px solid rgba(244,146,152,.75) !important;
    box-shadow: 0 0 0 4px rgba(240,107,116,.18), 0 0 70px rgba(240,107,116,.35), 0 40px 90px rgba(0,0,0,.8) !important;
}
html[data-theme="dark"] :is(.modal-body,.modal-footer,.m-body,.m-footer) { background: #3b3031 !important; }
html[data-theme="dark"] .modal-backdrop.show { opacity: 1; background: rgba(7,4,5,.8); backdrop-filter: blur(5px); }
html[data-theme="dark"] :is(.m-overlay,.modal-overlay,.swal2-container.swal2-backdrop-show) {
    background: rgba(7,4,5,.82) !important; backdrop-filter: blur(5px);
}

/* ── Point of sale: parts the page's script builds with fixed light colours ── */
html[data-theme="dark"] :is(#productResults,#cartItems,#checkoutCartItems,#variationModal,#deliveryOptionModal) [style*="color:#211819"],
html[data-theme="dark"] :is(#cartItems,#checkoutCartItems) strong { color: #fff !important; }
html[data-theme="dark"] :is(#productResults,#cartItems,#checkoutCartItems,#variationModal,#deliveryOptionModal) [style*="color:#8c0f17"] { color: #f6a6ab !important; }
html[data-theme="dark"] :is(#cartItems,#checkoutCartItems) [style*="border-bottom"] { border-bottom-color: var(--a-line) !important; }
html[data-theme="dark"] #cartItems button { background: #413435 !important; border-color: #6e5b5d !important; color: #fff !important; }
html[data-theme="dark"] #cartItems button[style*="#dc2626"] { color: #ff8585 !important; border-color: #7c3b4c !important; }
html[data-theme="dark"] .delivery-option,
html[data-theme="dark"] .variation-option,
html[data-theme="dark"] #deliveryOptionModal .modal-body [style*="cursor"] { background: #2c2424 !important; border-color: #544546 !important; }
html[data-theme="dark"] .delivery-option:has(input:checked),
html[data-theme="dark"] .variation-option:is([style*="#f9f5f5"],[style*="239, 246, 255"],.selected),
html[data-theme="dark"] #deliveryOptionModal .modal-body [style*="cursor"]:is([style*="#f9f5f5"],[style*="239, 246, 255"]) {
    background: #503d3f !important; border-color: #f3828a !important;
}
html[data-theme="dark"] :is(.delivery-option,.variation-option) strong:not(.text-primary) { color: #fff !important; }
html[data-theme="dark"] .delivery-option .text-primary { color: #f6a6ab !important; }

html[data-theme] .swal2-popup { background: var(--a-surface); color: var(--a-text); border-radius: 22px; }
html[data-theme] .swal2-title, html[data-theme] .swal2-html-container { color: var(--a-text); }
html[data-theme] :is(.ql-toolbar.ql-snow, .ql-container.ql-snow) { border-color: var(--a-line); }
html[data-theme="dark"] .ql-snow :is(.ql-stroke) { stroke: #d6cdce; }
html[data-theme="dark"] .ql-snow :is(.ql-fill) { fill: #d6cdce; }
html[data-theme="dark"] .ql-snow .ql-picker { color: #d6cdce; }
html[data-theme="dark"] { --ck-color-base-background: #2a2323; --ck-color-base-foreground: #1f1919; --ck-color-base-border: #433738; --ck-color-text: #f2edee; --ck-color-button-default-hover-background: #3c3233; --ck-color-button-on-background: #3c3233; --ck-color-dropdown-panel-background: #2a2323; --ck-color-list-background: #2a2323; --ck-color-toolbar-background: #1f1919; --ck-color-input-background: #1f1919; }

/* ── Navigation: a floating dock ────────────────────────── */
html[data-theme] .sidebar {
    top: 10px; left: 10px; height: calc(100vh - 20px); width: 76px; border-radius: 24px;
    background: linear-gradient(180deg, #292122 0%, #1b1515 100%);
    border: 1px solid rgba(255,255,255,.08); box-shadow: 0 24px 50px -24px rgba(29,19,20,.8);
}
html[data-theme] .sidebar::before { display: none; }
/* Bootstrap's d-md-block had turned the column off, which pushed the foot of the menu off screen. */
html[data-theme] .sidebar.sidebar { display: flex !important; flex-direction: column; }
html[data-theme] .rail-nav { min-height: 0; }
/* The menu and its flyouts still scroll, without showing a bar. */
html[data-theme] .sidebar, html[data-theme] .sidebar * { scrollbar-width: none; }
html[data-theme] .sidebar ::-webkit-scrollbar { display: none; }
html[data-theme] .content-wrapper { margin-left: 92px; }
/* the page's own tablet rule leaves less room than the dock takes */
@media screen and (min-width: 769px) { html[data-theme] .content-wrapper { margin-left: 92px !important; } }
html[data-theme] .rail-link { margin: 2px 7px; border-left: 0; border-radius: 14px; min-height: 50px; color: #b5a9aa; }
html[data-theme] .rail-link:hover, html[data-theme] .rail-item.has-flyout:hover > .rail-link { background: rgba(255,255,255,.07); color: #fff; }
html[data-theme] .rail-item.rail-active > .rail-link { background: var(--a-grad); color: #fff; box-shadow: 0 10px 22px -10px rgba(240,107,116,.9); }
html[data-theme] .rail-label { font-weight: 600; font-size: 9px; }
html[data-theme] .rail-flyout { left: 94px; background: rgba(34,27,28,.97); border: 1px solid rgba(255,255,255,.1); border-radius: 18px; backdrop-filter: blur(14px); }
/* keeps the pointer's path from the dock to its flyout unbroken */
html[data-theme] .rail-item.has-flyout:hover > .rail-link::after { content: ''; position: absolute; top: 0; bottom: 0; right: -20px; width: 22px; }
html[data-theme] .flyout-title { color: #f69fa5; background: rgba(240,107,116,.12); }
html[data-theme] .flyout-link { border-left: 0; margin: 2px 8px; border-radius: 10px; }
html[data-theme] .flyout-link:hover { background: rgba(255,255,255,.07); color: #fff; }
html[data-theme] .flyout-link.flyout-active { background: rgba(240,107,116,.28); color: #fff; }

/* ── Theme switch ───────────────────────────────────────── */
html[data-theme] .theme-switch { display: flex; flex-direction: column; align-items: center; gap: 4px; width: 100%; padding: 7px 0; background: none; border: 0; color: #b5a9aa; cursor: pointer; font-size: 9px; font-weight: 600; }
html[data-theme] .theme-switch .track { position: relative; width: 38px; height: 20px; border-radius: 999px; background: #45393a; border: 1px solid rgba(255,255,255,.14); }
html[data-theme] .theme-switch .knob { position: absolute; top: 2px; left: 2px; width: 14px; height: 14px; border-radius: 50%; display: grid; place-items: center; background: #fbbf24; color: #5b3a00; font-size: 9px; transition: transform .2s; }
html[data-theme="dark"] .theme-switch .track { background: var(--a-grad); }
html[data-theme="dark"] .theme-switch .knob { transform: translateX(18px); background: #fff; color: #c93943; }
html[data-theme] .theme-switch:hover { color: #fff; }
html[data-theme] .theme-switch:focus-visible .track { outline: 2px solid var(--a-accent-2); outline-offset: 2px; }

/* The floating save buttons sit bottom right, clear of the page title buttons. */
html[data-theme] .content-wrapper .sticky-save-bar { top: auto; bottom: 18px; }

/* Two-column pop-ups stack on tablets and narrow windows, so nothing is squeezed. */
@media screen and (max-width: 991px) {
    html[data-theme] .modal-body > .row > :is(.col-md-8,.col-md-4,.col-md-7,.col-md-5) { width: 100%; }
}

.nav-toggle, .nav-scrim { display: none; }
@media screen and (max-width: 768px) {
    html[data-theme] .content-wrapper { margin-left: 0; padding: 1rem .8rem 5.5rem; }

    /* Round menu button within thumb reach */
    html[data-theme] .nav-toggle {
        display: flex; align-items: center; justify-content: center; position: fixed; z-index: 1046;
        left: 14px; bottom: calc(14px + env(safe-area-inset-bottom)); width: 52px; height: 52px;
        border: 0; border-radius: 50%; color: #fff; font-size: 1.5rem;
        background: linear-gradient(135deg, #f06b74, #eb6534); box-shadow: 0 10px 26px rgba(0,0,0,.35);
    }
    html[data-theme] .nav-scrim.show { display: block; position: fixed; inset: 0; z-index: 1040; background: rgba(11,9,9,.6); }

    /* The menu becomes a drawer: icon and name on each row, sections open underneath */
    html[data-theme] .sidebar.sidebar {
        top: 0; left: 0; bottom: 0; height: auto; max-height: none; width: min(280px, 84vw); max-width: none;
        border-radius: 0 20px 20px 0; z-index: 1045; overflow: hidden;
        transform: translateX(-105%); visibility: hidden; transition: transform .25s ease, visibility .25s;
    }
    html[data-theme] .sidebar.sidebar.mobile-open { transform: none; visibility: visible; }
    html[data-theme] .sidebar .rail-nav { flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; }
    html[data-theme] .sidebar .rail-footer { padding-bottom: 76px; max-height: 45vh; overflow-y: auto; }
    html[data-theme] .sidebar .rail-item { width: 100%; height: auto; }
    html[data-theme] .sidebar .rail-link {
        flex-direction: row; justify-content: flex-start; gap: .8rem; width: auto; min-height: 46px; padding: .5rem 1.1rem;
    }
    html[data-theme] .sidebar .rail-link i { font-size: 1.15rem; width: 1.4rem; text-align: center; }
    html[data-theme] .sidebar .rail-label { font-size: .9rem; text-align: left; max-width: none; }
    html[data-theme] .sidebar .rail-item.has-flyout > .rail-link { cursor: pointer; }
    html[data-theme] .sidebar .rail-item.has-flyout > .rail-link::after {
        content: "\F282"; font-family: "bootstrap-icons"; margin-left: auto; opacity: .6; font-size: .75rem;
    }
    html[data-theme] .sidebar .rail-item.is-open > .rail-link::after { transform: rotate(180deg); }
    html[data-theme] .sidebar .rail-flyout { display: none !important; }
    html[data-theme] .sidebar .rail-item.is-open > .rail-flyout {
        display: block !important; position: static !important; width: auto; min-width: 0; max-height: none;
        margin: 2px 10px 6px; box-shadow: none; animation: none;
    }
    html[data-theme] .sidebar .flyout-link { padding-top: .6rem; padding-bottom: .6rem; }

    /* Pages: let header buttons and tabs wrap or swipe instead of being cut off */
    html[data-theme] .content-wrapper .d-flex.gap-2, html[data-theme] .content-wrapper .d-flex.gap-3,
    html[data-theme] .content-wrapper .dash-hero-stats, html[data-theme] .content-wrapper .iq-header-actions { flex-wrap: wrap; }
    html[data-theme] .content-wrapper .nav-tabs, html[data-theme] .content-wrapper .branch-tabs {
        flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden;
    }
    html[data-theme] .content-wrapper .nav-tabs .nav-link, html[data-theme] .content-wrapper .branch-tab { white-space: nowrap; }
    html[data-theme] .content-wrapper .table-responsive,
    html[data-theme] .content-wrapper :is(.card, .card-body):has(> table) { overflow-x: auto; }
    html[data-theme] .content-wrapper img, html[data-theme] .content-wrapper canvas { max-width: 100%; }

    /* Side-by-side layouts with fixed columns stack into one */
    html[data-theme] .content-wrapper [style*="grid-template-columns"][style*="px"]:not([style*="minmax"]),
    html[data-theme] .content-wrapper [style*="grid-template-columns:1fr 1fr"],
    html[data-theme] .content-wrapper [style*="grid-template-columns: 1fr 1fr"],
    html[data-theme] :is(.m-grid, .det-grid) { grid-template-columns: minmax(0, 1fr) !important; }
    html[data-theme] .content-wrapper select { max-width: 100%; }

    /* Page titles and their buttons go onto separate lines */
    html[data-theme] .content-wrapper .d-flex.justify-content-between.align-items-center { flex-wrap: wrap; row-gap: .6rem; }
    html[data-theme] .content-wrapper h2 { font-size: 1.25rem; overflow-wrap: anywhere; }

    /* Product editor: save bar along the bottom, sections as a swipeable strip */
    html[data-theme] .content-wrapper .sticky-save-bar {
        top: auto; bottom: calc(14px + env(safe-area-inset-bottom)); left: 76px; right: 12px; animation: none;
    }
    html[data-theme] .content-wrapper .sticky-save-bar .btn { flex: 1 1 0; min-height: 52px; padding: .5rem; white-space: nowrap; }
    html[data-theme] .content-wrapper .sidebar-nav { position: static; padding: .5rem; margin-bottom: .8rem; }
    html[data-theme] .content-wrapper .sidebar-nav .nav { flex-direction: row !important; flex-wrap: nowrap; overflow-x: auto; gap: .35rem; }
    html[data-theme] .content-wrapper .sidebar-nav .nav-link { white-space: nowrap; margin: 0; padding: .55rem .8rem; }

    /* 16px stops phones zooming in when a field is tapped */
    html[data-theme] :is(input:not([type=checkbox]):not([type=radio]), select, textarea) { font-size: 16px !important; }
}
@media (prefers-reduced-motion: reduce) { html[data-theme] * { transition: none !important; } }
}
</style>
<script>
    // Charts take their text and grid colours from the theme they are drawn in.
    (function () {
        var chart;
        Object.defineProperty(window, 'Chart', {
            configurable: true,
            get: function () { return chart; },
            set: function (value) {
                chart = value;
                if (document.documentElement.dataset.theme === 'dark' && value && value.defaults) {
                    value.defaults.color = '#bdb4b5';
                    value.defaults.borderColor = 'rgba(184,168,169,.16)';
                    // Pages that name their own pale gridlines get the soft dark ones instead.
                    value.register({ id: 'darkGrid', beforeInit: function (c) {
                        var scales = (c.config.options && c.config.options.scales) || {};
                        Object.keys(scales).forEach(function (key) {
                            var grid = scales[key].grid;
                            if (grid && grid.color) grid.color = 'rgba(184,168,169,.12)';
                        });
                    } });
                }
            }
        });
    })();
</script>
