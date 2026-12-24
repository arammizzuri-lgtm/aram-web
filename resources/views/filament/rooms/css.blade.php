{{-- The client rooms in the admin: the cards of the list, and the workspace of
     one room. Glass and gold from filament/brand-css; the room's own mark is
     the dimension line with a tick at each stage, as on the client's home. --}}
@once
<style>
@import url('/fonts/brand-fonts.css');
/* the clients' names are mostly Kurdish: in the brand's own Kurdish letters, and at the left with the rest of the line */
.fi-resource-client-rooms { font-family: Montserrat, 'Noto Kufi Arabic', sans-serif; }
.fi-resource-client-rooms :is(.rw-h, .fi-header-heading, .fi-modal-heading) { font-family: 'Bebas Neue', 'Noto Kufi Arabic', sans-serif; }
.fi-resource-client-rooms :is(h1, b, span, a, .fi-ta-cell *)[dir="auto"] { text-align: left; }
.rw-sub { font-size: .85rem; line-height: 1.5; color: var(--am-sub); }
.rw-sub a:hover, .rw-more:hover { color: var(--am-gold); }
.rw-h { font: 400 1.7rem/1 'Bebas Neue', sans-serif; letter-spacing: .01em; color: var(--am-ink); }
.rw-h b { margin-inline-start: 6px; font: 600 .85rem/1 Montserrat, sans-serif; color: var(--am-sub); font-variant-numeric: tabular-nums; }
.rw-pill { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 999px; font-size: .75rem; font-weight: 600; color: var(--am-ink); background: rgba(242, 239, 232, .1); }
.rw-pill.is-you { color: #1D1A17; background: var(--am-gold); }
.rw-pill.is-off { color: #ffb3ba; background: rgba(206, 17, 38, .22); }

/* ── the list's cards ── */
.fi-resource-list-records-page.fi-resource-client-rooms .fi-ta-record { overflow: hidden; padding: 0; border-radius: 14px; box-shadow: inset 0 0 0 1px var(--am-edge); }
.fi-resource-list-records-page.fi-resource-client-rooms .fi-ta-record :is(.fi-ta-record-content-ctn, .fi-ta-record-content) { padding: 0; }
.rw-card { display: flex; flex-direction: column; height: 100%; }
.rw-card__photo { display: block; width: 100%; aspect-ratio: 16 / 8; object-fit: cover; }
/* no photo yet: drawing paper */
span.rw-card__photo { background: linear-gradient(rgba(232, 184, 52, .1) 1px, transparent 1px) 0 -1px / 24px 24px, linear-gradient(90deg, rgba(232, 184, 52, .1) 1px, transparent 1px) -1px 0 / 24px 24px, var(--am-glass-2); }
.rw-card__body { display: flex; flex: 1; flex-direction: column; gap: 3px; padding: 14px 16px 16px; }
.rw-card__name { font-size: 1.05rem; font-weight: 600; color: var(--am-ink); }
.rw-card__bar { display: block; height: 3px; margin: 12px 0 5px; background: rgba(242, 239, 232, .14); }
.rw-card__bar i { display: block; height: 100%; background: var(--am-gold); }
.rw-card__pills { display: flex; flex-wrap: wrap; gap: 6px; margin-top: auto; padding-top: 12px; }

/* no page picker under a list of one page */
.fi-resource-client-rooms .fi-pagination:not(:has(.fi-pagination-items)) { display: none; }
.rw-face { display: block; width: 44px; height: 44px; margin: 8px 0; border-radius: 6px; color: var(--am-sub); background: center / cover var(--am-glass-2); box-shadow: inset 0 0 0 1px var(--am-edge); }
.rw-face svg { width: 100%; height: 100%; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

/* on a phone each row is a card (Filament stacks its cells): its name, its picture in the corner, then one line for each thing that is there */
@media (max-width: 639px) {
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr:not(.fi-ta-group-header-row) { padding-block: 13px 9px; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell:has(> .fi-ta-cell-label) { display: grid; grid-template-columns: 92px minmax(0, 1fr); gap: 0 12px; align-items: baseline; padding-block: 3px; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell > .fi-ta-cell-label { padding: 0; font-size: .8rem; font-weight: 500; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell:has(> .fi-ta-cell-label):is(:first-child, .fi-ta-cell-face + *, .fi-ta-cell-preview + *) { display: block; padding-bottom: 6px; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell:is(:first-child, .fi-ta-cell-face + *, .fi-ta-cell-preview + *) { & > .fi-ta-cell-label { display: none; } & .fi-ta-text-item { font-size: .95rem; font-weight: 600; } }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell:is(.fi-ta-cell-face, .fi-ta-cell-preview) { position: absolute; top: 11px; inset-inline-end: 0; padding-bottom: 0; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell-face + * { padding-inline-end: 72px; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell-preview + * { padding-inline-end: 104px; }
    .fi-resource-client-rooms .fi-ta-table-stacked-on-mobile > tbody > tr > .fi-ta-cell:has(.fi-ta-placeholder):not(.fi-ta-cell-last-seen-at) { display: none; }
    .fi-resource-client-rooms .rw-face { margin: 0; }
}

/* ── the head of a room ── */
.rw-head { padding: 18px 22px; }
.rw-head__top { display: flex; flex-wrap: wrap; align-items: center; gap: 14px 20px; }
.rw-head__photo { width: 150px; height: 100px; border-radius: 12px; object-fit: cover; }
.rw-head__who { flex: 1 1 260px; min-width: 0; }
.rw-head__who .fi-header-heading { margin: 6px 0 4px; overflow-wrap: anywhere; }
.rw-head__who .rw-sub { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; }
.rw-head__who .rw-sub a { font-weight: 600; color: var(--am-ink); }
.rw-dim { display: flex; margin-top: 16px; padding-inline: 8px; overflow-x: auto; scrollbar-width: none; }
.rw-dim button { position: relative; flex: var(--w, 1) 1 0; min-width: 118px; padding: 34px 10px 6px 0; text-align: start; border-radius: 6px; }
.rw-dim button::before { content: ""; position: absolute; inset-inline: 0; top: 17px; height: 2px; background: rgba(242, 239, 232, .24); }
.rw-dim button.is-done::before { background: var(--am-ink); }
.rw-dim button i { position: absolute; inset-inline-start: 0; top: 14px; width: var(--p); height: 8px; background: var(--am-gold); }
.rw-dim button u { position: absolute; inset-inline-start: 0; top: 4px; width: 1px; height: 28px; background: rgba(242, 239, 232, .4); }
.rw-dim button u::after { content: ""; position: absolute; left: -8px; top: 12.5px; width: 17px; height: 3px; background: var(--am-ink); transform: rotate(-45deg); }
.rw-dim button u.is-end { inset-inline: auto 0; }
.rw-dim b { display: block; font-size: .85rem; font-weight: 500; color: var(--am-sub); overflow-wrap: anywhere; }
.rw-dim small { display: block; font-size: .75rem; color: var(--am-sub); }
.rw-dim .is-now b { font-weight: 600; color: var(--am-ink); }
.rw-dim .is-late small { color: #ff9aa4; }
.rw-dim button:hover b { color: var(--am-gold); }
.rw-dim button:focus-visible, .rw-add button:focus-visible, .rw-row button:focus-visible, .rw-row a:focus-visible { outline: 2px solid var(--am-gold); outline-offset: 2px; }
@media (max-width: 767px) {
    .rw-head { padding: 14px 16px; }
    .rw-head__top { gap: 12px; }
    .rw-head__photo { width: 64px; height: 64px; }
    .rw-head__who { flex: 1 1 0; }
    .rw-head__who .fi-header-heading { margin-top: 0; }
    .rw-head .fi-breadcrumbs, .rw-head.is-in .rw-dim { display: none; }
    .rw-head .fi-ac { flex-wrap: nowrap; width: 100%; }
    .rw-head .fi-ac > :last-child { margin-inline-start: auto; }
}

/* ── the side menu ── */
.fi-resource-edit-record-page.fi-resource-client-rooms .fi-sc-tabs.fi-vertical { align-items: flex-start; gap: 20px; }
.fi-resource-edit-record-page.fi-resource-client-rooms .fi-sc-tabs.fi-vertical > .fi-tabs { position: sticky; top: 84px; flex: none; width: 212px; }
.fi-resource-edit-record-page.fi-resource-client-rooms .fi-sc-tabs.fi-vertical > .fi-sc-tabs-tab.fi-active { min-width: 0; margin-inline-start: 0; }
.fi-resource-edit-record-page.fi-resource-client-rooms .fi-tabs-item > .fi-badge { margin-inline-start: auto; }
@media (max-width: 1023px) {
    .fi-resource-edit-record-page.fi-resource-client-rooms .fi-sc-tabs.fi-vertical { flex-direction: column; align-items: stretch; }
    .fi-resource-edit-record-page.fi-resource-client-rooms .fi-sc-tabs.fi-vertical > .fi-tabs { top: 72px; z-index: 10; flex-direction: row; width: 100%; overflow: auto hidden; scrollbar-width: none; }
}

/* ── the overview ── */
.rw-over { display: grid; gap: 20px; }
.rw-add { display: grid; grid-template-columns: repeat(9, minmax(0, 1fr)); gap: 10px 8px; }
.rw-add .rw-h { grid-column: 1 / -1; }
.rw-add button { display: flex; flex-direction: column; align-items: center; gap: 7px; padding: 13px 4px 11px; border-radius: 14px; font-size: .8rem; font-weight: 500; color: var(--am-ink); background: var(--am-glass-2); box-shadow: inset 0 0 0 1px var(--am-edge); transition: box-shadow .15s, background-color .15s; }
.rw-add button:hover { background: rgba(232, 184, 52, .1); box-shadow: inset 0 0 0 1.5px var(--am-gold); }
.rw-add svg { width: 22px; height: 22px; color: var(--am-gold); }
.rw-cols { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; align-items: start; }
@media (min-width: 1280px) { .rw-cols { grid-template-columns: minmax(0, 1fr) 300px; } }
.rw-stack { display: grid; gap: 20px; min-width: 0; }
.rw-pane { padding: 20px 22px; }
.rw-pane__top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; }
.rw-more { font-size: .82rem; font-weight: 600; color: var(--am-sub); }
.rw-row { position: relative; display: flex; flex-wrap: wrap; align-items: flex-start; gap: 10px 16px; padding: 14px 0; border-top: 1px solid var(--am-edge); }
/* its icon or number stands beside it all: buttons that wrap start where the words do */
.rw-row:has(> svg), .rw-steps .rw-row { padding-inline-start: 34px; }
@media (max-width: 767px) {
    .rw-add { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .rw-pane { padding: 18px 16px; }
    .rw-row:has(> svg), .rw-steps .rw-row { padding-inline-start: 30px; }
}
:is(.rw-h, .rw-pane__top) + .rw-row, .rw-row:first-child { border-top: 0; }
.rw-row:last-child { padding-bottom: 0; }
.rw-row > svg { position: absolute; inset-inline-start: 0; top: 15px; width: 20px; height: 20px; color: var(--am-sub); }
.rw-row__text { flex: 1 1 240px; min-width: 0; }
.rw-row__text > :is(b, q) { width: fit-content; }
.rw-row__text > b { display: block; font-size: .92rem; font-weight: 500; line-height: 1.45; color: var(--am-ink); overflow-wrap: anywhere; }
.rw-row__text > q { display: block; margin-top: 4px; font-size: .88rem; line-height: 1.55; color: var(--am-sub); quotes: none; white-space: pre-line; overflow-wrap: anywhere; }
.rw-row__text > small { display: block; margin-top: 3px; font-size: .76rem; color: var(--am-sub); }
.rw-row__shots { display: flex; gap: 6px; margin-top: 8px; }
.rw-row__shots img { width: 84px; height: 60px; border-radius: 8px; object-fit: cover; }
.rw-row__do { display: flex; flex-wrap: wrap; gap: 6px; }
.rw-calm { margin-top: 10px; font-size: .9rem; color: var(--am-sub); }
.rw-bar { display: block; height: 6px; margin: 12px 0 8px; background: rgba(242, 239, 232, .14); }
.rw-bar i { display: block; height: 100%; background: var(--am-gold); }
.rw-steps { counter-reset: s; margin-top: 6px; }
.rw-steps .rw-row { counter-increment: s; }
.rw-steps .rw-row::before { content: counter(s); position: absolute; inset-inline-start: 0; font: 400 1.35rem/1.1 'Bebas Neue', sans-serif; color: var(--am-gold); }
.rw-steps .rw-row.is-done::before { content: "✓"; font: 600 1rem/1.4 Montserrat, sans-serif; color: var(--am-sub); }
.rw-steps .rw-row.is-done b { color: var(--am-sub); }
</style>
@endonce
