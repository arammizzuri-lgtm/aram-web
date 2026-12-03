<style>
@import url('https://fonts.googleapis.com/css2?family=Bebas+Neue&display=swap');

/* ───────── The glass (2026 brand, v1.5) ─────────
   The admin in the Index menu's glass: panes of smoked glass over a Night
   ground lit in gold, Bebas headlines, Montserrat everything else. The
   tokens are used by the custom pages too (Project grid). */
:root {
    --am-night: #12100E;
    --am-glass: rgba(29, 26, 23, .46);
    --am-glass-2: rgba(242, 239, 232, .05);
    --am-solid: #1D1A17;
    --am-edge: rgba(242, 239, 232, .12);
    --am-ink: #F2EFE8;
    --am-sub: #ABA498;
    --am-gold: #E8B834;
    --am-blur: blur(24px) saturate(160%);
    --am-shadow: 0 24px 60px -24px rgba(0, 0, 0, .7);
    --am-radius: 20px;
}
/* the ground: Night, a gold dawn at the top corner, warm earth below, a faint drawing grid */
html { background: var(--am-night); }
.fi-body, .fi-simple-layout { background: transparent !important; }
.fi-body::before, .fi-simple-layout::before {
    content: ""; position: fixed; inset: 0; z-index: -1; pointer-events: none;
    background:
        radial-gradient(60% 55% at 8% -10%, rgba(232, 184, 52, .22), transparent 60%),
        radial-gradient(50% 50% at 100% 0%, rgba(138, 98, 18, .16), transparent 65%),
        radial-gradient(70% 60% at 85% 110%, rgba(122, 86, 52, .22), transparent 60%),
        radial-gradient(40% 40% at 30% 85%, rgba(232, 184, 52, .07), transparent 70%),
        linear-gradient(rgba(242, 239, 232, .022) 1px, transparent 1px) 0 0 / 48px 48px,
        linear-gradient(90deg, rgba(242, 239, 232, .022) 1px, transparent 1px) 0 0 / 48px 48px,
        var(--am-night);
}
.fi-body { color: var(--am-ink); }

/* the panes */
.fi-body :is(.fi-section:not(.fi-section-not-contained):not(.fi-aside),
    .fi-section:not(.fi-section-not-contained).fi-aside > .fi-section-content-ctn,
    .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-tabs:not(.fi-contained), .fi-sc-tabs.fi-contained,
    .fi-sc-wizard.fi-contained, .fi-empty-state:not(.fi-empty-state-not-contained), .fi-callout,
    .fi-fo-table-repeater > table, .fi-in-table-repeatable > table, .fi-wi-chart .fi-section,
    .aram-card, .am-pane),
.fi-simple-main {
    background-color: var(--am-glass) !important;
    -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur);
    border-radius: var(--am-radius);
    --tw-ring-color: var(--am-edge) !important;
    box-shadow: inset 0 0 0 1px var(--am-edge), inset 0 1px 0 rgba(255, 255, 255, .06), var(--am-shadow);
}
.fi-body .fi-ta-ctn { overflow: hidden; }
.fi-body .fi-ta-content-ctn .fi-ta-content .fi-ta-record { background-color: transparent; }
/* a pane inside a pane stays a single sheet of glass */
.fi-body :is(.fi-section, .fi-ta-ctn, .am-pane) :is(.fi-section:not(.fi-section-not-contained):not(.fi-aside), .fi-ta-ctn) {
    background-color: var(--am-glass-2) !important; -webkit-backdrop-filter: none; backdrop-filter: none; box-shadow: inset 0 0 0 1px var(--am-edge); border-radius: 14px;
}
.fi-body .fi-section-content-ctn, .fi-body .fi-section:not(.fi-section-not-contained):not(.fi-aside).fi-secondary { background-color: transparent; }
.fi-body .fi-wi-stats-overview-stat { transition: transform .3s cubic-bezier(.16,1,.3,1), box-shadow .3s; }
.fi-body .fi-wi-stats-overview-stat:hover { transform: translateY(-3px); box-shadow: inset 0 0 0 1.5px var(--am-gold), var(--am-shadow); }
.fi-body .fi-wi-stats-overview-stat-value { font: 400 2.6rem/1 'Bebas Neue', sans-serif; letter-spacing: .01em; }

/* what floats: menus, search results, notices, pop-ups — thicker glass, so the words under them do not show through */
.fi-body :is(.fi-dropdown-panel, .fi-global-search-results-ctn, .fi-no-notification:not(.fi-inline), .fi-fo-date-time-picker-panel, .fi-select-input .fi-select-input-search-ctn),
.fi-modal > .fi-modal-window-ctn > .fi-modal-window {
    background-color: rgba(29, 26, 23, .84) !important;
    -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur);
    --tw-ring-color: var(--am-edge) !important;
}
.fi-modal > .fi-modal-window-ctn > .fi-modal-window { border-radius: var(--am-radius); box-shadow: inset 0 0 0 1px var(--am-edge), 0 40px 90px -30px rgba(0, 0, 0, .85); }
.fi-modal.fi-modal-slide-over > .fi-modal-window-ctn > .fi-modal-window { border-radius: var(--am-radius) 0 0 var(--am-radius); }
.fi-modal :is(.fi-modal-header, .fi-modal-footer) { background-color: transparent !important; }
.fi-modal-close-overlay { background: rgba(10, 9, 8, .55) !important; -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
.fi-sc-actions.fi-sticky .fi-ac { background-color: rgba(29, 26, 23, .82) !important; -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur); }

/* the bars: the sidebar and the top bar, glass along the edge of the page */
.fi-body .fi-sidebar { background-color: rgba(18, 16, 14, .5) !important; -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur); box-shadow: inset -1px 0 0 var(--am-edge); }
[dir="rtl"] .fi-body .fi-sidebar { box-shadow: inset 1px 0 0 var(--am-edge); }
.fi-body .fi-sidebar-header, .fi-body .fi-topbar { background-color: rgba(18, 16, 14, .45) !important; -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur); --tw-ring-color: var(--am-edge) !important; box-shadow: inset 0 -1px 0 var(--am-edge); }
.fi-body .fi-sidebar .fi-logo, .fi-body .fi-topbar .fi-logo { font: 400 1.65rem/1 'Bebas Neue', sans-serif !important; letter-spacing: .03em; color: var(--am-ink) !important; }
.fi-body .fi-sidebar-group-label { font-size: 11px; font-weight: 600; letter-spacing: .16em; text-transform: uppercase; color: var(--am-sub); }
.fi-body .fi-sidebar-item-btn { border-radius: 12px; transition: background-color .15s, box-shadow .15s; }
.fi-body .fi-sidebar-item-btn:hover { background-color: var(--am-glass-2); }
.fi-body .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background-color: rgba(232, 184, 52, .12); box-shadow: inset 0 0 0 1px rgba(232, 184, 52, .4); }
.fi-body .fi-sidebar-item.fi-active > .fi-sidebar-item-btn :is(.fi-sidebar-item-label, .fi-sidebar-item-icon) { color: var(--am-gold); }

/* the words: Bebas headlines on the v1.5 scale, gold Montserrat labels */
.fi-body .fi-header-heading { font: 400 clamp(2.4rem, 3.4vw, 3.4rem)/.95 'Bebas Neue', sans-serif; letter-spacing: .01em; color: var(--am-ink); }
.fi-body .fi-header-subheading { color: var(--am-sub); }
.fi-body .fi-section-header-heading { font-weight: 600; letter-spacing: .01em; }
.fi-body .fi-breadcrumbs-item-label { font-size: 11px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; }
.fi-body .fi-modal-heading { font: 400 1.9rem/1 'Bebas Neue', sans-serif; letter-spacing: .01em; }

/* fields: a clear pane, gold when in use */
.fi-body .fi-input-wrp { background-color: rgba(242, 239, 232, .05) !important; border-radius: 12px; --tw-ring-color: var(--am-edge) !important; box-shadow: inset 0 0 0 1px var(--am-edge); transition: box-shadow .15s; }
.fi-body .fi-input-wrp:focus-within { box-shadow: inset 0 0 0 1.5px var(--am-gold), 0 0 0 4px rgba(232, 184, 52, .12); }
.fi-body .fi-btn { border-radius: 12px; }
.fi-body .fi-btn.fi-color-primary:not(.fi-outlined) { color: #1D1A17; box-shadow: 0 10px 26px -12px rgba(232, 184, 52, .7); }

/* tables: the rows on the glass, a warm wash under the pointer */
.fi-body .fi-ta-table > thead > tr { background-color: rgba(242, 239, 232, .03) !important; }
.fi-body .fi-ta-header-cell-label { font-size: 11px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--am-sub); }
.fi-body .fi-ta-row:hover, .fi-body .fi-ta-record:hover { background-color: rgba(232, 184, 52, .05) !important; }
.fi-body .fi-ta-table :is(thead, tbody, tr) { --tw-divide-opacity: 1; border-color: var(--am-edge); }
.fi-body .fi-ta-table > tbody { --tw-divide-color: var(--am-edge); }
.fi-body .fi-pagination-item-btn { border-radius: 10px; }

/* glass would let a moving map show through on phones and costs them battery: there the panes are solid */
@media (prefers-reduced-transparency: reduce), (hover: none) and (pointer: coarse) {
    .fi-body :is(.fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-tabs, .aram-card, .am-pane, .fi-sidebar, .fi-topbar, .fi-sidebar-header, .fi-dropdown-panel, .fi-global-search-results-ctn),
    .fi-modal > .fi-modal-window-ctn > .fi-modal-window, .fi-simple-main {
        -webkit-backdrop-filter: none !important; backdrop-filter: none !important;
    }
    .fi-body :is(.fi-section:not(.fi-section-not-contained):not(.fi-aside), .fi-ta-ctn, .fi-wi-stats-overview-stat, .aram-card, .am-pane, .fi-dropdown-panel),
    .fi-modal > .fi-modal-window-ctn > .fi-modal-window, .fi-simple-main { background-color: var(--am-solid) !important; }
    .fi-body :is(.fi-sidebar, .fi-topbar, .fi-sidebar-header) { background-color: #161412 !important; }
}

/* ───────── Login page ───────── */
.fi-simple-main { padding-block: 2.5rem; }
.fi-simple-header { text-align: center; border: none !important; }
.aram-eyebrow { display: block; font-size: 11px; letter-spacing: .32em; text-transform: uppercase; color: var(--am-gold); font-weight: 600; margin-bottom: .85rem; }
.aram-brand { display: block; font: 400 3.4rem/.9 'Bebas Neue', sans-serif; letter-spacing: .02em; color: var(--am-ink); }
.aram-brand::after { content: ''; display: block; width: 56px; height: 3px; margin: 1rem auto 0; background: var(--am-gold); clip-path: polygon(6px 0, 100% 0, calc(100% - 6px) 100%, 0 100%); }
.aram-sub { color: var(--am-sub); font-size: .9rem; letter-spacing: .02em; }

/* ───────── Dashboard greeting ───────── */
.aram-hero {
    display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; flex-wrap: wrap;
    padding: 1.6rem 1.85rem; border-radius: 1rem;
    background: radial-gradient(120% 180% at 0% 0%, rgba(232, 184, 52, .16), transparent 45%), var(--am-glass);
    -webkit-backdrop-filter: var(--am-blur); backdrop-filter: var(--am-blur); border-radius: var(--am-radius);
    box-shadow: inset 0 0 0 1px rgba(232, 184, 52, .28), inset 0 1px 0 rgba(255, 255, 255, .06), var(--am-shadow);
}
.aram-hero__eyebrow { font-size: 0.72rem; letter-spacing: 0.18em; text-transform: uppercase; color: #C99A2E; margin: 0 0 0.4rem; }
.aram-hero__title { font: 400 3rem/.95 'Bebas Neue', sans-serif; letter-spacing: .01em; color: var(--am-ink); margin: 0; }
.aram-hero__sub { color: #9a9a9a; margin: 0.45rem 0 0; font-size: 0.92rem; }
.aram-hero__cta {
    display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap;
    padding: 0.62rem 1.15rem; border-radius: 0.6rem; font-weight: 600; font-size: 0.88rem;
    color: #0a0a0a; background: #E8B834; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease;
}
.aram-hero__cta:hover { transform: translateY(-1px); box-shadow: 0 10px 26px -8px rgba(232,184,52, 0.5); }

/* ───────── Recent-messages card ───────── */
.aram-card { padding: 1.2rem 1.35rem; height: 100%; }
.aram-card__head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.3rem; }
.aram-card__title { font-size: 0.95rem; font-weight: 600; color: #ededed; margin: 0; }
.aram-card__link { font-size: 0.8rem; color: #C99A2E; text-decoration: none; }
.aram-card__link:hover { color: #E8B834; }
.aram-msg { display: flex; align-items: flex-start; gap: 0.7rem; padding: 0.7rem 0.15rem; border-top: 1px solid rgba(255, 255, 255, 0.05); text-decoration: none; }
.aram-msg__dot { width: 8px; height: 8px; border-radius: 50%; background: #E8B834; margin-top: 0.45rem; flex: none; box-shadow: 0 0 8px rgba(232,184,52, 0.6); }
.aram-msg__dot.is-read { background: #444; box-shadow: none; }
.aram-msg__body { display: flex; flex-direction: column; min-width: 0; }
.aram-msg__name { color: #e7e7e7; font-weight: 500; font-size: 0.9rem; transition: color .15s; }
.aram-msg__meta { color: #888; font-size: 0.78rem; }
.aram-msg__empty { color: #888; font-size: 0.86rem; padding: 0.9rem 0 0.3rem; }

/* ───────── Needs attention: what is waiting, each a click away ───────── */
.aram-todo__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 0.6rem; margin-top: 0.7rem; }
.aram-todo__item {
    display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 0.9rem; border-radius: 0.7rem;
    border: 1px solid rgba(255, 255, 255, 0.07); background: rgba(255, 255, 255, 0.02); text-decoration: none;
    transition: border-color .15s, background .15s;
}
.aram-todo__item:hover { border-color: rgba(232,184,52, 0.5); background: rgba(232,184,52, 0.05); }
.aram-todo__num { font-size: 1.45rem; font-weight: 600; line-height: 1; color: #E8B834; font-variant-numeric: tabular-nums; }
.aram-todo__label { flex: 1; min-width: 0; font-size: 0.84rem; line-height: 1.3; color: #d8d8d8; }
.aram-todo__go { color: #666; transition: color .15s, transform .15s; }
.aram-todo__item:hover .aram-todo__go { color: #E8B834; transform: translateX(2px); }

/* ───────── Settings pages: the form and its save row ───────── */
.aram-form { display: flex; flex-direction: column; gap: 1.5rem; }
.aram-form-actions { display: flex; align-items: center; justify-content: flex-end; gap: 1rem; flex-wrap: wrap; }
.aram-form-actions__note { font-size: 0.85rem; color: #8c8c8c; }

/* ───────── Site content: search, parts of the site, sections ───────── */
.aram-sc-bar { display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
.aram-sc-search { flex: 1 1 18rem; }
.aram-sc-sections { display: flex; flex-wrap: wrap; gap: 0.45rem; }
.aram-sc-chip {
    padding: 0.38rem 0.8rem; border-radius: 999px; font-size: 0.84rem; text-decoration: none;
    color: #bdbdbd; border: 1px solid rgba(255, 255, 255, 0.1); transition: border-color .15s, color .15s;
}
.aram-sc-chip:hover { color: #f4f1ea; border-color: rgba(232,184,52, 0.45); }
.aram-sc-chip.is-active { color: #0a0a0a; background: #E8B834; border-color: #E8B834; font-weight: 600; }
.aram-sc-hit {
    display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.2rem 1rem;
    padding: 0.8rem 0.15rem; border-top: 1px solid rgba(255, 255, 255, 0.05); text-decoration: none;
}
.aram-sc-hit:hover .aram-sc-hit__label { color: #E8B834; }
.aram-sc-hit__where { grid-column: 1 / -1; font-size: 0.7rem; letter-spacing: 0.12em; text-transform: uppercase; color: #C99A2E; }
.aram-sc-hit__label { grid-column: 1 / -1; color: #e7e7e7; font-weight: 500; font-size: 0.92rem; transition: color .15s; }
.aram-sc-hit__val { font-size: 0.82rem; line-height: 1.45; color: #9a9a9a; min-width: 0; overflow-wrap: anywhere; }
.aram-sc-hit__val b { font-size: 0.68rem; color: #666; margin-inline-end: 0.35rem; }
.aram-sc-hit__gap { color: #f59e0b; font-style: normal; }
@media (max-width: 760px) { .aram-sc-hit { grid-template-columns: 1fr; } }
/* Lists on a phone: a tap on the row opens the record, so the buttons at its end give their width back. */
@media (max-width: 767.98px) {
    .am-tap-rows td.fi-ta-cell:has(> .fi-ta-actions), .am-tap-rows th.fi-ta-actions-header-cell { display: none; }
}
/* the text a search result opened: brought into view and marked for a moment */
.aram-sc-field { scroll-margin-top: 6rem; }
.aram-sc-field:target { animation: aram-sc-flash 2.4s ease-out; border-radius: 0.5rem; }
@keyframes aram-sc-flash { 0%, 40% { box-shadow: 0 0 0 3px rgba(232,184,52, 0.55); } 100% { box-shadow: 0 0 0 3px transparent; } }

/* ───────── Insight tables (most viewed projects, traffic sources) ───────── */
.aram-card__note { font-size: 0.75rem; color: #777; }
.aram-card__foot { margin-top: 0.9rem; font-size: 0.74rem; line-height: 1.5; color: #777; }
.aram-card__foot code { color: #C99A2E; font-size: 0.72rem; }
.aram-stat-table { width: 100%; border-collapse: collapse; margin-top: 0.6rem; font-size: 0.86rem; }
.aram-stat-table th { text-align: left; font-weight: 500; font-size: 0.72rem; letter-spacing: 0.04em; text-transform: uppercase; color: #777; padding: 0.35rem 0.4rem 0.55rem; }
.aram-stat-table td { padding: 0.6rem 0.4rem; border-top: 1px solid rgba(255, 255, 255, 0.05); vertical-align: top; color: #d8d8d8; }
.aram-stat-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; width: 1%; }
.aram-stat-table td.is-good { color: #4ecb71; font-weight: 600; }
.aram-stat-table__name { display: block; color: #e7e7e7; font-weight: 500; text-decoration: none; }
a.aram-stat-table__name:hover { color: #E8B834; }
.aram-stat-table__sub { display: block; margin-top: 0.25rem; font-size: 0.74rem; color: #777; }
.aram-bar { display: block; height: 4px; margin-top: 0.4rem; border-radius: 4px; background: rgba(255, 255, 255, 0.05); overflow: hidden; }
.aram-bar > span { display: block; height: 100%; border-radius: 4px; background: linear-gradient(90deg, #C99A2E, #E8B834); }
</style>
