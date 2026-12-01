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
                        <span class="sx__h-label">{{ bival('landmarks_nav') }}</span>
                        <dl class="sx__figures">
                            <div><dd>{{ $sxDigits($heritage['count']) }}</dd><dt>{{ bival('landmarks_stat_landmarks') }}</dt></div>
                            @if ($heritage['years'])<div><dd>{{ $heritage['years'] }}</dd><dt>{{ bival('landmarks_stat_years') }}</dt></div>@endif
                        </dl>
                        @if ($heritage['here'])<span class="sx__here">{{ bival('nav_here') }}</span>@endif
                    </a>
                @else
                    <a class="sx__link" href="{{ $s['href'] }}" data-sheet="{{ $s['key'] }}"@if ($s['here']) aria-current="page"@endif>
                        <span class="sx__code" dir="ltr">{{ $s['code'] }}</span>
                        <span class="sx__label">{{ $s['label'] }}</span>
                        @if ($s['key'] === 'contact')<span class="sx__start">{{ bival('nav_start') }}</span>@endif
                        @if ($s['here'])<span class="sx__here">{{ bival('nav_here') }}</span>@endif
                        <span class="sx__arrow" aria-hidden="true">→</span>
                        @if (! empty($sxPics[$s['key']]))
                            <img class="sx__pic" src="{{ $sxPics[$s['key']]['src'] }}"@if (! empty($sxPics[$s['key']]['srcset'])) srcset="{{ $sxPics[$s['key']]['srcset'] }}" sizes="(max-width: 760px) 50vw, 25vw"@endif alt="" loading="lazy" decoding="async">
                        @endif
                    </a>
                @endif
            @endforeach
        </nav>
    </div>
</dialog>
