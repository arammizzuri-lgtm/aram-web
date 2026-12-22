{{-- Services (brand guideline 2026, pick 06C): three tabs — Architecture,
     Interiors, Build with Dehat — the studio's seven services sorted under
     them. Each panel: a project's picture on seven columns, the words on
     five. The picture is the first project the panel's services lead to.
     The tabs are real tabs (arrow keys move between them, brand.js); with
     no script all three panels simply stand one under the other. --}}
@php
    $svcAll = \App\Support\Services::all();
    // by their place in Services::all(): design, exterior, tendering · interiors, furniture, brands · construction
    $svcGroups = [[0, 1, 4], [2, 5, 6], [3]];
    $svcPanels = [];
    foreach ($svcGroups as $g => $idx) {
        $items = collect($idx)->map(fn ($i) => $svcAll[$i] ?? null)->filter()->values();
        $pick = $items->flatMap(fn ($s) => \App\Support\Services::projects($s, $projects))
            ->first(fn ($p) => ! $p->map_only && $p->coverImage());
        // the pictures chosen for the tab in the admin (Website content → Services), else the project's cover
        $imgs = collect(json_decode(setting('services_imgs_'.($g + 1)), true) ?: [])->map(fn ($i) => \App\Models\Project::resolveImage($i))->filter()->values();
        $svcPanels[] = ['n' => $g + 1, 'items' => $items, 'project' => $pick, 'imgs' => $imgs, 'go' => \App\Support\Services::link($items->first(), $projects)];
    }
@endphp
<section class="bs b-sec b-sec--lime" id="services">
    <div class="b-wrap">
        <div class="b-split">
            <div><p class="b-label" {!! bitext('services_label') !!}>{{ bival('services_label') }}</p></div>
            <h2 class="b-h2" {!! bitext('services_title') !!}>{{ bival('services_title') }}</h2>
        </div>

        <div class="bs__tabs" role="tablist" aria-label="{{ bival('services_title') }}">
            @foreach ($svcPanels as $p)
                <button class="bs__tab" type="button" role="tab" id="bsTab{{ $p['n'] }}" aria-controls="bsPanel{{ $p['n'] }}"
                        aria-selected="{{ $p['n'] === 1 ? 'true' : 'false' }}" @if ($p['n'] !== 1) tabindex="-1" @endif>
                    <small>0{{ $p['n'] }}</small><span {!! bitext('services_tab_'.$p['n']) !!}>{{ bival('services_tab_'.$p['n']) }}</span>
                </button>
            @endforeach
        </div>

        @foreach ($svcPanels as $p)
            <div class="bs__panel" role="tabpanel" id="bsPanel{{ $p['n'] }}" aria-labelledby="bsTab{{ $p['n'] }}" @if ($p['n'] !== 1) data-hidden @endif>
                <div class="bs__img" @if ($p['imgs']->count() > 1) data-rotate @endif>
                    @if ($p['imgs']->isNotEmpty())
                        @foreach ($p['imgs'] as $i => $src)
                            <img src="{{ $src }}" alt="{{ $i ? '' : bival('services_tab_'.$p['n']) }}" @if ($i) aria-hidden="true" @else class="is-on" @endif loading="lazy" decoding="async">
                        @endforeach
                    @elseif ($p['project'])
                        <img src="{{ $p['project']->thumbUrl($p['project']->coverImage()) }}" alt="{{ bi($p['project']->name, $p['project']->name_ku, $p['project']->name_ar) }}" loading="lazy" decoding="async" style="object-position: {{ $p['project']->coverPosition() }}">
                    @endif
                </div>
                <div class="bs__text">
                    <h3 class="b-h3" {!! bitext('services_tab_'.$p['n']) !!}>{{ bival('services_tab_'.$p['n']) }}</h3>
                    <ul class="bs__list">
                        @foreach ($p['items'] as $s)
                            <li>
                                <b dir="auto">{{ slot($s['en'], $s['ku']) }}</b>
                                <span dir="auto">{{ slot($s['den'], $s['dku']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <a class="b-tlink" href="{{ $p['go']['href'] }}">{{ slot($p['go']['en'], $p['go']['ku']) }} <span aria-hidden="true">{{ $p['go']['arrow'] }}&#xFE0E;</span></a>
                </div>
            </div>
        @endforeach
        <a class="b-tlink bs__all" href="{{ site_url('/services') }}"><span {!! bitext('services_title') !!}>{{ bival('services_title') }}</span> <span aria-hidden="true">→</span></a>
    </div>
</section>
