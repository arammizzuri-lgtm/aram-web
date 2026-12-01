{{-- The site's menu, the Index: every page as a tile of frosted glass over
     the page it was opened on (brand 2026, design E "glass bento"). Each
     tile keeps its sheet number (A-00 Home … A-10 Contact), Projects and
     About carry a picture, H-01 Kurdistan's architectural heritage has a
     tile of its own beside the landmark of the day, and Contact is the gold
     tile. A modal <dialog> (site-index.js): it keeps the keyboard inside
     while open, closes with Escape or Close, and gives focus back to the
     Index button. One index for every page.
     The tiles are in the order they are seen (the large ones first), so the
     keyboard goes through them as the eye does; ← → between pages still go
     by sheet number. Contact spans what is left of the last row (--cs on a
     wide screen, --cs-p on a phone), whichever sheets are switched off.
     $sheets: SiteMenu::items(). $markHere: whether to mark the page the
     visitor is on. $langUrls: where the language links lead (default: this
     page in each language). --}}
@php
    $heritage = \App\Support\SiteMenu::heritage($markHere ?? true);
    $sxPics = \App\Support\SiteMenu::pictures();
    $sxMore = \App\Support\SiteMenu::tiles();
    $sxWa = whatsapp_url(bival('wa_text'));
    $sxDigits = fn ($n) => \App\Models\Landmark::digits($n);

    $sxBig = array_values(array_filter([
        collect($sheets)->firstWhere('key', 'projects'),
        collect($sheets)->firstWhere('key', 'about'),
    ]));
    $sxContact = collect($sheets)->firstWhere('key', 'contact');
    $sxSmall = collect($sheets)->reject(fn ($s) => in_array($s['key'], ['projects', 'about', 'contact'], true))->values()->all();
    $sxTiles = array_merge($sxBig, $heritage ? ['heritage'] : [], $sxSmall, $sxContact ? [$sxContact] : []);

    // cells taken before Contact: projects 2×2, about 1×2, the landmark of the day 1×2, the rest 1×1
    $sxCells = collect($sxBig)->sum(fn ($s) => $s['key'] === 'projects' ? 4 : 2)
        + ($heritage ? 1 + ($heritage['today'] ? 2 : 0) : 0) + count($sxSmall);
    $sxSpan = fn (int $cols) => $cols - ($sxCells % $cols);
@endphp
<dialog class="sx" id="siteIndex" aria-labelledby="sxTitle">
    <div class="sx__wrap">
        <header class="sx__head sx-g">
            <a class="sx__home" href="{{ site_url('/') }}">
                @include('partials.brand-logo', ['class' => 'sx__logo sx__logo--ink', 'tone' => 'ink'])
                @include('partials.brand-logo', ['class' => 'sx__logo sx__logo--plaster', 'tone' => 'plaster'])
            </a>
            <p class="sx__title" id="sxTitle">{{ bival('nav_index_title') }}</p>
            @include('partials.lang-switch', ['urls' => $langUrls ?? null, 'class' => 'lsw--sheet'])
            @if ($sxWa)
                <a class="sx__wa" href="{{ $sxWa }}" target="_blank" rel="noopener" data-wa="menu" aria-label="{{ bival('wa_cta') }}">
                    @include('partials.icon-whatsapp')
                </a>
            @endif
            <button class="sx__close" type="button" data-index-close>
                <span>{{ bival('nav_close') }}</span>
                <svg viewBox="0 0 14 14" aria-hidden="true"><path d="M2 2l10 10M12 2 2 12"/></svg>
            </button>
        </header>

        <nav class="sx__grid" aria-label="{{ bival('nav_menu') }}" style="--cs: {{ $sxSpan(5) }}; --cs-p: {{ $sxSpan(2) }}">
            @foreach ($sxTiles as $i => $s)
                @if ($s === 'heritage')
                    {{-- H-01: the heritage collection, and the landmark of the day beside it --}}
                    @if ($heritage['today'])
                        <a class="sx__today" href="{{ $heritage['today']['href'] }}">
                            @if ($heritage['today']['img'])<img class="sx__today-img" src="{{ $heritage['today']['img'] }}" alt="" loading="lazy" decoding="async">@endif
                            <span class="sx__today-text">
                                <span class="sx__today-tag">{{ bival('nav_today') }}</span>
                                <span class="sx__today-name">{{ $heritage['today']['name'] }}</span>
                                @if (filled($heritage['today']['place']))<span class="sx__today-place">{{ $heritage['today']['place'] }}</span>@endif
                            </span>
                        </a>
                    @endif
                    <a class="sx__h-head" href="{{ $heritage['href'] }}"@if ($heritage['here']) aria-current="page"@endif>
                        <span class="sx__code" dir="ltr">H-01</span>
                        @if (count($heritage['fan'] ?? []) === 3)
                            {{-- three more landmarks, laid out like prints --}}
                            <span class="sx__fan" aria-hidden="true">@foreach ($heritage['fan'] as $src)<img src="{{ $src }}" alt="" loading="lazy" decoding="async">@endforeach</span>
                        @endif
                        <span class="sx__h-label">{{ bival('landmarks_nav') }}</span>
                        <dl class="sx__figures">
                            <div><dd>{{ $sxDigits($heritage['count']) }}</dd><dt>{{ bival('landmarks_stat_landmarks') }}</dt></div>
                            @if ($heritage['years'])<div><dd>{{ $heritage['years'] }}</dd><dt>{{ bival('landmarks_stat_years') }}</dt></div>@endif
                        </dl>
                        @if ($heritage['here'])<span class="sx__here">{{ bival('nav_here') }}</span>@endif
                    </a>
                @else
                    {{-- the estimate's slider and Contact's buttons can't sit inside the tile's link: the tile and they share a cell --}}
                    @php $sxCell = ($s['key'] === 'estimate' && $sxMore['rate']) || $s['key'] === 'contact'; @endphp
                    @if ($sxCell)<div class="sx__cell sx__cell--{{ $s['key'] }}">@endif
                    <a class="sx__link" href="{{ $s['href'] }}" data-sheet="{{ $s['key'] }}"@if ($s['here']) aria-current="page"@endif>
                        <span class="sx__code" dir="ltr">{{ $s['code'] }}</span>
                        @if ($s['key'] === 'home')
                            {{-- Erbil's time, and whether the studio is open (site-index.js keeps it ticking) --}}
                            @php $sxNow = now('Asia/Baghdad'); $sxOpen = ! in_array($sxNow->dayOfWeek, $sxMore['hours']['closed'], true) && $sxNow->hour >= $sxMore['hours']['from'] && $sxNow->hour < $sxMore['hours']['to']; @endphp
                            <span class="sx__clock" data-clock data-from="{{ $sxMore['hours']['from'] }}" data-to="{{ $sxMore['hours']['to'] }}" data-closed="{{ implode(',', $sxMore['hours']['closed']) }}"
                                  data-open-text="{{ bival('nav_open') }}" data-closed-text="{{ bival('nav_closed') }}">
                                <b dir="ltr">{{ $sxDigits($sxNow->format('H:i')) }}</b>
                                <small><i class="{{ $sxOpen ? 'is-open' : '' }}"></i><span>{{ $sxOpen ? bival('nav_open') : str_replace('{time}', $sxDigits(sprintf('%d:00', $sxMore['hours']['from'])), bival('nav_closed')) }}</span></small>
                            </span>
                        @elseif ($s['key'] === 'about' && $sxMore['figures'])
                            <span class="sx__figs">
                                @foreach ($sxMore['figures'] as $k => $n)<span><b dir="ltr">{{ $sxDigits($n.($k === 'years' ? '+' : '')) }}</b><small>{{ bival('nav_fig_'.$k) }}</small></span>@endforeach
                            </span>
                            <span class="sx__about-line">{{ bival('nav_about_line') }}</span>
                        @elseif ($s['key'] === 'services' && $sxMore['services'])
                            <span class="sx__roll" data-roll>@foreach ($sxMore['services'] as $j => $name)<span @if ($j === 0) class="is-on"@endif>{{ $name }}</span>@endforeach</span>
                            <span class="sx__count">{{ str_replace('{n}', $sxDigits(count($sxMore['services'])), bival('nav_services_n')) }}</span>
                        @elseif ($s['key'] === 'process')
                            <span class="sx__steps" data-steps aria-hidden="true">@foreach ($sxMore['steps'] as $j => $step)@if ($j)<em></em>@endif<i class="{{ $j === 0 ? 'is-on' : '' }}" data-name="{{ $step }}">{{ $sxDigits($j + 1) }}</i>@endforeach</span>
                            <span class="sx__step-name">{{ $sxMore['steps'][0] }}</span>
                        @elseif ($s['key'] === 'map' && $sxMore['map'])
                            {{-- Erbil, with a pin where each project stands --}}
                            <span class="sx__map" aria-hidden="true">
                                @foreach ($sxMore['map']['tiles'] as $t)<img src="{{ $t['src'] }}" alt="" loading="lazy" decoding="async" style="left: {{ $t['x'] }}px; top: {{ $t['y'] }}px">@endforeach
                                @foreach ($sxMore['map']['pins'] as $p)<i style="left: {{ $p['x'] }}px; top: {{ $p['y'] }}px"></i>@endforeach
                            </span>
                            <span class="sx__credit" dir="ltr">© OpenStreetMap · CARTO</span>
                        @elseif ($s['key'] === 'careers')
                            <span class="sx__jobs">
                                @forelse ($sxMore['jobs'] as $job)
                                    <span class="sx__job"><b>{{ $job['title'] }}</b>@if (filled($job['place']))<small>{{ $job['place'] }}</small>@endif</span>
                                @empty
                                    <span class="sx__job sx__job--none">{{ bival('nav_jobs_none') }}</span>
                                @endforelse
                            </span>
                        @elseif ($s['key'] === 'journal' && $sxMore['essay'])
                            <span class="sx__essay">
                                <span class="sx__today-tag">{{ bival('nav_essay') }}</span>
                                <span class="sx__essay-title">{{ $sxMore['essay']['title'] }}</span>
                            </span>
                        @endif
                        <span class="sx__label">{{ $s['label'] }}</span>
                        @if ($s['key'] === 'contact')<span class="sx__start">{{ bival('nav_start') }}</span>@endif
                        @if ($s['here'])<span class="sx__here">{{ bival('nav_here') }}</span>@endif
                        <span class="sx__arrow" aria-hidden="true">→</span>
                        @if ($s['key'] === 'projects' && count($sxMore['covers']) >= 3)
                            {{-- several projects at once, the first the largest --}}
                            <span class="sx__covers" aria-hidden="true">
                                @foreach ($sxMore['covers'] as $src)<img class="sx__pic" src="{{ $src }}" alt="" loading="lazy" decoding="async">@endforeach
                            </span>
                        @elseif ($s['key'] === 'journal' && ! empty($sxMore['essay']['img']))
                            <img class="sx__pic" src="{{ $sxMore['essay']['img'] }}" alt="" loading="lazy" decoding="async">
                        @elseif (! empty($sxPics[$s['key']]))
                            <img class="sx__pic" src="{{ $sxPics[$s['key']]['src'] }}"@if (! empty($sxPics[$s['key']]['srcset'])) srcset="{{ $sxPics[$s['key']]['srcset'] }}" sizes="(max-width: 760px) 50vw, 25vw"@endif alt="" loading="lazy" decoding="async">
                        @endif
                    </a>
                    @if ($s['key'] === 'estimate' && $sxCell)
                        {{-- drag the area: a rough build cost, at the middle finish's rate --}}
                        @php $sxArea = 200; @endphp
                        <span class="sx__est" data-est data-low="{{ $sxMore['rate']['low'] }}" data-high="{{ $sxMore['rate']['high'] }}" data-text="{{ bival('nav_est_area') }}">
                            <small>{{ str_replace('{n}', $sxDigits($sxArea), bival('nav_est_area')) }}</small>
                            <input type="range" min="80" max="1000" step="10" value="{{ $sxArea }}" aria-label="m²">
                            <b dir="ltr">{{ \App\Support\CostEstimate::usd(round($sxArea * $sxMore['rate']['low'], -3)) }} – {{ \App\Support\CostEstimate::usd(round($sxArea * $sxMore['rate']['high'], -3)) }}</b>
                        </span>
                    @elseif ($s['key'] === 'contact')
                        <span class="sx__ways">
                            @if ($sxMore['contact']['wa'])<a class="sx__way sx__way--wa" href="{{ $sxMore['contact']['wa'] }}" target="_blank" rel="noopener" data-wa="menu-contact">@include('partials.icon-whatsapp') WhatsApp</a>@endif
                            <a class="sx__way" href="{{ $sxMore['contact']['tel'] }}">{{ bival('nav_call') }}</a>
                            <a class="sx__way" href="{{ $sxMore['contact']['mail'] }}">{{ bival('nav_email') }}</a>
                            <a class="sx__way" href="{{ $sxMore['contact']['visit'] }}">{{ bival('visit_link') }}</a>
                        </span>
                    @endif
                    @if ($sxCell)</div>@endif
                @endif
            @endforeach
        </nav>
    </div>
</dialog>
