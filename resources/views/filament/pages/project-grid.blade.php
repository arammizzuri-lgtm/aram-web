{{--
    Homepage grid: the homepage's Selected Work (design 11, 2026-12-02).

    The rows copy `.bp__g` in public/brand.css: three rows, dense column flow,
    cells 3 : 2, and every tile's footprint the size chosen on the project, or on
    Auto its place by the rhythm in ProjectGrid::RHYTHM (= SIZES in
    public/brand.js). Keep them in step, or this preview stops telling the truth.
    Styled in admin.css, "The homepage grid".

    Everything is client-side until "Save the grid", so dragging is instant and a
    mis-drag costs nothing (Ctrl+Z steps back). Moves made while a category is
    chosen only reorder that category's projects among their own places.
    wire:ignore keeps Livewire from patching the DOM out from under Alpine
    mid-drag.
--}}
@use('App\Filament\Pages\ProjectGrid')
@use('Filament\Support\Icons\Heroicon')
<x-filament-panels::page>
    <div class="amg" wire:ignore
         x-data="projectGrid(@js($tiles), @js(ProjectGrid::RHYTHM), @js($layouts), @js(__('filament-panels::unsaved-changes-alert.body')))"
         :class="{ 'is-frame': mode === 'frame', 'is-swap-mode': mode === 'swap', 'is-phone': phone, 'is-play': play, 'is-moving': dragIds || trayId !== null, 'is-tiny': !phone && zoom < .55 }"
         :style="vars()"
         @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }"
         @keydown.window="key($event)">

        <div class="amg__bar">
            <div class="am-seg" role="group" aria-label="What a click or a drag does">
                <button type="button" :aria-pressed="mode === 'arrange'" @click="setMode('arrange')">Arrange</button>
                <button type="button" :aria-pressed="mode === 'swap'" @click="setMode('swap')">Swap</button>
                <button type="button" :aria-pressed="mode === 'frame'" @click="setMode('frame')">Frame photos</button>
            </div>
            <p class="aram-card__note amg__hint" x-show="mode === 'arrange'"><span class="am-mouse">Drag a tile to move it; tile 1 is the first visitors see. Click a tile for its size, place and cover, or Shift-click to choose several.</span><span class="am-touch">Tap a tile for its size, its place and its cover. Tile 1 is the first visitors see.</span></p>
            <p class="aram-card__note amg__hint" x-show="mode === 'swap'" x-cloak>Click two tiles, or drag one onto another, and they trade places. The sizes stay where they are, so the rows keep their shape.</p>
            <p class="aram-card__note amg__hint" x-show="mode === 'frame'" x-cloak>Drag a photograph inside its tile to choose the part that shows. The same part is used wherever this cover is cropped.</p>
            <div class="am-line">
                <button type="button" class="am-btn" @click="undo()" :disabled="!past.length" title="Undo (Ctrl+Z)" aria-label="Undo">{{ \Filament\Support\generate_icon_html(Heroicon::OutlinedArrowUturnLeft) }}</button>
                <button type="button" class="am-btn" @click="redo()" :disabled="!future.length" title="Redo (Ctrl+Shift+Z)" aria-label="Redo">{{ \Filament\Support\generate_icon_html(Heroicon::OutlinedArrowUturnRight) }}</button>
                <div class="amg__menu" @click.outside="menu = false">
                    <button type="button" class="am-btn" :aria-expanded="menu" @click="menu = !menu">Layouts<span class="am-count" x-show="layouts.length" x-text="layouts.length"></span></button>
                    <div class="amg__drop" x-show="menu" x-cloak x-transition.opacity>
                        <p class="aram-card__note">Keep this arrangement under a name: its order, sizes, covers, framing and hidden tiles. One brought back still has to be saved.</p>
                        <form class="amg__keep" @submit.prevent="keep()">
                            <input class="am-field" type="text" x-model="layoutName" maxlength="80" placeholder="Summer 2027" aria-label="Name of the layout">
                            <button type="submit" class="am-btn" :disabled="!layoutName.trim()">Keep</button>
                        </form>
                        <template x-for="l in layouts" :key="l.id">
                            <div class="amg__kept">
                                <span :title="l.name"><span x-text="l.name"></span> <small x-text="l.when"></small></span>
                                <button type="button" class="am-btn am-btn--small" @click="applyLayout(l)">Use</button>
                                <button type="button" class="amg__x" @click="forget(l)" :aria-label="'Delete ' + l.name" :title="'Delete ' + l.name">{{ \Filament\Support\generate_icon_html(Heroicon::OutlinedTrash) }}</button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
        <section class="aram-card" aria-label="The rows">
            {{-- the words above the rows: choosing one shows the rows as visitors see them after that word --}}
            <div class="amg__words" role="group" aria-label="The words above the rows">
                @foreach ($words as $w)
                    <button type="button" class="amg__word" data-label="{{ $w['label'] }}" data-key="{{ $w['key'] }}" :class="cat === @js($w['key']) && 'is-on'" :aria-pressed="cat === @js($w['key'])" @click="choose(@js($w['key']))">
                        <span class="amg__w">{{ $w['label'] }}<sup>{{ $w['count'] }}</sup></span>
                        @if ($w['latest'])
                            <span class="amg__lt" title="{{ $w['latest'] }}">{{ $w['year'] }} {{ $w['latest'] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
            <header class="amg__view">
                <div class="am-seg am-seg--small" role="group" aria-label="Screen">
                    <button type="button" :aria-pressed="!phone" @click="phone = false">Computer</button>
                    <button type="button" :aria-pressed="phone" @click="phone = true">Phone</button>
                </div>
                <button type="button" class="am-btn am-btn--small" :class="play && 'is-on'" @click="togglePlay()" x-text="play ? 'Stop' : 'Play'" title="The rows drift as on the homepage">Play</button>
                <label class="amg__check" title="Visits in the last {{ ProjectGrid::VISIT_DAYS }} days"><input type="checkbox" class="fi-checkbox-input" x-model="showVisits"> Visits</label>
                <div class="amg__zoom" x-show="!phone">
                    <label>Zoom <input type="range" min="0.25" max="1.6" step="0.05" x-model.number="zoom" @input="keepZoom()"></label>
                    <button type="button" class="am-btn am-btn--small" @click="fit()" title="One round of tiles across the screen">Fit</button>
                </div>
            </header>
        <div class="amg__frame" x-ref="frame" @mouseenter="hover = true" @mouseleave="hover = false">
            <div class="amg__rows" x-ref="rows" @dragover.prevent>
                <template x-for="(tile, index) in view()" :key="tile.id">
                    <article class="amg__t"
                             :class="['amg__t--' + size(index, tile), tile.size !== 'default' ? 'is-set' : '', dragIds?.includes(tile.id) ? 'is-dragging' : '', sel.includes(tile.id) && mode === 'arrange' && !play ? 'is-sel' : '', swapFrom === tile.id || swapOver === tile.id ? 'is-swap' : '']"
                             :draggable="mode !== 'frame' && !play"
                             tabindex="0" :aria-label="(index + 1) + '. ' + tile.name"
                             @keydown.enter.self="pick(tile, $event)" @keydown.space.self.prevent="pick(tile, $event)"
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
                        <div class="amg__pos" x-text="index + 1" :title="tile.size === 'default' ? '' : 'Its size is chosen by hand'"></div>
                        <div class="amg__body">
                            <div class="amg__name" x-text="tile.name"></div>
                            <div class="amg__meta" x-text="tile.meta"></div>
                        </div>
                        <span class="amg__vis" x-show="showVisits" :title="visits(tile)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span x-text="tile.visits"></span>
                        </span>
                        <div class="amg__tools" role="group" aria-label="Tile size">
                            <template x-for="opt in sizes" :key="opt.value">
                                <button type="button" class="amg__sz" :class="tile.size === opt.value ? 'is-on' : ''" :title="opt.title" :aria-pressed="tile.size === opt.value" @click.stop="setSize(tile, opt.value)" x-text="opt.label"></button>
                            </template>
                        </div>
                        <div class="amg__mvs">
                            <button type="button" class="amg__mv" title="To the start" aria-label="To the start" @click.stop="toEnd([tile.id], true)">⇤</button>
                            <button type="button" class="amg__mv" title="To the end" aria-label="To the end" @click.stop="toEnd([tile.id], false)">⇥</button>
                        </div>
                    </article>
                </template>
                {{-- the rows loop: the start comes round again (the whole round while playing) --}}
                <template x-if="view().length && !play">
                    <span class="amg__again">and round again</span>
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
        </section>
        <p class="aram-card__note" x-show="!cat">Choose a word to see the rows as a visitor does after choosing it. The words are the first five categories with a project here; their order is set under <a class="aram-card__link" {{ \Filament\Support\generate_href_html($categoriesUrl) }}>Categories</a>.</p>
        <p class="aram-card__note" x-show="cat" x-cloak>
            The rows after a visitor chooses <b x-text="catLabel()"></b>: <span x-text="view().length"></span> tiles.
            Moves here only reorder these projects among their own places.
            <button type="button" class="aram-card__link" @click="choose(null)">Show all</button>
        </p>

        {{-- kept off the homepage: drag a tile here to hide it; drag one back onto the rows, or Put back --}}
        <section class="amg__off">
            <h2 class="aram-card__title">Hidden from the homepage<span class="am-count" x-show="hiddenTiles().length" x-text="hiddenTiles().length"></span></h2>
            <p class="aram-card__note">Still on the Projects page and the map.</p>
            <div class="amg__tray" :class="trayOver && 'is-over'"
                 @dragover.prevent="trayOver = !!dragIds && mode === 'arrange'" @dragleave="trayOver = false" @drop.prevent="dropOnTray()">
                <template x-for="t in hiddenTiles()" :key="'h' + t.id">
                    <div class="amg__off-item" draggable="true" @dragstart="trayStart(t, $event)" @dragend="trayId = null" title="Drag it onto the rows to put it back where you drop it">
                        <img class="amg__off-thumb" :src="t.cover" alt="">
                        <span x-text="t.name"></span>
                        <button type="button" class="aram-card__link" @click="putBack(t)">Put back</button>
                    </div>
                </template>
                <p class="aram-card__note" x-show="!hiddenTiles().length">None. Drag a tile here, or click it and choose Hide.</p>
            </div>
        </section>

        @if ($excluded)
            <section class="amg__off">
                <h2 class="aram-card__title">Not on the rows<span class="am-count">{{ count($excluded) }}</span></h2>
                <p class="aram-card__note">Open one to change it.</p>
                <div class="amg__off-list">
                    @foreach ($excluded as $item)
                        <a class="amg__off-item" {{ \Filament\Support\generate_href_html($item['editUrl']) }}>
                            @if ($item['cover'])
                                <img class="amg__off-thumb" src="{{ $item['cover'] }}" alt="">
                            @else
                                <span class="amg__off-thumb"></span>
                            @endif
                            <span>{{ $item['name'] }}</span>
                            <small>{{ $item['reason'] }}</small>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- in view while there is something to do: what is chosen, and Save --}}
        <div class="amg__dock">
            <div class="amg__sel" x-show="sel.length && mode === 'arrange' && !play" x-cloak x-transition.opacity>
                <div class="amg__sel-n">
                    <b x-text="sel.length === 1 ? picked()[0]?.name : sel.length + ' tiles chosen'"></b>
                    <small x-text="sel.length === 1 ? visits(picked()[0]) : 'Drag any of them to move them together'"></small>
                </div>
                <div class="am-seg am-seg--small" role="group" aria-label="Size on the rows">
                    <template x-for="opt in sizes" :key="opt.value">
                        <button type="button" :aria-pressed="picked().every(t => t.size === opt.value)" :title="opt.title" @click="sizeSel(opt.value)" x-text="opt.word"></button>
                    </template>
                </div>
                <div class="amg__acts">
                    <button type="button" class="am-btn am-btn--small" @click="toEnd(sel, true)" title="To the start of the rows">To the start</button>
                    <button type="button" class="am-btn am-btn--small" @click="nudge(-1)">Earlier</button>
                    <button type="button" class="am-btn am-btn--small" @click="nudge(1)">Later</button>
                    <button type="button" class="am-btn am-btn--small" @click="toEnd(sel, false)" title="To the end of the rows">To the end</button>
                    <button type="button" class="am-btn am-btn--small" x-show="sel.length === 2" @click="swap(sel[0], sel[1])" title="They trade places; the sizes stay where they are">Swap the two</button>
                    <button type="button" class="am-btn am-btn--small" @click="hide(sel)" title="Off the homepage rows; still live everywhere else">Hide</button>
                    <a class="am-btn am-btn--small" x-show="sel.length === 1" :href="picked()[0]?.editUrl">Open the project</a>
                </div>
                <button type="button" class="amg__x" @click="sel = []" title="Choose nothing (Esc)" aria-label="Choose nothing">{{ \Filament\Support\generate_icon_html(Heroicon::OutlinedXMark) }}</button>
                <div class="amg__photos" x-show="sel.length === 1 && picked()[0]?.covers.length > 1">
                    <template x-for="c in (sel.length === 1 ? picked()[0]?.covers || [] : [])" :key="c.ref">
                        <button type="button" class="amg__photo" :class="c.ref === picked()[0]?.coverRef && 'is-on'" @click="pickCover(picked()[0], c)" title="Make this the cover" aria-label="Make this the cover">
                            <img :src="c.url" alt="" loading="lazy">
                        </button>
                    </template>
                </div>
            </div>
            <div class="aram-form-actions" x-show="dirty || saving" x-cloak x-transition.opacity>
                <span class="aram-form-actions__note">Not saved yet</span>
                <x-filament::button color="gray" x-on:click="reset()">Discard</x-filament::button>
                <x-filament::button x-on:click="save()" x-bind:disabled="saving">
                    <span x-text="saving ? 'Saving…' : 'Save the grid'">Save the grid</span>
                </x-filament::button>
            </div>
        </div>
    </div>

    <script>
        // Arriving by the panel's quick page switch, Alpine is already running and
        // alpine:init will not come again: register straight away then.
        (window.Alpine ? (fn) => fn() : (fn) => document.addEventListener('alpine:init', fn))(() => {
            Alpine.data('projectGrid', (initial, rhythm, layouts, leaveSaying) => ({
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

                init() {
                    this.savedSnap = this.snap();
                    // another page of the admin opened with the grid not saved: ask first, as the forms do
                    this.leaving = (e) => { if (this.dirty && !confirm(leaveSaying)) e.preventDefault(); };
                    document.addEventListener('livewire:navigate', this.leaving);
                },
                destroy() { document.removeEventListener('livewire:navigate', this.leaving); },

                // a chosen size wins; Auto follows the rhythm, which runs on past the end as the homepage repeats short lists
                size(n, tile) { return { small: 'S', wide: 'W', large: 'L' }[tile.size] || rhythm[n % rhythm.length]; },

                // the tiles on the rows right now: on the homepage, and in the chosen category
                inView(t) { return t.home && (!this.cat || t.cats.includes(this.cat)); },
                view() { return this.tiles.filter(t => this.inView(t)); },
                hiddenTiles() { return this.tiles.filter(t => !t.home); },
                copies() { const v = this.view(); return this.play ? v : v.slice(0, 4); },
                picked() { return this.tiles.filter(t => this.sel.includes(t.id)); },
                visits(t) { return `${t?.visits ?? 0} ${t?.visits === 1 ? 'visit' : 'visits'} in {{ ProjectGrid::VISIT_DAYS }} days`; },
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

                // one place earlier or later: the way without a drag (a phone, a keyboard)
                nudge(by) {
                    this.change(() => {
                        const v = this.view(), group = v.filter(t => this.sel.includes(t.id)), rest = v.filter(t => !this.sel.includes(t.id));
                        rest.splice(Math.max(0, v.indexOf(group[0]) + by), 0, ...group);
                        this.commit(rest);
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
                    this.end();   // the tile has left the rows, so its own dragend never comes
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
