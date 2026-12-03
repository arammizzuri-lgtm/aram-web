{{--
    Project Grid: the homepage's Selected Work (design 11, 2026-12-02).

    The rows below copy `.bp__g` in public/brand.css: three rows, dense column
    flow, cells 3 : 2, and every tile's footprint the size chosen on the
    project, or on Auto its place by the rhythm in ProjectGrid::RHYTHM
    (= SIZES in public/brand.js). Keep them in step, or this preview stops
    telling the truth.

    Everything is client-side until "Save grid", so dragging is instant and a
    mis-drag costs nothing (Ctrl+Z steps back). Moves made while a category is
    chosen only reorder that category's projects among their own places.
    wire:ignore keeps Livewire from patching the DOM out from under Alpine
    mid-drag.
--}}
<x-filament-panels::page>

    <style>
        .amg { --amg-cell: 198px; --amg-row: 132px; --amg-gap: 8px; }
        .amg__words { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .4rem 1.6rem; padding: 1.1rem 1.3rem; }
        .amg__word { display: flex; flex-direction: column; gap: .3rem; min-width: 0; background: none; border: 0; padding: 0; text-align: start; cursor: pointer; color: inherit; }
        .amg__w { font: 400 2rem/.9 'Bebas Neue', sans-serif; letter-spacing: .01em; color: transparent; -webkit-text-stroke: 1px var(--am-ink); transition: color .15s; }
        .amg__word.is-on .amg__w { color: var(--am-gold); -webkit-text-stroke: 0; }
        .amg__word:hover .amg__w { -webkit-text-stroke-color: var(--am-gold); }
        .amg__w sup { font: 600 11px/1 'Montserrat', sans-serif; color: var(--am-sub); -webkit-text-stroke: 0; margin-inline-start: .2rem; vertical-align: top; }
        .amg__lt { font-size: 11px; color: var(--am-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 14rem; }
        .amg__lt em { font-style: normal; color: var(--am-gold); font-weight: 600; }
        .amg__words-note { flex-basis: 100%; margin: .4rem 0 0; padding-top: .7rem; border-top: 1px solid var(--am-edge); font-size: 12px; color: var(--am-sub); line-height: 1.45; }
        .amg__words-note a { color: var(--am-gold); text-decoration: none; }
        .amg__words-note a:hover { text-decoration: underline; }

        .amg__bar { display: flex; flex-wrap: wrap; gap: .6rem .9rem; align-items: center; justify-content: space-between; margin: 1.1rem 0 .6rem; }
        .amg__group { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .amg__seg { display: inline-flex; padding: 3px; border-radius: 12px; background: var(--am-glass-2); box-shadow: inset 0 0 0 1px var(--am-edge); }
        .amg__seg button, .amg__btn { font: 600 12px/1 'Montserrat', sans-serif; padding: .55rem .8rem; border-radius: 9px; color: var(--am-sub); background: none; border: 0; cursor: pointer; white-space: nowrap; }
        .amg__seg button:hover, .amg__btn:hover:not(:disabled) { color: var(--am-ink); }
        .amg__seg button.is-on { background: var(--am-gold); color: #1D1A17; }
        .amg__btn { background: var(--am-glass-2); box-shadow: inset 0 0 0 1px var(--am-edge); }
        .amg__btn:disabled { opacity: .35; cursor: default; }
        .amg__btn.is-on, .amg__btn.is-on:hover { color: #1D1A17; background: var(--am-gold); box-shadow: none; }
        .amg__zoom { display: inline-flex; align-items: center; gap: .45rem; font-size: 12px; color: var(--am-sub); }
        .amg__zoom input { width: 110px; accent-color: #E8B834; }
        .amg__dirty { font-size: 12px; font-weight: 600; color: var(--am-gold); padding: .3rem .7rem; border-radius: 99px; background: rgba(232,184,52,.12); border: 1px solid rgba(232,184,52,.35); white-space: nowrap; }
        .amg__hint { font-size: 12.5px; color: var(--am-sub); line-height: 1.55; margin: 0 0 .7rem; }
        .amg__hint b { color: var(--am-ink); font-weight: 600; }
        .amg__note { font-size: 12.5px; color: var(--am-ink); margin: 0 0 .6rem; padding: .55rem .85rem; border-radius: 12px; background: rgba(232,184,52,.1); border: 1px solid rgba(232,184,52,.3); }
        .amg__note button { color: var(--am-gold); font-weight: 600; background: none; border: 0; cursor: pointer; padding: 0; margin-inline-start: .4rem; }

        /* layouts menu */
        .amg__menu { position: relative; }
        .amg__drop { position: absolute; z-index: 30; top: calc(100% + 6px); inset-inline-end: 0; width: 300px; padding: .8rem; border-radius: 16px; }
        .amg__drop-row { display: flex; align-items: center; gap: .4rem; padding: .35rem .2rem; border-bottom: 1px solid var(--am-edge); font-size: 13px; }
        .amg__drop-row > span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .amg__drop-row small { color: var(--am-sub); font-size: 11px; }
        .amg__drop input { flex: 1; min-width: 0; font-size: 13px; padding: .45rem .6rem; border-radius: 9px; background: var(--am-glass-2); border: 1px solid var(--am-edge); color: var(--am-ink); }
        .amg__drop p { margin: 0 0 .5rem; font-size: 12px; line-height: 1.45; color: var(--am-sub); }
        .amg__x { color: var(--am-sub); background: none; border: 0; cursor: pointer; font-size: 16px; padding: 0 .3rem; }
        .amg__x:hover { color: #f87171; }

        /* the selection: tools for every tile picked, and for one tile its photos */
        .amg__sel { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; padding: .7rem .9rem; margin-bottom: .7rem; border-radius: 16px; }
        .amg__sel-n { font-weight: 600; font-size: 13px; color: var(--am-ink); min-width: 10rem; }
        .amg__sel-n small { display: block; font-weight: 400; color: var(--am-sub); font-size: 11.5px; margin-top: 2px; }
        .amg__photos { flex-basis: 100%; display: flex; gap: 6px; overflow-x: auto; padding: 2px 0 4px; scrollbar-width: thin; }
        .amg__photo { flex: none; width: 92px; height: 62px; padding: 0; border-radius: 8px; overflow: hidden; border: 0; cursor: pointer; outline: 2px solid transparent; outline-offset: -2px; background: var(--am-glass-2); position: relative; }
        .amg__photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .amg__photo:hover { outline-color: rgba(232,184,52,.6); }
        .amg__photo.is-on { outline-color: #E8B834; }
        .amg__photo.is-on::after { content: "Cover"; position: absolute; left: 4px; bottom: 4px; font: 700 9px/1 'Montserrat', sans-serif; padding: 3px 5px; border-radius: 5px; background: #E8B834; color: #1D1A17; }

        /* the rows: as .bp__g on the homepage, at a smaller scale */
        .amg__frame { padding: 14px; overflow-x: auto; scrollbar-width: thin; }
        .amg.is-phone .amg__frame { width: 391px; max-width: 100%; margin-inline: auto; padding: 16px; border-radius: 34px; box-shadow: inset 0 0 0 7px rgba(10,9,8,.85), inset 0 0 0 8px var(--am-edge); }
        .amg.is-play .amg__frame { overflow-x: hidden; }
        .amg__rows { display: grid; grid-auto-flow: column dense; grid-template-rows: repeat(3, var(--amg-row)); grid-auto-columns: var(--amg-cell); gap: var(--amg-gap); width: max-content; }
        .amg__t { position: relative; overflow: hidden; border-radius: 10px; background: var(--am-glass-2); cursor: grab; user-select: none; outline: 2px solid transparent; outline-offset: -2px; transition: outline-color .15s, opacity .15s, transform .25s cubic-bezier(.16,1,.3,1); }
        .amg__t--L { grid-row: span 2; grid-column: span 2; }
        .amg__t--W { grid-column: span 2; }
        .amg__t:hover { outline-color: rgba(232,184,52,.7); transform: translateY(-2px); }
        .amg__t.is-sel { outline: 3px solid #E8B834; outline-offset: -3px; }
        .amg__t.is-sel::after { content: "✓"; position: absolute; z-index: 5; right: 6px; bottom: 6px; width: 20px; height: 20px; display: grid; place-items: center; border-radius: 50%; font: 700 12px/1 sans-serif; background: #E8B834; color: #1D1A17; }
        .amg__t.is-swap { outline: 3px dashed #E8B834; outline-offset: -3px; }
        .amg__t.is-dragging { opacity: .3; cursor: grabbing; }
        .amg__t.is-copy { opacity: .32; cursor: default; pointer-events: none; filter: grayscale(.7); }
        .amg.is-play .amg__t.is-copy { opacity: 1; filter: none; }
        .amg__img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .amg__scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,.78), rgba(0,0,0,.1) 55%, transparent 75%); }
        .amg__pos { position: absolute; top: 6px; inset-inline-start: 6px; z-index: 3; min-width: 22px; height: 20px; padding: 0 6px; display: grid; place-items: center; font: 600 11px/1 'Montserrat', sans-serif; border-radius: 99px; color: #F2EFE8; background: rgba(22,20,18,.55); border: 1px solid rgba(255,255,255,.18); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); }
        .amg__t--L .amg__pos, .amg__t--W .amg__pos { background: #E8B834; color: #1D1A17; border-color: #E8B834; }
        .amg__vis { position: absolute; z-index: 3; bottom: 6px; inset-inline-end: 6px; display: inline-flex; align-items: center; gap: 3px; padding: 2px 6px; border-radius: 99px; font: 600 10px/1.4 'Montserrat', sans-serif; color: #F2EFE8; background: rgba(22,20,18,.6); border: 1px solid rgba(255,255,255,.18); }
        .amg__vis svg { width: 11px; height: 11px; }
        .amg__t.is-sel .amg__vis { inset-inline-end: 32px; }
        .amg__body { position: absolute; inset-inline: 8px; bottom: 7px; z-index: 3; pointer-events: none; padding-inline-end: 46px; }
        .amg__name { font-size: 12px; font-weight: 600; color: #fff; line-height: 1.2; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .amg__t--L .amg__name { font: 400 22px/1 'Bebas Neue', sans-serif; letter-spacing: .01em; }
        .amg__meta { font-size: 11px; color: rgba(255,255,255,.7); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .amg__t:not(.amg__t--L) .amg__meta { display: none; }
        .amg__tools, .amg__mvs { position: absolute; z-index: 4; display: flex; gap: 3px; opacity: 0; transition: opacity .15s; }
        .amg__tools { top: 6px; inset-inline-end: 6px; padding: 2px; border-radius: 8px; background: rgba(22,20,18,.6); border: 1px solid rgba(255,255,255,.18); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); }
        .amg__mvs { top: 32px; inset-inline-start: 6px; flex-direction: column; }
        .amg__t:hover :is(.amg__tools, .amg__mvs), .amg__t:focus-within :is(.amg__tools, .amg__mvs) { opacity: 1; }
        .amg__sz { font: 700 10px/1 'Montserrat', sans-serif; padding: 4px 5px; border-radius: 6px; cursor: pointer; color: rgba(242,239,232,.8); background: none; border: 0; }
        .amg__sz:hover { color: #fff; background: rgba(255,255,255,.12); }
        .amg__sz.is-on { background: #E8B834; color: #1D1A17; }
        .amg__mv { font-size: 11px; font-weight: 700; line-height: 1; padding: 4px 6px; border-radius: 6px; cursor: pointer; color: #F2EFE8; background: rgba(22,20,18,.6); border: 1px solid rgba(255,255,255,.2); }
        .amg__mv:hover { background: #E8B834; border-color: #E8B834; color: #1D1A17; }
        .amg__sel .amg__sz { color: var(--am-sub); background: var(--am-glass-2); padding: 7px 9px; font-size: 11px; }
        .amg__sel .amg__sz.is-on { background: #E8B834; color: #1D1A17; }
        /* a size picked by hand, not by the rhythm: a gold pin by the number */
        .amg__t.is-set .amg__pos::after { content: ""; width: 5px; height: 5px; margin-inline-start: 4px; border-radius: 50%; background: currentColor; }
        .amg__t.is-set .amg__pos { display: flex; align-items: center; }
        .amg__again { grid-row: 1 / span 3; display: grid; place-items: center; writing-mode: vertical-rl; font: 600 11px/1 'Montserrat', sans-serif; letter-spacing: .18em; text-transform: uppercase; color: var(--am-sub); border-inline-start: 1px dashed var(--am-edge); padding-inline-start: 4px; }
        .amg__empty { padding: 2rem; color: var(--am-sub); font-size: 14px; }

        /* the modes: framing, swapping and playing hide the tile tools */
        .amg:is(.is-frame, .is-play, .is-swap-mode) :is(.amg__tools, .amg__mvs) { display: none; }
        .amg.is-frame .amg__t { cursor: move; }
        .amg.is-frame .amg__t:hover, .amg.is-play .amg__t:hover { transform: none; }
        .amg.is-frame :is(.amg__scrim, .amg__body, .amg__vis) { display: none; }
        .amg.is-swap-mode .amg__t { cursor: alias; }
        .amg.is-phone .amg__t--L .amg__name { font-size: 18px; }
        /* zoomed far out: photos and numbers only */
        .amg.is-tiny :is(.amg__body, .amg__vis, .amg__scrim, .amg__tools, .amg__mvs) { display: none; }
        .amg.is-tiny .amg__pos { top: 3px; inset-inline-start: 3px; min-width: 16px; height: 15px; padding: 0 4px; font-size: 9px; }
        .amg__aim { position: absolute; z-index: 3; width: 18px; height: 18px; margin: -9px 0 0 -9px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(0,0,0,.4), inset 0 0 0 4px rgba(232,184,52,.9); pointer-events: none; }

        @media (max-width: 760px) {
            .amg__words { gap: .3rem 1rem; padding: .9rem 1rem; }
            .amg__w { font-size: 1.5rem; }
            .amg__lt { display: none; }
            .amg__zoom input { width: 80px; }
        }
        @media (hover: none) { .amg__tools { opacity: 1; } }

        /* projects the rows leave out */
        .amg__off { margin-top: 1.4rem; }
        .amg__off-title { font: 600 11px/1.5 'Montserrat', sans-serif; letter-spacing: .16em; text-transform: uppercase; color: var(--am-sub); margin: 0 0 .6rem; }
        .amg__off-list { display: flex; flex-wrap: wrap; gap: .5rem; }
        .amg__off-item { display: flex; align-items: center; gap: .55rem; padding: .3rem .75rem .3rem .3rem; border-radius: 99px; font-size: 12px; color: var(--am-ink); text-decoration: none; }
        .amg__off-item:hover { box-shadow: inset 0 0 0 1.5px var(--am-gold); }
        .amg__off-item[draggable="true"] { cursor: grab; }
        .amg__off-item button { font: 600 11px/1 'Montserrat', sans-serif; color: var(--am-gold); background: none; border: 0; cursor: pointer; padding: 0 0 0 .2rem; }
        .amg__off-thumb { width: 26px; height: 26px; border-radius: 50%; object-fit: cover; background: var(--am-glass-2); }
        .amg__off-why { font-size: 11px; color: var(--am-sub); }
        .amg__tray { min-height: 52px; padding: .6rem; border-radius: 16px; border: 1.5px dashed var(--am-edge); transition: border-color .15s, background .15s; }
        .amg__tray.is-over { border-color: #E8B834; background: rgba(232,184,52,.06); }
        .amg__tray-empty { font-size: 12px; color: var(--am-sub); padding: .5rem; margin: 0; }
    </style>

    <div class="amg" wire:ignore
         x-data="projectGrid(@js($tiles), @js(\App\Filament\Pages\ProjectGrid::RHYTHM), @js($layouts))"
         :class="{ 'is-frame': mode === 'frame', 'is-swap-mode': mode === 'swap', 'is-phone': phone, 'is-play': play, 'is-tiny': !phone && zoom < .55 }"
         :style="vars()"
         @keydown.window="key($event)">

        {{-- the words above the rows: choosing one shows the rows as visitors see them after that word --}}
        <div class="amg__words am-pane">
            @foreach ($words as $w)
                <button type="button" class="amg__word" data-label="{{ $w['label'] }}" data-key="{{ $w['key'] }}" :class="cat === @js($w['key']) ? 'is-on' : ''" :aria-pressed="cat === @js($w['key'])" @click="choose(@js($w['key']))">
                    <span class="amg__w">{{ $w['label'] }}<sup>{{ $w['count'] }}</sup></span>
                    @if ($w['latest'])
                        <span class="amg__lt" title="{{ $w['latest'] }}"><em>{{ $w['year'] }}</em> {{ $w['latest'] }}</span>
                    @endif
                </button>
            @endforeach
            <p class="amg__words-note">Click a word to see the rows as visitors see them after choosing it. The words are the first five categories with a project on the rows; their order is set under <a href="{{ $categoriesUrl }}" wire:navigate>Categories</a>.</p>
        </div>

        <div class="amg__bar">
            <div class="amg__group">
                <div class="amg__seg" role="group" aria-label="What a click or drag does">
                    <button type="button" :class="mode === 'arrange' ? 'is-on' : ''" @click="setMode('arrange')" title="Drag tiles to move them; click to select">Arrange</button>
                    <button type="button" :class="mode === 'swap' ? 'is-on' : ''" @click="setMode('swap')" title="Two tiles trade places; the sizes stay where they are">Swap</button>
                    <button type="button" :class="mode === 'frame' ? 'is-on' : ''" @click="setMode('frame')" title="Drag a photo inside its tile to choose the part that shows">Frame photos</button>
                </div>
                <div class="amg__seg" role="group" aria-label="Screen">
                    <button type="button" :class="phone ? '' : 'is-on'" @click="phone = false">Computer</button>
                    <button type="button" :class="phone ? 'is-on' : ''" @click="phone = true">Phone</button>
                </div>
                <button type="button" class="amg__btn" :class="play ? 'is-on' : ''" @click="togglePlay()" x-text="play ? '❚❚ Stop' : '▶ Play'" title="The rows drift as on the homepage"></button>
                <label class="amg__zoom" x-show="!phone">
                    <span>Zoom</span>
                    <input type="range" min="0.25" max="1.6" step="0.05" x-model.number="zoom" @input="keepZoom()" aria-label="Zoom">
                    <button type="button" class="amg__btn" @click.prevent="fit()" title="Fit one round of tiles to the width">Fit</button>
                </label>
                <button type="button" class="amg__btn" :class="showVisits ? 'is-on' : ''" @click="showVisits = !showVisits" title="Opens and page visits in the last {{ \App\Filament\Pages\ProjectGrid::VISIT_DAYS }} days">Visits</button>
            </div>
            <div class="amg__group">
                <button type="button" class="amg__btn" @click="undo()" :disabled="!past.length" title="Undo (Ctrl+Z)">↶ Undo</button>
                <button type="button" class="amg__btn" @click="redo()" :disabled="!future.length" title="Redo (Ctrl+Shift+Z)">↷ Redo</button>
                <div class="amg__menu" @click.outside="menu = false">
                    <button type="button" class="amg__btn" :class="menu ? 'is-on' : ''" @click="menu = !menu">Layouts<span x-show="layouts.length" x-text="' (' + layouts.length + ')'"></span></button>
                    <div class="amg__drop am-pane" x-show="menu" x-cloak x-transition.opacity>
                        <p>Keep this arrangement (order, sizes, covers, framing and hidden tiles) under a name and bring it back with one click. A layout brought back still needs Save grid.</p>
                        <form class="amg__drop-row" style="border:0" @submit.prevent="keep()">
                            <input type="text" x-model="layoutName" maxlength="80" placeholder="e.g. Summer 2027" aria-label="Layout name">
                            <button type="submit" class="amg__btn" :disabled="!layoutName.trim()">Keep</button>
                        </form>
                        <template x-for="l in layouts" :key="l.id">
                            <div class="amg__drop-row">
                                <span :title="l.name"><span x-text="l.name"></span> <small x-text="l.when"></small></span>
                                <button type="button" class="amg__btn" @click="applyLayout(l)">Use</button>
                                <button type="button" class="amg__x" @click="forget(l)" :title="'Delete ' + l.name">×</button>
                            </div>
                        </template>
                    </div>
                </div>
                <span class="amg__dirty" x-show="dirty" x-cloak>Not saved</span>
                <x-filament::button color="gray" x-on:click="reset()" x-bind:disabled="!dirty">Reset</x-filament::button>
                <x-filament::button x-on:click="save()" x-bind:disabled="!dirty || saving">
                    <span x-text="saving ? 'Saving…' : 'Save grid'"></span>
                </x-filament::button>
            </div>
        </div>

        <p class="amg__hint" x-show="mode === 'arrange'">
            <b>Drag</b> a tile to move it; tile <b>1</b> is the first visitors see. <b>Click</b> a tile to select it and change its cover;
            <b>Shift-click</b> to select several, then size, move or drag them together. Point at a tile for its size
            (<b>A</b> Auto, <b>S</b> small, <b>W</b> wide, <b>L</b> large) and <b>⇤ ⇥</b> start / end. <b>Ctrl+Z</b> steps back.
        </p>
        <p class="amg__hint" x-show="mode === 'swap'" x-cloak>
            <b>Click two tiles</b> (or drag one onto another) and they trade places. The sizes stay with the places, so the rows keep their shape.
        </p>
        <p class="amg__hint" x-show="mode === 'frame'" x-cloak>
            <b>Drag a photo</b> up, down or sideways inside its tile to choose the part that shows (the cover's focus, used everywhere it is cropped).
        </p>
        <p class="amg__note" x-show="cat" x-cloak>
            Showing the rows after a visitor chooses <b x-text="catLabel()"></b>: <span x-text="view().length"></span> tiles, the sizes on Auto following the rhythm afresh.
            Moves here only reorder these projects among their own places.
            <button type="button" @click="choose(null)">Show all</button>
        </p>

        {{-- the selection --}}
        <div class="amg__sel am-pane" x-show="sel.length && mode === 'arrange' && !play" x-cloak>
            <div class="amg__sel-n">
                <template x-if="sel.length === 1">
                    <span><span x-text="picked()[0]?.name"></span><small x-text="(picked()[0]?.visits ?? 0) + ' visits in {{ \App\Filament\Pages\ProjectGrid::VISIT_DAYS }} days' + (picked()[0]?.covers.length > 1 ? ' · pick its cover below' : '')"></small></span>
                </template>
                <template x-if="sel.length > 1">
                    <span><span x-text="sel.length + ' tiles selected'"></span><small>Drag any of them to move them together</small></span>
                </template>
            </div>
            <div class="amg__group">
                <template x-for="opt in sizes" :key="opt.value">
                    <button type="button" class="amg__sz" :class="picked().every(t => t.size === opt.value) ? 'is-on' : ''" :title="opt.title" @click="sizeSel(opt.value)" x-text="opt.word"></button>
                </template>
            </div>
            <div class="amg__group">
                <button type="button" class="amg__btn" @click="toEnd(sel, true)">⇤ To the start</button>
                <button type="button" class="amg__btn" @click="toEnd(sel, false)">To the end ⇥</button>
                <button type="button" class="amg__btn" x-show="sel.length === 2" @click="swap(sel[0], sel[1])" title="They trade places; the sizes stay where they are">⇄ Swap the two</button>
                <button type="button" class="amg__btn" @click="hide(sel)" title="Off the homepage rows; still published everywhere else">Hide from homepage</button>
                <a class="amg__btn" x-show="sel.length === 1" :href="picked()[0]?.editUrl" style="text-decoration:none">Edit project</a>
                <button type="button" class="amg__x" @click="sel = []" title="Clear the selection (Esc)">×</button>
            </div>
            <div class="amg__photos" x-show="sel.length === 1 && picked()[0]?.covers.length > 1">
                <template x-for="c in (sel.length === 1 ? picked()[0]?.covers || [] : [])" :key="c.ref">
                    <button type="button" class="amg__photo" :class="c.ref === picked()[0]?.coverRef ? 'is-on' : ''" @click="pickCover(picked()[0], c)" title="Make this the cover">
                        <img :src="c.url" alt="" loading="lazy">
                    </button>
                </template>
            </div>
        </div>

        <div class="amg__frame am-pane" x-ref="frame" @mouseenter="hover = true" @mouseleave="hover = false">
            <div class="amg__rows" x-ref="rows" @dragover.prevent>
                <template x-for="(tile, index) in view()" :key="tile.id">
                    <article class="amg__t"
                             :class="['amg__t--' + size(index, tile), tile.size !== 'default' ? 'is-set' : '', dragIds?.includes(tile.id) ? 'is-dragging' : '', sel.includes(tile.id) && mode === 'arrange' && !play ? 'is-sel' : '', swapFrom === tile.id || swapOver === tile.id ? 'is-swap' : '']"
                             :draggable="mode !== 'frame' && !play"
                             :data-first="index === 0"
                             @pointerdown="pan(tile, $event)"
                             @click="pick(tile, $event)"
                             :title="tile.name + (tile.meta ? ' · ' + tile.meta : '')"
                             @dragstart="start(tile, $event)"
                             @dragover.prevent="over(tile)"
                             @dragleave="swapOver = null"
                             @dragend="end()"
                             @drop.prevent="drop(tile)">
                        <img class="amg__img" :src="tile.cover" :style="'object-position:' + tile.x + '% ' + tile.y + '%'" alt="" draggable="false">
                        <span class="amg__aim" x-show="mode === 'frame'" :style="'left:' + tile.x + '%;top:' + tile.y + '%'"></span>
                        <div class="amg__scrim"></div>
                        <div class="amg__pos" x-text="index + 1"></div>
                        <div class="amg__body">
                            <div class="amg__name" x-text="tile.name"></div>
                            <div class="amg__meta" x-text="tile.meta"></div>
                        </div>
                        <span class="amg__vis" x-show="showVisits" :title="tile.visits + ' visits in {{ \App\Filament\Pages\ProjectGrid::VISIT_DAYS }} days'">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span x-text="tile.visits"></span>
                        </span>
                        <div class="amg__tools" role="group" aria-label="Tile size">
                            <template x-for="opt in sizes" :key="opt.value">
                                <button type="button" class="amg__sz" :class="tile.size === opt.value ? 'is-on' : ''" :title="opt.title" :aria-pressed="tile.size === opt.value" @click.stop="setSize(tile, opt.value)" x-text="opt.label"></button>
                            </template>
                        </div>
                        <div class="amg__mvs">
                            <button type="button" class="amg__mv" title="Send to the start" @click.stop="toEnd([tile.id], true)">⇤</button>
                            <button type="button" class="amg__mv" title="Send to the end" @click.stop="toEnd([tile.id], false)">⇥</button>
                        </div>
                    </article>
                </template>
                {{-- the rows loop: the start comes round again (the whole round while playing) --}}
                <template x-if="view().length && !play">
                    <span class="amg__again">and again</span>
                </template>
                <template x-for="(tile, n) in copies()" :key="'c' + tile.id">
                    <article class="amg__t is-copy" :class="'amg__t--' + size(view().length + n, tile)" :data-copy="n === 0" aria-hidden="true">
                        <img class="amg__img" :src="tile.cover" :style="'object-position:' + tile.x + '% ' + tile.y + '%'" alt="">
                    </article>
                </template>
                <template x-if="view().length === 0">
                    <p class="amg__empty" x-text="cat ? 'No tile of this category is on the rows.' : 'No project has a tile yet: publish one with a photo.'"></p>
                </template>
            </div>
        </div>

        {{-- kept off the homepage: drag a tile here to hide it; drag one back onto the rows, or Put back --}}
        <div class="amg__off">
            <p class="amg__off-title">Hidden from the homepage (<span x-text="hiddenTiles().length"></span>) · still published on /projects and the map</p>
            <div class="amg__tray amg__off-list" :class="trayOver ? 'is-over' : ''"
                 @dragover.prevent="trayOver = !!dragIds && mode === 'arrange'" @dragleave="trayOver = false" @drop.prevent="dropOnTray()">
                <template x-for="t in hiddenTiles()" :key="'h' + t.id">
                    <div class="amg__off-item am-pane" draggable="true" @dragstart="trayStart(t, $event)" @dragend="trayId = null" title="Drag onto the rows to put it back where you drop it">
                        <img class="amg__off-thumb" :src="t.cover" alt="">
                        <span x-text="t.name"></span>
                        <button type="button" @click="putBack(t)">Put back</button>
                    </div>
                </template>
                <p class="amg__tray-empty" x-show="!hiddenTiles().length">Drag a tile here (or select it and choose Hide from homepage) to keep it off the rows without unpublishing it.</p>
            </div>
        </div>

        @if ($excluded)
            <div class="amg__off">
                <p class="amg__off-title">Not on the rows ({{ count($excluded) }})</p>
                <div class="amg__off-list">
                    @foreach ($excluded as $item)
                        <a class="amg__off-item am-pane" href="{{ $item['editUrl'] }}" wire:navigate>
                            @if ($item['cover'])
                                <img class="amg__off-thumb" src="{{ $item['cover'] }}" alt="">
                            @else
                                <span class="amg__off-thumb"></span>
                            @endif
                            <span>{{ $item['name'] }}</span>
                            <span class="amg__off-why">{{ $item['reason'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <script>
        // Arriving by the panel's quick page switch, Alpine is already running and
        // alpine:init will not come again: register straight away then.
        (window.Alpine ? (fn) => fn() : (fn) => document.addEventListener('alpine:init', fn))(() => {
            Alpine.data('projectGrid', (initial, rhythm, layouts) => ({
                tiles: initial,
                layouts,
                mode: 'arrange',          // arrange | swap | frame
                cat: null,                // a category word chosen, as a visitor would
                phone: false,
                play: false,
                hover: false,
                zoom: (() => { try { return +localStorage.getItem('amg-zoom') || 1; } catch (e) { return 1; } })(),
                showVisits: true,
                sel: [],                  // selected project ids
                dragIds: null,            // ids moving in the current drag
                trayId: null,             // a hidden project being dragged back
                trayOver: false,
                swapFrom: null,
                swapOver: null,
                past: [],
                future: [],
                before: null,
                menu: false,
                layoutName: '',
                saving: false,
                savedSnap: '',

                sizes: [
                    { value: 'default', label: 'A', word: 'Auto', title: 'Auto: its place on the rows decides' },
                    { value: 'small', label: 'S', word: 'Small', title: 'Small: one cell' },
                    { value: 'wide', label: 'W', word: 'Wide', title: 'Wide: two cells across' },
                    { value: 'large', label: 'L', word: 'Large', title: 'Large: two by two' },
                ],

                init() { this.savedSnap = this.snap(); },

                // a chosen size wins; Auto follows the rhythm, which runs on past the end as the homepage repeats short lists
                size(n, tile) { return { small: 'S', wide: 'W', large: 'L' }[tile.size] || rhythm[n % rhythm.length]; },

                // the tiles on the rows right now: on the homepage, and in the chosen category
                inView(t) { return t.home && (!this.cat || t.cats.includes(this.cat)); },
                view() { return this.tiles.filter(t => this.inView(t)); },
                hiddenTiles() { return this.tiles.filter(t => !t.home); },
                copies() { const v = this.view(); return this.play ? v : v.slice(0, 4); },
                picked() { return this.tiles.filter(t => this.sel.includes(t.id)); },
                byId(id) { return this.tiles.find(t => t.id === id); },
                catLabel() { return [...this.$root.querySelectorAll('.amg__word')].find(b => b.dataset.key === String(this.cat))?.dataset.label || ''; },

                // write a reordered view back into the places its tiles held, leaving every other project where it was
                commit(next) {
                    const out = this.tiles.slice();
                    let i = 0;
                    this.tiles.forEach((t, p) => { if (this.inView(t)) out[p] = next[i++]; });
                    this.tiles = out;
                },

                // history: what can change, as one string (order, size, framing, cover, on the homepage)
                snap() { return JSON.stringify(this.tiles.map(t => [t.id, t.size, t.x, t.y, t.coverRef, t.home])); },
                restore(json) {
                    const seen = new Set(), out = [];
                    JSON.parse(json).forEach(([id, size, x, y, ref, home]) => {
                        const t = this.byId(id);
                        if (!t || seen.has(id)) return;
                        const c = t.covers.find(c => c.ref === ref);
                        Object.assign(t, { size, x, y, home }, c ? { coverRef: c.ref, cover: c.url } : {});
                        seen.add(id);
                        out.push(t);
                    });
                    // projects newer than a kept layout stay, after it
                    this.tiles = out.concat(this.tiles.filter(t => !seen.has(t.id)));
                },
                get dirty() { return this.snap() !== this.savedSnap; },
                begin() { this.before = this.snap(); },
                finish() {
                    if (this.before !== null && this.before !== this.snap()) {
                        this.past.push(this.before);
                        if (this.past.length > 100) this.past.shift();
                        this.future = [];
                    }
                    this.before = null;
                },
                change(fn) { this.begin(); fn(); this.finish(); },
                undo() { if (!this.past.length) return; this.future.push(this.snap()); this.restore(this.past.pop()); },
                redo() { if (!this.future.length) return; this.past.push(this.snap()); this.restore(this.future.pop()); },

                key(e) {
                    if (e.target.closest('input, textarea, select, [contenteditable]')) return;
                    const mod = e.ctrlKey || e.metaKey, k = (e.key || '').toLowerCase();
                    if (mod && k === 'z') { e.preventDefault(); e.shiftKey ? this.redo() : this.undo(); }
                    else if (mod && k === 'y') { e.preventDefault(); this.redo(); }
                    else if (k === 'escape') { this.sel = []; this.swapFrom = null; this.menu = false; }
                },

                setMode(m) { this.mode = m; this.swapFrom = null; },
                choose(key) { this.cat = key; this.sel = this.sel.filter(id => this.inView(this.byId(id))); },

                // a click selects; Shift / Ctrl / Cmd adds to the selection; in Swap two clicks trade places
                pick(tile, e) {
                    if (this.mode === 'frame' || this.play) return;
                    if (this.mode === 'swap') {
                        if (this.swapFrom === null) this.swapFrom = tile.id;
                        else { if (this.swapFrom !== tile.id) this.swap(this.swapFrom, tile.id); this.swapFrom = null; }
                        return;
                    }
                    if (e.shiftKey || e.ctrlKey || e.metaKey) {
                        this.sel = this.sel.includes(tile.id) ? this.sel.filter(id => id !== tile.id) : [...this.sel, tile.id];
                    } else {
                        this.sel = this.sel.length === 1 && this.sel[0] === tile.id ? [] : [tile.id];
                    }
                },

                setSize(tile, size) { if (tile.size !== size) this.change(() => { tile.size = size; }); },
                sizeSel(size) { this.change(() => this.picked().forEach(t => { t.size = size; })); },

                toEnd(ids, first) {
                    this.change(() => {
                        const v = this.view(), group = v.filter(t => ids.includes(t.id)), rest = v.filter(t => !ids.includes(t.id));
                        this.commit(first ? [...group, ...rest] : [...rest, ...group]);
                    });
                },

                // two projects trade places and sizes, so every place keeps the size it had: the rows keep their shape
                swap(a, b) {
                    this.change(() => {
                        const i = this.tiles.findIndex(t => t.id === a), j = this.tiles.findIndex(t => t.id === b);
                        if (i < 0 || j < 0 || i === j) return;
                        const out = this.tiles.slice(), A = out[i], B = out[j];
                        [A.size, B.size] = [B.size, A.size];
                        out[i] = B; out[j] = A;
                        this.tiles = out;
                    });
                },

                hide(ids) { this.change(() => ids.forEach(id => { this.byId(id).home = false; })); this.sel = []; },
                putBack(t) { this.change(() => { t.home = true; this.tiles = [...this.tiles.filter(x => x !== t), t]; }); },
                pickCover(tile, c) { if (tile && c.ref !== tile.coverRef) this.change(() => Object.assign(tile, { coverRef: c.ref, cover: c.url, x: 50, y: 50 })); },

                // dragging: the selection moves as one block when the dragged tile is part of it
                start(tile, e) {
                    if (this.mode === 'frame' || this.play) { e.preventDefault(); return; }
                    const v = this.view();
                    this.dragIds = this.mode === 'arrange' && this.sel.length > 1 && this.sel.includes(tile.id)
                        ? v.filter(t => this.sel.includes(t.id)).map(t => t.id) : [tile.id];
                    if (this.mode === 'arrange') this.begin();
                    e.dataTransfer.effectAllowed = 'move';
                    // Firefox refuses to start a drag without payload.
                    e.dataTransfer.setData('text/plain', String(tile.id));
                },
                // reorder live as the pointer crosses a neighbour, so the rows reflow as the homepage will
                over(target) {
                    if (this.trayId !== null || !this.dragIds) return;
                    if (this.mode === 'swap') { this.swapOver = this.dragIds[0] === target.id ? null : target.id; return; }
                    if (this.dragIds.includes(target.id)) return;
                    const v = this.view(), group = v.filter(t => this.dragIds.includes(t.id)), rest = v.filter(t => !this.dragIds.includes(t.id));
                    const at = rest.indexOf(target), forward = v.indexOf(target) > v.indexOf(group[0]);
                    rest.splice(forward ? at + 1 : at, 0, ...group);
                    this.commit(rest);
                },
                drop(target) {
                    if (this.trayId !== null) {
                        // a hidden project dropped on the rows comes back just before that tile
                        const t = this.byId(this.trayId);
                        this.change(() => {
                            t.home = true;
                            const rest = this.tiles.filter(x => x !== t);
                            rest.splice(rest.indexOf(target), 0, t);
                            this.tiles = rest;
                        });
                        this.trayId = null;
                    } else if (this.mode === 'swap' && this.dragIds && this.dragIds[0] !== target.id) {
                        this.swap(this.dragIds[0], target.id);
                    }
                },
                end() {
                    if (this.mode === 'arrange' && this.before !== null) this.finish();
                    this.dragIds = null;
                    this.swapOver = null;
                    this.trayOver = false;
                },
                trayStart(t, e) { this.trayId = t.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(t.id)); },
                // a tile (or the selection) dropped on the tray leaves the rows; with the drag's own moves it is one step back
                dropOnTray() {
                    this.trayOver = false;
                    if (!this.dragIds || this.mode !== 'arrange') return;
                    const ids = this.dragIds;
                    ids.forEach(id => { this.byId(id).home = false; });
                    this.sel = this.sel.filter(id => !ids.includes(id));
                },

                // Frame photos: dragging the photo moves the part of it that shows. A
                // pixel of drag moves it a pixel, so the spot under the pointer stays put.
                pan(tile, event) {
                    if (this.mode !== 'frame' || event.button !== 0) return;
                    const box = event.currentTarget, img = box.querySelector('.amg__img');
                    if (!img.naturalWidth) return;
                    event.preventDefault();
                    const w = box.clientWidth, h = box.clientHeight;
                    const k = Math.max(w / img.naturalWidth, h / img.naturalHeight);
                    const spareX = img.naturalWidth * k - w, spareY = img.naturalHeight * k - h;
                    const from = { px: event.clientX, py: event.clientY, x: tile.x, y: tile.y };
                    const clamp = v => Math.round(Math.max(0, Math.min(100, v)));
                    this.begin();
                    box.setPointerCapture(event.pointerId);
                    const move = e => {
                        if (spareX > 1) tile.x = clamp(from.x - (e.clientX - from.px) / spareX * 100);
                        if (spareY > 1) tile.y = clamp(from.y - (e.clientY - from.py) / spareY * 100);
                    };
                    const up = () => { this.finish(); box.removeEventListener('pointermove', move); box.removeEventListener('pointerup', up); box.removeEventListener('pointercancel', up); };
                    box.addEventListener('pointermove', move);
                    box.addEventListener('pointerup', up);
                    box.addEventListener('pointercancel', up);
                },

                // the scale: zoomed on a computer; on a phone the homepage's own (cells 300×200 × .6 in a 375 px screen)
                vars() {
                    if (this.phone) return '--amg-cell:180px;--amg-row:120px;--amg-gap:8px';
                    const z = this.zoom;
                    return `--amg-cell:${Math.round(198 * z)}px;--amg-row:${Math.round(132 * z)}px;--amg-gap:${Math.max(4, Math.round(8 * z))}px`;
                },
                keepZoom() { try { localStorage.setItem('amg-zoom', this.zoom); } catch (e) {} },
                fit() {
                    // one round of tiles (up to "and again") across the frame's width
                    const again = this.$refs.rows.querySelector('.amg__again, [data-copy="true"]');
                    if (!again) return;
                    const width = again.offsetLeft - this.$refs.rows.offsetLeft;
                    this.zoom = Math.max(.25, Math.min(1.6, +(this.zoom * (this.$refs.frame.clientWidth - 40) / width).toFixed(2)));
                    this.keepZoom();
                },

                // Play: the rows drift by themselves, round and round, pausing under the pointer
                togglePlay() {
                    this.play = !this.play;
                    const frame = this.$refs.frame;
                    let drift = 0;
                    frame.scrollLeft = 0;
                    const step = () => {
                        if (!this.play) { frame.scrollLeft = 0; return; }
                        const first = this.$refs.rows.querySelector('[data-first="true"]'), copy = this.$refs.rows.querySelector('[data-copy="true"]');
                        const round = first && copy ? copy.offsetLeft - first.offsetLeft : 0;
                        if (!this.hover && round > 0) {
                            drift += this.phone ? .5 : .7;
                            if (drift >= round) drift -= round;
                            frame.scrollLeft = drift;
                        }
                        requestAnimationFrame(step);
                    };
                    if (this.play) requestAnimationFrame(step);
                },

                // layouts kept under a name
                payload() { return this.tiles.map(t => ({ id: t.id, size: t.size, x: t.x, y: t.y, cover: t.coverRef, home: t.home })); },
                async keep() {
                    const name = this.layoutName.trim();
                    if (!name) return;
                    this.layouts = await this.$wire.keepLayout(name, this.payload());
                    this.layoutName = '';
                },
                applyLayout(l) {
                    this.change(() => this.restore(JSON.stringify(l.tiles.map(t => [t.id, t.size, t.x, t.y, t.cover, t.home]))));
                    this.menu = false;
                    this.sel = [];
                },
                async forget(l) {
                    if (!confirm('Delete the layout “' + l.name + '”? The grid itself stays as it is.')) return;
                    this.layouts = await this.$wire.forgetLayout(l.id);
                },

                reset() {
                    this.change(() => this.restore(this.savedSnap));
                    this.sel = [];
                },

                async save() {
                    this.saving = true;
                    try {
                        await this.$wire.saveLayout(this.payload());
                        this.savedSnap = this.snap();
                    } finally {
                        this.saving = false;
                    }
                },
            }));
        });
    </script>
</x-filament-panels::page>
