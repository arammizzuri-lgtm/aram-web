{{--
    Project Grid: the homepage's Selected Work (design 11, 2026-12-02).

    The rows below copy `.bp__g` in public/brand.css: three rows, dense column
    flow, cells 3 : 2, and every tile's footprint taken from its place by the
    rhythm in ProjectGrid::RHYTHM (= SIZES in public/brand.js). Keep them in
    step, or this preview stops telling the truth.

    Everything is client-side until "Save order", so dragging is instant and a
    mis-drag costs nothing. wire:ignore keeps Livewire from patching the DOM out
    from under Alpine mid-drag.
--}}
<x-filament-panels::page>

    <style>
        .amg { --amg-cell: 132px; --amg-row: 88px; --amg-gap: 8px; }
        .amg__words { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .4rem 1.6rem; padding: 1.1rem 1.3rem; }
        .amg__word { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
        .amg__w { font: 400 2rem/.9 'Bebas Neue', sans-serif; letter-spacing: .01em; color: transparent; -webkit-text-stroke: 1px var(--am-ink); }
        .amg__word:first-child .amg__w { color: var(--am-gold); -webkit-text-stroke: 0; }
        .amg__w sup { font: 600 11px/1 'Montserrat', sans-serif; color: var(--am-sub); -webkit-text-stroke: 0; margin-inline-start: .2rem; vertical-align: top; }
        .amg__lt { font-size: 11px; color: var(--am-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 14rem; }
        .amg__lt em { font-style: normal; color: var(--am-gold); font-weight: 600; }
        .amg__words-note { flex-basis: 100%; margin: .4rem 0 0; padding-top: .7rem; border-top: 1px solid var(--am-edge); font-size: 12px; color: var(--am-sub); line-height: 1.45; }
        .amg__words-note a { color: var(--am-gold); text-decoration: none; }
        .amg__words-note a:hover { text-decoration: underline; }

        .amg__bar { display: flex; flex-wrap: wrap; gap: .75rem 1.25rem; align-items: center; justify-content: space-between; margin: 1.1rem 0 .8rem; }
        .amg__hint { font-size: 13px; color: var(--am-sub); line-height: 1.55; max-width: 46rem; margin: 0; }
        .amg__hint b { color: var(--am-ink); font-weight: 600; }
        .amg__key { display: inline-flex; gap: .55rem; margin-inline-start: .35rem; }
        .amg__key i { display: inline-flex; align-items: center; gap: .3rem; font-style: normal; font-size: 11px; color: var(--am-sub); }
        .amg__key i::before { content: ""; width: 12px; height: 8px; border-radius: 2px; border: 1px solid currentColor; }
        .amg__key i.is-L::before { width: 16px; height: 12px; border-color: var(--am-gold); }
        .amg__key i.is-W::before { width: 16px; }
        .amg__actions { display: flex; align-items: center; gap: .5rem; }
        .amg__dirty { font-size: 12px; font-weight: 600; color: var(--am-gold); padding: .3rem .7rem; border-radius: 99px; background: rgba(232,184,52,.12); border: 1px solid rgba(232,184,52,.35); white-space: nowrap; }

        /* the rows: as .bp__g on the homepage, at a smaller scale */
        .amg__frame { padding: 14px; overflow-x: auto; scrollbar-width: thin; }
        .amg__rows { display: grid; grid-auto-flow: column dense; grid-template-rows: repeat(3, var(--amg-row)); grid-auto-columns: var(--amg-cell); gap: var(--amg-gap); width: max-content; }
        .amg__t { position: relative; overflow: hidden; border-radius: 10px; background: var(--am-glass-2); cursor: grab; user-select: none; outline: 2px solid transparent; outline-offset: -2px; transition: outline-color .15s, opacity .15s, transform .25s cubic-bezier(.16,1,.3,1); }
        .amg__t--L { grid-row: span 2; grid-column: span 2; }
        .amg__t--W { grid-column: span 2; }
        .amg__t:hover { outline-color: var(--am-gold); transform: translateY(-2px); }
        .amg__t.is-dragging { opacity: .3; cursor: grabbing; }
        .amg__t.is-copy { opacity: .32; cursor: default; pointer-events: none; filter: grayscale(.7); }
        .amg__img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .amg__scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,.78), rgba(0,0,0,.1) 55%, transparent 75%); }
        .amg__pos { position: absolute; top: 6px; inset-inline-start: 6px; z-index: 3; min-width: 22px; height: 20px; padding: 0 6px; display: grid; place-items: center; font: 600 11px/1 'Montserrat', sans-serif; border-radius: 99px; color: #F2EFE8; background: rgba(22,20,18,.55); border: 1px solid rgba(255,255,255,.18); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); }
        .amg__t--L .amg__pos, .amg__t--W .amg__pos { background: #E8B834; color: #1D1A17; border-color: #E8B834; }
        .amg__body { position: absolute; inset-inline: 8px; bottom: 7px; z-index: 3; pointer-events: none; }
        .amg__name { font-size: 12px; font-weight: 600; color: #fff; line-height: 1.2; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .amg__t--L .amg__name { font: 400 22px/1 'Bebas Neue', sans-serif; letter-spacing: .01em; }
        .amg__meta { font-size: 11px; color: rgba(255,255,255,.7); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .amg__t:not(.amg__t--L) .amg__meta { display: none; }
        .amg__tools { position: absolute; top: 6px; inset-inline-end: 6px; z-index: 4; display: flex; gap: 3px; opacity: 0; transition: opacity .15s; }
        .amg__t:hover .amg__tools, .amg__t:focus-within .amg__tools { opacity: 1; }
        .amg__mv { font-size: 11px; font-weight: 700; line-height: 1; padding: 4px 6px; border-radius: 6px; cursor: pointer; color: #F2EFE8; background: rgba(22,20,18,.6); border: 1px solid rgba(255,255,255,.2); }
        .amg__mv:hover { background: #E8B834; border-color: #E8B834; color: #1D1A17; }
        .amg__again { grid-row: 1 / span 3; display: grid; place-items: center; writing-mode: vertical-rl; font: 600 11px/1 'Montserrat', sans-serif; letter-spacing: .18em; text-transform: uppercase; color: var(--am-sub); border-inline-start: 1px dashed var(--am-edge); padding-inline-start: 4px; }
        .amg__empty { padding: 2rem; color: var(--am-sub); font-size: 14px; }
        /* a phone: the words in a short run, and no hover to show the buttons (touch cannot drag) */
        @media (max-width: 760px) {
            .amg__words { gap: .3rem 1rem; padding: .9rem 1rem; }
            .amg__w { font-size: 1.5rem; }
            .amg__lt { display: none; }
        }
        @media (hover: none) { .amg__tools { opacity: 1; } }

        /* projects the rows leave out */
        .amg__off { margin-top: 1.4rem; }
        .amg__off-title { font: 600 11px/1 'Montserrat', sans-serif; letter-spacing: .16em; text-transform: uppercase; color: var(--am-sub); margin: 0 0 .6rem; }
        .amg__off-list { display: flex; flex-wrap: wrap; gap: .5rem; }
        .amg__off-item { display: flex; align-items: center; gap: .55rem; padding: .3rem .75rem .3rem .3rem; border-radius: 99px; font-size: 12px; color: var(--am-ink); text-decoration: none; }
        .amg__off-item:hover { box-shadow: inset 0 0 0 1.5px var(--am-gold); }
        .amg__off-thumb { width: 26px; height: 26px; border-radius: 50%; object-fit: cover; background: var(--am-glass-2); }
        .amg__off-why { font-size: 11px; color: var(--am-sub); }
    </style>

    <div class="amg" wire:ignore x-data="projectGrid(@js($tiles), @js(\App\Filament\Pages\ProjectGrid::RHYTHM))">

        {{-- the words above the rows --}}
        <div class="amg__words am-pane">
            @foreach ($words as $w)
                <div class="amg__word">
                    <span class="amg__w">{{ $w['label'] }}<sup>{{ $w['count'] }}</sup></span>
                    @if ($w['latest'])
                        <span class="amg__lt" title="{{ $w['latest'] }}"><em>{{ $w['year'] }}</em> {{ $w['latest'] }}</span>
                    @endif
                </div>
            @endforeach
            <p class="amg__words-note">The words are the first five categories with a project on the rows. Their order is set under <a href="{{ $categoriesUrl }}" wire:navigate>Categories</a>.</p>
        </div>

        <div class="amg__bar">
            <p class="amg__hint">
                <b>Drag a tile</b> to move it; tile <b>1</b> is the first visitors see. A tile's size comes from its <b>place</b> on the rows, not the project:
                <span class="amg__key"><i>small</i><i class="is-W">wide</i><i class="is-L">large</i></span>.
                So to feature a project, move it onto a gold number. <b>⇤ ⇥</b> send a tile to the start or the end.
            </p>
            <div class="amg__actions">
                <span class="amg__dirty" x-show="dirty" x-cloak>Not saved</span>
                <x-filament::button color="gray" x-on:click="reset()" x-bind:disabled="!dirty">Reset</x-filament::button>
                <x-filament::button x-on:click="save()" x-bind:disabled="!dirty || saving">
                    <span x-text="saving ? 'Saving…' : 'Save order'"></span>
                </x-filament::button>
            </div>
        </div>

        <div class="amg__frame am-pane">
            <div class="amg__rows" @dragover.prevent>
                <template x-for="(tile, index) in tiles" :key="tile.id">
                    <article class="amg__t"
                             :class="['amg__t--' + size(index), dragIndex === index ? 'is-dragging' : '']"
                             draggable="true"
                             :title="tile.name + (tile.meta ? ' · ' + tile.meta : '')"
                             @dragstart="start(index, $event)"
                             @dragover.prevent="over(index)"
                             @dragend="end()"
                             @drop.prevent="end()">
                        <img class="amg__img" :src="tile.cover" :style="'object-position:' + tile.position" alt="" draggable="false">
                        <div class="amg__scrim"></div>
                        <div class="amg__pos" x-text="index + 1"></div>
                        <div class="amg__body">
                            <div class="amg__name" x-text="tile.name"></div>
                            <div class="amg__meta" x-text="tile.meta"></div>
                        </div>
                        <div class="amg__tools">
                            <button type="button" class="amg__mv" title="Send to the start" @click.stop="move(index, 0)">⇤</button>
                            <button type="button" class="amg__mv" title="Send to the end" @click.stop="move(index, tiles.length - 1)">⇥</button>
                        </div>
                    </article>
                </template>
                {{-- the rows loop: the start comes round again --}}
                <template x-if="tiles.length">
                    <span class="amg__again">and again</span>
                </template>
                <template x-for="(tile, n) in tiles.slice(0, 4)" :key="'c' + tile.id">
                    <article class="amg__t is-copy" :class="'amg__t--' + size(tiles.length + n)" aria-hidden="true">
                        <img class="amg__img" :src="tile.cover" :style="'object-position:' + tile.position" alt="">
                    </article>
                </template>
                <template x-if="tiles.length === 0">
                    <p class="amg__empty">No project has a tile yet: publish one with a photo.</p>
                </template>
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
            Alpine.data('projectGrid', (initial, rhythm) => ({
                tiles: initial,
                saved: JSON.parse(JSON.stringify(initial)),
                dragIndex: null,
                dirty: false,
                saving: false,

                // the homepage repeats short lists up to twelve tiles, so the rhythm runs on from where they end
                size(n) { return rhythm[n % rhythm.length]; },

                start(index, event) {
                    this.dragIndex = index;
                    event.dataTransfer.effectAllowed = 'move';
                    // Firefox refuses to start a drag without payload.
                    event.dataTransfer.setData('text/plain', String(index));
                },

                // reorder live as the pointer crosses a neighbour, so the rows reflow as the homepage will
                over(index) {
                    if (this.dragIndex === null || this.dragIndex === index) return;
                    const [moved] = this.tiles.splice(this.dragIndex, 1);
                    this.tiles.splice(index, 0, moved);
                    this.dragIndex = index;
                    this.dirty = true;
                },

                end() { this.dragIndex = null; },

                move(from, to) {
                    if (from === to) return;
                    const [moved] = this.tiles.splice(from, 1);
                    this.tiles.splice(to, 0, moved);
                    this.dirty = true;
                },

                reset() {
                    this.tiles = JSON.parse(JSON.stringify(this.saved));
                    this.dirty = false;
                },

                async save() {
                    this.saving = true;
                    try {
                        await this.$wire.saveLayout(this.tiles.map(t => t.id));
                        this.saved = JSON.parse(JSON.stringify(this.tiles));
                        this.dirty = false;
                    } finally {
                        this.saving = false;
                    }
                },
            }));
        });
    </script>
</x-filament-panels::page>
