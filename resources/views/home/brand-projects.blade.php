{{-- Selected work (approved 2026-12-02): the categories as large outlined
     words, each with its photos and its latest project underneath (bar 04),
     a search whose hint cycles through searches that find something, and
     every project on three rows that drift sideways (design 11). On a
     computer a tile opens sideways into a panel in the opposite colour with
     a small map; on a phone a tap opens a sheet from the bottom. A click
     opens the project viewer as before.
     The cards keep the hooks the rest of the page uses (.pgc, data-index,
     data-categories, .pgc__link, the heart); brand.js lays them out on the
     rows, clones them to fill the loop, and filters them. --}}
@php
    $lang = site_lang();
    $second = $lang === 'ar' ? 'ar' : 'ku';
    $pageCount = $projects->filter(fn ($p) => $p->hasPage())->count();
    // map-only projects, ones kept off the homepage, and any still without a
    // photo have no tile; the keys are kept so data-index still lines up with
    // the viewer
    $cards = $projects->reject(fn ($p) => $p->map_only || $p->on_home === false || ! $p->coverThumbUrl());
    $newest = fn ($list) => $list->sortByDesc(fn ($p) => (int) $p->endYear())->values();
    $usedCats = $cards->flatMap(fn ($p) => $p->categoryKeys())->unique();
    $cats = collect([['all', bival('filter_all'), $cards]])
        ->merge($categories->filter(fn ($c) => $usedCats->contains($c->key))->take(5)
            ->map(fn ($c) => [$c->key, bi($c->name, $c->name_ku, $c->name_ar), $cards->filter(fn ($p) => in_array($c->key, $p->categoryKeys(), true))]));
    // the search hint: towns, categories and years, kept only if they find something
    $finds = fn ($w) => $cards->contains(fn ($p) => str_contains($p->searchText(), mb_strtolower($w)));
    $towns = $cards->map(fn ($p) => trim(preg_split('/[,،]/u', $p->cityLabel($lang))[0] ?? ''));
    $years = $cards->map(fn ($p) => $p->endYear())->sortDesc();
    $examples = collect([$towns, $cats->skip(1)->map(fn ($c) => $c[1]), $years])
        ->map(fn ($l) => $l->filter()->unique()->filter($finds)->values()->take(3))
        ->pipe(fn ($l) => collect(range(0, 2))->flatMap(fn ($n) => $l->map(fn ($x) => $x[$n] ?? null)))
        ->filter()->unique()->values();
@endphp
<section class="bp b-sec" id="projects">
    <div class="b-wrap">
        <div class="bp__head">
            <p class="b-label" {!! bitext('pg_label') !!}>{{ bival('pg_label') }}</p>
            <h2 class="b-h2" {!! bitext('pg_title') !!}>{{ bival('pg_title') }}</h2>
        </div>

        <div class="bp__bar">
            @if ($cats->count() > 2)
                <div class="bp__cats" role="group" aria-label="{{ bival('pg_title') }}">
                    @foreach ($cats as $n => [$key, $label, $list])
                        @php $sorted = $newest($list); $latest = $sorted->first(); @endphp
                        <button class="bp__cat{{ $n ? '' : ' is-on' }}" type="button" data-filter="{{ $key }}" aria-pressed="{{ $n ? 'false' : 'true' }}">
                            <span class="bp__w" data-t="{{ $label }}" dir="auto">{{ $label }}</span><sup class="bp__n">{{ $list->count() }}</sup>
                            <span class="bp__stack" aria-hidden="true">
                                @foreach ($sorted->take(3)->reverse() as $p)
                                    <img src="{{ $p->coverThumbUrl() }}" alt="" loading="lazy" decoding="async">
                                @endforeach
                            </span>
                            @if ($latest)
                                <span class="bp__lt"><span><em>{{ $latest->endYear() }}</em> <bdi>{{ bi($latest->name, $latest->name_ku, $latest->name_ar) }}</bdi></span></span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endif
            <label class="bp__search">
                <i class="bp__sl" aria-hidden="true"></i>
                <input type="search" aria-label="{{ bival('pg_search') }}" autocomplete="off" dir="auto">
                @if ($examples->isNotEmpty())
                    <span class="bp__eg" aria-hidden="true" data-eg="{{ $examples->toJson(JSON_UNESCAPED_UNICODE) }}"><span {!! bitext('pg_try') !!}>{{ bival('pg_try') }}</span> <span class="bp__hw">{{ $examples->first() }}</span></span>
                @endif
            </label>
        </div>
    </div>

    <div class="bp__slider">
        <div class="bp__mq">
            <div class="bp__belt" id="bpBelt" dir="ltr">
                @foreach ($cards as $i => $project)
                    @php
                        $name = bi($project->name, $project->name_ku, $project->name_ar);
                        $desc = \Illuminate\Support\Str::limit(trim(strip_tags((string) $project->tr('desc'))), 170);
                    @endphp
                    <article class="pgc" data-index="{{ $i }}" data-size="{{ $project->size }}" data-category="{{ $project->category }}" data-categories="{{ implode(' ', $project->categoryKeys()) }}" data-name="{{ $project->name }}" data-search="{{ $project->searchText() }}">
                        <div class="bp__box">
                            <div class="bp__ph"><img src="{{ $project->coverThumbUrl() }}" alt="{{ $name }}" loading="lazy" decoding="async" draggable="false" style="object-position: {{ $project->coverPosition() }}"></div>
                            <div class="bp__info{{ $project->lat && $project->lng ? '' : ' no-map' }}">
                                <div>
                                    <span class="b-status b-status--{{ $project->statusClass() }}">{{ $lang === 'en' ? $project->statusBadge() : $project->statusLabel($second) }}</span>
                                    <span class="bp__nm" dir="auto">{{ $name }}</span>
                                    <span class="bp__pl" dir="auto">{{ collect([$project->cityLabel($lang), $project->endYear()])->filter()->implode(' · ') }}</span>
                                    @if ($desc !== '')
                                        <p class="bp__ds" dir="auto">{{ $desc }}</p>
                                    @endif
                                </div>
                                @if ($project->lat && $project->lng)
                                    <div class="bp__map" data-lat="{{ $project->lat }}" data-lng="{{ $project->lng }}"><small>© OpenStreetMap © CARTO</small></div>
                                @endif
                            </div>
                        </div>
                        {{-- the tile's own address: a plain click opens the viewer, the link
                             lets a visitor open the page in a new tab, and search engines find it --}}
                        <a class="pgc__link" href="{{ $project->pageUrl($lang) }}" draggable="false" aria-label="{{ $name }}"></a>
                        @if ($project->hasPage())
                            <button class="pgc__save" type="button" data-save="{{ $project->slug }}" data-save-at="grid" aria-pressed="false" aria-label="{{ bival('save_add') }}">
                                @include('partials.icon-heart')
                            </button>
                        @endif
                    </article>
                @endforeach
            </div>
        </div>
        <button class="bp__nav bp__nav--prev" type="button" data-d="-1" aria-label="{{ bival('pp_prev') }}" hidden>‹</button>
        <button class="bp__nav" type="button" data-d="1" aria-label="{{ bival('pp_next') }}" hidden>›</button>
    </div>

    <div class="b-wrap">
        <div class="pg__empty" id="pgEmpty" hidden>
            <p {!! bitext('pg_empty') !!}>{{ bival('pg_empty') }}</p>
        </div>
        <div class="bp__foot" hidden>
            <div class="bp__prog"><i></i></div>
            <button class="bp__pause" type="button" aria-pressed="false" data-pause="{{ bival('clients_pause') }}" data-play="{{ bival('clients_play') }}">{{ bival('clients_pause') }}</button>
        </div>
        <div class="bp__more">
            <a class="b-btn b-btn--line" href="{{ site_url('/projects') }}">{{ str_replace('{n}', (string) $pageCount, bival('pg_show_all')) }}</a>
        </div>
    </div>

    <div class="bp__sheet" role="dialog" aria-label="{{ bival('pg_title') }}" hidden>
        <div class="bp__grip"></div>
        <div class="bp__sheet-body"></div>
        <div class="bp__acts">
            <a class="bp__go" href="#" {!! bitext('pg_view_project') !!}>{{ bival('pg_view_project') }}</a>
            <button class="bp__x" type="button" aria-label="{{ bival('nav_close') }}">×</button>
        </div>
    </div>
</section>
