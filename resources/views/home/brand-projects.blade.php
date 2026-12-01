{{-- Selected work (brand guideline 2026, pick 02E): one large project and
     eight cards on the grid, chips to filter in place, and a button to the
     full list on /projects. The cards keep the old grid's hooks (#pgGrid,
     .pgc, data-index, .pgc__img[data-src]) so script.js still lazy-loads
     them, filters them and opens the project viewer; brand.js shows only
     the first nine that pass the filter. --}}
@php
    $pageCount = $projects->filter(fn ($p) => $p->hasPage())->count();
    $pgcSecond = site_lang() === 'ar' ? 'ar' : 'ku';
    $usedCats = $projects->reject(fn ($p) => $p->map_only)->flatMap(fn ($p) => $p->categoryKeys())->unique();
    $chips = $categories->filter(fn ($c) => $usedCats->contains($c->key))->take(5);
@endphp
<section class="bp b-sec" id="projects">
    <div class="b-wrap">
        <div class="bp__head">
            <div>
                <p class="b-label" {!! bitext('pg_label') !!}>{{ bival('pg_label') }}</p>
                <h2 class="b-h2" {!! bitext('pg_title') !!}>{{ bival('pg_title') }}</h2>
            </div>
            @if ($chips->count() > 1)
                <div class="bp__chips" role="group" aria-label="{{ bival('pg_title') }}">
                    <button class="b-chip pgf-btn active" type="button" data-filter="all" {!! bitext('filter_all') !!}>{{ bival('filter_all') }}</button>
                    @foreach ($chips as $cat)
                        <button class="b-chip pgf-btn" type="button" data-filter="{{ $cat->key }}" dir="auto">{{ bi($cat->name, $cat->name_ku, $cat->name_ar) }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="bp__grid" id="pgGrid">
            @foreach ($projects as $i => $project)
                {{-- map-only projects, and any still without a photo, have no card;
                     the loop index is kept so data-index still lines up with the viewer --}}
                @if ($project->map_only || ! $project->coverThumbUrl()) @continue @endif
                <article class="pgc" data-index="{{ $i }}" data-category="{{ $project->category }}" data-categories="{{ implode(' ', $project->categoryKeys()) }}" data-name="{{ $project->name }}" data-search="{{ $project->searchText() }}">
                    <div class="pgc__inner">
                        <img class="pgc__img" data-src="{{ $project->coverThumbUrl() }}" src="" alt="{{ bi($project->name, $project->name_ku, $project->name_ar) }}" loading="lazy" decoding="async" style="object-position: {{ $project->coverPosition() }}">
                    </div>
                    <div class="pgc__meta">
                        <span class="b-status b-status--{{ $project->statusClass() }}">{{ site_lang() === 'en' ? $project->statusBadge() : $project->statusLabel($pgcSecond) }}</span>
                        <h3 class="pgc__name" dir="auto">{{ bi($project->name, $project->name_ku, $project->name_ar) }}</h3>
                        <p class="pgc__place">{{ site_lang() === 'en' ? $project->metaLabel() : $project->metaLabelIn($pgcSecond) }}</p>
                    </div>
                    {{-- the card's own address: a plain click opens the viewer, the link
                         lets a visitor open the page in a new tab, and search engines find it --}}
                    <a class="pgc__link" href="{{ $project->pageUrl(site_lang()) }}" draggable="false" aria-label="{{ bi($project->name, $project->name_ku, $project->name_ar) }}"></a>
                    @if ($project->hasPage())
                        <button class="pgc__save" type="button" data-save="{{ $project->slug }}" data-save-at="grid" aria-pressed="false" aria-label="{{ bival('save_add') }}">
                            @include('partials.icon-heart')
                        </button>
                    @endif
                </article>
            @endforeach
        </div>

        <div class="pg__empty" id="pgEmpty" hidden>
            <p {!! bitext('pg_empty') !!}>{{ bival('pg_empty') }}</p>
        </div>

        <div class="bp__more">
            <a class="b-btn b-btn--line" href="{{ site_url('/projects') }}">{{ str_replace('{n}', (string) $pageCount, bival('pg_show_all')) }}</a>
        </div>
    </div>
</section>
