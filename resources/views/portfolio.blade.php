@php
    // English at /, Kurdish at /ku — the page arrives in its language, so
    // search engines and link previews read the version they were sent to.
    $isKu = site_rtl();   // right to left: Kurdish or Arabic
    $seoTitle = bival('seo_title');
    $seoDescription = bival('seo_description');
    $ogImage = share_card('/');
@endphp
<!DOCTYPE html>
<html lang="{{ site_lang() }}" dir="{{ $isKu ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    @include('partials.seo-alternates', ['path' => '/'])
    @include('partials.site-verification')

    {{-- Social link preview (Facebook / WhatsApp / iMessage / LinkedIn / X).
         The image is the studio's hero mark; ?v busts the aggressive caches
         these platforms keep, whenever the file is re-generated. Absolute URLs
         come from APP_URL, so that must be the live domain in production. --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Aram Mizuri Architecture">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ site_url('/') }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:secure_url" content="{{ $ogImage }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seoTitle }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $seoTitle }}">
    @include('partials.studio-schema', ['image' => $ogImage, 'description' => $seoDescription])

    {{-- Fonts load without blocking. A stylesheet in the head holds up every
         script on the page until it answers, so a slow fonts.googleapis.com
         used to stall script.js — and with it the loader that is supposed to
         explain the wait. Loading it as `print` takes it off that critical
         path; the onload promotes it to `all` the moment it arrives. The
         faces already carry display=swap, so text is readable in the fallback
         either way, and <noscript> covers the no-JS case. --}}
    @php $fontsHref = asset('fonts/brand-fonts.css').'?v='.filemtime(public_path('fonts/brand-fonts.css')); @endphp
    <link href="{{ $fontsHref }}" rel="stylesheet" media="print" onload="this.media='all';this.onload=null">
    <noscript><link href="{{ $fontsHref }}" rel="stylesheet"></noscript>
    {{-- Kurdish sun — same mark as the loader --}}
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- The loader plays once every 12 hours: back on the homepage within 12
         hours of last seeing it, it is hidden before it can paint (script.js,
         initLoader, keeps the time). --}}
    <script>
        try {
            // The loader is a welcome, shown once every 12 hours on this device
            // (script.js stores when it was last seen).
            if (Date.now() - Number(localStorage.getItem('am_loader_seen')) < 12 * 3600 * 1000) document.documentElement.classList.add('am-seen');
        } catch (e) { /* storage blocked: the loader, as on a first visit */ }
    </script>
    <link rel="stylesheet" href="{{ asset('style.css') }}?v={{ filemtime(public_path('style.css')) }}">
    <link rel="stylesheet" href="{{ asset('site-index.css') }}?v={{ filemtime(public_path('site-index.css')) }}">
    @if (site_rtl())<link rel="stylesheet" href="{{ asset('rtl-type.css') }}?v={{ filemtime(public_path('rtl-type.css')) }}">@endif
    <link rel="stylesheet" href="{{ asset('engage.css') }}?v={{ filemtime(public_path('engage.css')) }}">
    @php $quotesHaveVoices = $quotes->contains(fn ($q) => $q->showsVoiceBlock()); @endphp
    @if ($quotesHaveVoices)
        <link rel="stylesheet" href="{{ asset('voices.css') }}?v={{ filemtime(public_path('voices.css')) }}">
    @endif
    @include('partials.kurdish-font')
    {{-- The 2026 brand (guideline v1.5): Plaster by default, Night when the
         visitor has chosen Dark — set before the first paint, so the page
         never flashes the wrong ground. --}}
    <script>try { if (localStorage.getItem('am_theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}</script>
    <link rel="stylesheet" href="{{ asset('brand.css') }}?v={{ filemtime(public_path('brand.css')) }}">
    {{-- Leaflet is served from our own origin, not unpkg.com.

         A stylesheet in the head blocks script execution until it resolves,
         and a <script> blocks everything after it — so with these four files
         on a third-party CDN, one unreachable host meant script.js never ran
         at all. Not a slow page: a permanently black one, with the loader
         still sitting on top of it and no code alive to take it down. That is
         not a hypothetical on the networks this practice's clients are on.

         Self-hosted, the worst case is a map that does not draw, on a page
         that works.
         To update, re-download all four files (plus vendor/images/) from
         unpkg at the matching version.

         They are no longer loaded with the page: no map is on the first
         screen, so script.js fetches them as a map comes near (leafletReady),
         from the addresses in window.__LEAFLET__ at the foot of the page. --}}
</head>
<body class="b-home">

    {{-- Page Loader — the bar is driven by real progress in initLoader, not a
         fixed animation, and the note + buttons only appear if the wait runs
         long enough that silence would start to read as a broken page. --}}
    <div class="loader" id="loader">
        {{-- inline so the bars take the theme's ink (mark.svg's bars are light, made for dark grounds) --}}
        <div class="loader__sun" id="loaderSun"><svg width="96" height="93" viewBox="0 0 278 270" aria-hidden="true"><path fill="currentColor" d="M109 69h169v34.8H109zM55 117.4h168v34.8H55zM0 165.8h169v34.8H0z"/><path fill="#E8B834" d="M239 0h39l-46 55h-40zM47 215h40l-47 55H0z"/></svg></div>
        <div class="loader__text">Aram Mizuri Architecture</div>
        <div class="loader__bar"><div class="loader__progress" id="loaderProgress"></div></div>
        <p class="loader__note" id="loaderNote" role="status" aria-live="polite"></p>
        <div class="loader__actions" id="loaderActions">
            <button class="loader__btn" id="loaderReload" type="button" {!! bitext('wait_reload') !!}>{{ bival('wait_reload') }}</button>
            <button class="loader__btn loader__btn--ghost" id="loaderSkip" type="button" {!! bitext('wait_continue') !!}>{{ bival('wait_continue') }}</button>
        </div>
    </div>

@include('home.brand-nav')

    @php $menu = \App\Support\SiteMenu::items(); @endphp
    @include('partials.site-index', ['sheets' => $menu])

    {{-- The page's own content, between the menu and the footer — the
         landmark screen readers (and AI agents) jump to. --}}
    <main id="main">


@include('home.brand-hero')

    {{-- Between a holiday card's dates (Clients → Holiday cards): a band
         offering it — Newroz, Eid, the New Year — to send with one's name. --}}
    @if ($greeting ?? null)
        <section class="gc-band" aria-label="{{ $greeting->title(site_lang()) }}">
            <div class="gc-band__inner">
                <span class="gc-band__sun" aria-hidden="true"></span>
                <div class="gc-band__words">
                    <p class="gc-band__title" dir="auto" data-en="{{ $greeting->title('en') }}" data-ku="{{ rtl_slot($greeting->title("en"), $greeting->title("ku"), $greeting->title("ar")) }}">{{ $greeting->title(site_lang()) }}</p>
                    <p class="gc-band__text" dir="auto" {!! bitext('card_band_text') !!}>{{ bival('card_band_text') }}</p>
                </div>
                <a class="gc-band__btn" href="{{ site_url('/card') }}" data-href-en="{{ site_url('/card', 'en') }}" data-href-ku="{{ site_url('/card', 'ku') }}" {!! bitext('card_band_btn') !!}>{{ bival('card_band_btn') }}</a>
            </div>
        </section>
    @endif

@include('home.brand-projects')

@include('home.map')

    <section class="clients" id="clients">
        {{-- Clients & Partners come from the database (managed in the admin).
             Each shows either an uploaded logo auto-converted to a one-colour
             mask (client-logo__mark--img, painted by CSS) or a built-in
             line-art SVG mark. --}}
        @php
            $clientMark = function ($c) {
                if ($c->monoUrl()) {
                    // its own proportions, so the row keeps its place while it loads
                    $size = $c->monoSize();
                    return '<img class="client-logo__mark client-logo__mark--img" src="'
                        .e($c->monoUrl()).'"'.($size ? ' width="'.$size[0].'" height="'.$size[1].'"' : '')
                        .' alt="'.e($c->name).' logo" loading="lazy" decoding="async">';
                }
                if ($c->mark) {
                    return '<svg class="client-logo__mark" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">'.$c->mark.'</svg>';
                }
                return '<span class="client-logo__mark client-logo__mark--text" aria-hidden="true">'.e(mb_substr($c->name, 0, 1)).'</span>';
            };
        @endphp

        <div class="clients__head">
            <p class="section-label section-label--center" {!! bitext('clients_trusted') !!}>{{ bival('clients_trusted') }}</p>
            <h2 class="clients__title" {!! bitext('clients_title') !!}>{!! bival('clients_title') !!}</h2>
            <p class="clients__hint" {!! bitext('clients_hint') !!}>{{ bival('clients_hint') }}</p>
            <button class="clients__pause" type="button" aria-pressed="false" data-pause="{{ bival('clients_pause') }}" data-play="{{ bival('clients_play') }}">{{ bival('clients_pause') }}</button>
        </div>
        <div class="clients__track-wrap">
            <div class="clients__track">
                {{-- two identical sets = seamless marquee loop --}}
                @foreach ([false, true] as $dup)
                    @foreach ($clients as $c)
                        <div class="client-logo" @if($dup) aria-hidden="true" @endif>
                            {!! $clientMark($c) !!}
                            <span class="client-logo__name">{{ $c->name }}</span>
                            <span class="client-logo__sub" dir="auto" data-en="{{ $c->sub_en }}" data-ku="{{ rtl_slot($c->sub_en, $c->sub_ku, $c->sub_ar) }}">{{ bi($c->sub_en, $c->sub_ku, $c->sub_ar) }}</span>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>

        {{-- The roster, in the Index's glass (site-index.css, design E): opens
             from any marquee logo and lays out every client & partner at
             once, so the moving strip is never the only way to read the list. --}}
        <div class="clients-modal" id="clientsModal" role="dialog" aria-modal="true" aria-label="All clients and partners">
            <div class="clients-modal__panel">
                <div class="clients-modal__head">
                    <p class="clients-modal__label" {!! bitext('clients_trusted') !!}>{{ bival('clients_trusted') }}</p>
                    <h3 class="clients-modal__title" {!! bitext('clients_title') !!}>{!! bival('clients_title') !!}</h3>
                    <span class="clients-modal__count">{{ str_pad((string) $clients->count(), 2, '0', STR_PAD_LEFT) }}</span>
                    <button class="clients-modal__close" id="clientsModalClose" type="button">
                        <span {!! bitext('nav_close') !!}>{{ bival('nav_close') }}</span>
                        <svg viewBox="0 0 12 12" aria-hidden="true"><path d="M1 1l10 10M11 1L1 11"/></svg>
                    </button>
                </div>
                <div class="clients-modal__grid">
                    @foreach ($clients as $c)
                        <div class="clients-modal__tile" style="--i: {{ $loop->index }}">
                            <span class="clients-modal__code">C-{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            {!! $clientMark($c) !!}
                            <span class="client-logo__name">{{ $c->name }}</span>
                            <span class="client-logo__sub" dir="auto" data-en="{{ $c->sub_en }}" data-ku="{{ rtl_slot($c->sub_en, $c->sub_ku, $c->sub_ar) }}">{{ bi($c->sub_en, $c->sub_ku, $c->sub_ar) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>


    {{-- ========== CLIENT QUOTES ==========
         One quote at a time, turning over on its own (engage.js). Each quote
         is shown only in the language it was given in — the language toggle
         hides the rest — and the whole band only exists in a language that
         has at least one. --}}
    @php
        // the toggle's second slot is Arabic on /ar, Kurdish everywhere else
        $second = site_lang() === 'ar' ? 'ar' : 'ku';
        $quotesEn = $quotes->filter->showsIn('en');
        $quotesKu = $quotes->filter->showsIn($second);
    @endphp
    @if ($quotes->isNotEmpty())
        <section class="quotes" id="quotes" @if ($quotesEn->isNotEmpty()) data-has-en @endif @if ($quotesKu->isNotEmpty()) data-has-ku @endif>
            <p class="section-label section-label--center" {!! bitext('quotes_label') !!}>{{ bival('quotes_label') }}</p>
            <h2 class="quotes__title" {!! bitext('quotes_title') !!}>{{ bival('quotes_title') }}</h2>
            {{-- the studio's rating on Google, once it is set in the admin: a link to read the reviews there --}}
            @if (($google = google_profile()) && $google['rating'])
                <a class="gbadge" href="{{ $google['url'] }}" target="_blank" rel="noopener">
                    <span class="gbadge__stars" style="--r: {{ $google['rating'] / 5 * 100 }}%" role="img" aria-label="{{ $google['rating'] }} / 5"></span>
                    <b class="gbadge__rating">{{ \App\Models\Landmark::digits(number_format($google['rating'], 1)) }}</b>
                    @if ($google['count'])<span class="gbadge__count">{{ str_replace('{n}', \App\Models\Landmark::digits($google['count']), bival('google_badge')) }}</span>@endif
                    <span class="gbadge__read">{{ bival('google_badge_read') }} <span aria-hidden="true">↗&#xFE0E;</span></span>
                </a>
            @endif
            <div class="quotes__stage" id="quotesStage" aria-live="polite">
                @foreach ($quotes as $q)
                    <figure class="quote" @if ($q->showsIn('en')) data-has-en @endif @if ($q->showsIn($second)) data-has-ku @endif>
                        @include('partials.client-voice', ['cvQuote' => $q])
                        <blockquote class="quote__text" dir="auto" data-not-written-in="{{ $q->notWrittenIn() }}" data-en="{{ $q->quote('en') }}" data-ku="{{ $q->quote($second) }}">{{ $q->quote(site_lang()) }}</blockquote>
                        <figcaption class="quote__by">
                            <span class="quote__name" data-en="{{ $q->personName('en') }}" data-ku="{{ rtl_slot($q->personName("en"), $q->personName("ku"), $q->personName("ar")) }}">{{ $q->personName(site_lang()) }}</span>
                            @php $roleEn = $q->attribution('en'); $roleKu = rtl_slot($roleEn, $q->attribution("ku"), $q->attribution("ar")); @endphp
                            @if (filled($roleEn) || filled($roleKu))
                                <span class="quote__role" data-en="{{ $roleEn }}" data-ku="{{ $roleKu }}">{{ slot($roleEn, $roleKu) }}</span>
                            @endif
                            @if ($q->project?->hasPage())
                                <a class="quote__project" href="{{ $q->project->pageUrl(site_lang()) }}"
                                   data-href-en="{{ $q->project->pageUrl('en') }}" data-href-ku="{{ $q->project->pageUrl('ku') }}">
                                    <span data-en="{{ $q->project->name }}" data-ku="{{ rtl_slot($q->project->name, $q->project->name_ku ?: $q->project->name, $q->project->name_ar) }}">{{ bi($q->project->name, $q->project->name_ku, $q->project->name_ar) }}</span>
                                    <span class="quote__arrow" aria-hidden="true">↗&#xFE0E;</span>
                                </a>
                            @endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            <div class="quotes__dots" id="quotesDots" aria-hidden="true"></div>
        </section>
    @endif


@include('home.brand-services')

@include('home.brand-process')

    <!-- ========== ABOUT ========== -->
    {{-- The architect, in his own words (brand guideline 2026, pick 08J):
         the portrait, the bio, and the sentence the studio stands on. --}}
    <section class="ba b-sec b-sec--lime" id="about">
        <div class="b-wrap ba__in">
            <div class="ba__side">
                @php $portraitSet = \App\Support\Architect::portraitSrcset(); @endphp
                <div class="ba__portrait">
                    <img src="{{ \App\Models\Project::resolveImage(setting('about_portrait_img')) }}" @if ($portraitSet) srcset="{{ $portraitSet }}" sizes="(max-width: 900px) 90vw, 400px" @endif loading="lazy" decoding="async" alt="{{ bival('about_portrait_caption') }}">
                </div>
                @if (filled(bival('arch_membership')))
                    <p class="ba__member"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.4-7 10-4-1.6-7-5.5-7-10V6z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.6 12.2l2.3 2.3 4.6-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span {!! bitext('arch_membership') !!}>{{ bival('arch_membership') }}</span></p>
                @endif
            </div>
            <div class="ba__text">
                <p class="b-label" {!! bitext('about_label') !!}>{{ bival('about_label') }}</p>
                <h2 class="b-h2" {!! bitext('about_heading') !!}>{!! bival('about_heading') !!}</h2>
                <blockquote class="ba__quote">
                    <p {!! bitext('about_quote') !!}>{{ bival('about_quote') }}</p>
                    <cite {!! bitext('about_quote_cite') !!}>{{ bival('about_quote_cite') }}</cite>
                </blockquote>
                <p class="ba__bio" {!! bitext('about_bio_1') !!}>{{ bival('about_bio_1') }}</p>
                <p class="ba__bio" {!! bitext('about_bio_2') !!}>{{ bival('about_bio_2') }}</p>
                <a class="b-tlink" href="{{ site_url(\App\Support\Architect::PATH) }}"><span {!! bitext('arch_link') !!}>{{ bival('arch_link') }}</span> <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>

    <!-- ========== PARTNERS ========== -->
    {{-- Who we build with: the partners' one-colour logos, each opening its
         partner on /partners. Only once a partner is shown on the website. --}}
    @php $homePartners = rescue(fn () => \App\Models\Partner::publishedOrdered()->limit(12)->get(), collect(), false); @endphp
    @if ($homePartners->isNotEmpty())
        <section class="hp-partners" id="partners">
            <div class="hp-partners__head">
                <p class="section-label" {!! bitext('partners_label') !!}>{{ bival('partners_label') }}</p>
                <h2 class="hp-partners__title" {!! bitext('partners_title') !!}>{{ bival('partners_title') }}</h2>
                <p class="hp-partners__text" {!! bitext('partners_home_text') !!}>{{ bival('partners_home_text') }}</p>
            </div>
            <ul class="hp-partners__wall">
                @foreach ($homePartners as $p)
                    <li>
                        <a class="hp-partners__tile" href="{{ site_url('/partners') }}#{{ $p->anchor() }}"
                           data-href-en="{{ site_url('/partners', 'en') }}#{{ $p->anchor() }}" data-href-ku="{{ site_url('/partners', 'ku') }}#{{ $p->anchor() }}">
                            @if ($p->monoUrl())
                                <span class="hp-partners__logo" style="--logo: url('{{ $p->monoUrl() }}')" role="img" aria-label="{{ $p->name }}"></span>
                            @else
                                <span class="hp-partners__word">{{ $p->name }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <a class="hp-partners__all" href="{{ site_url('/partners') }}"
               data-href-en="{{ site_url('/partners', 'en') }}" data-href-ku="{{ site_url('/partners', 'ku') }}">
                <span {!! bitext('partners_all') !!}>{{ bival('partners_all') }}</span> <span class="hp-partners__arrow" aria-hidden="true">→</span>
            </a>
        </section>
    @endif


    {{-- ========== HERITAGE ==========
         Kurdistan's architectural heritage (/kurdistan-heritage), as seven
         doors in order of age: tall photographs standing side by side, the
         one under the pointer opening wide. Each leads to its landmark's
         page; the figures and the button lead to the collection and its map. --}}
    @php
        use App\Models\Landmark;
        // shortcut: the seven are picked here by hand, upgrade to a "featured" switch in the admin if the studio wants to choose
        $doorSlugs = ['gobekli-tepe', 'erbil-citadel', 'mount-nemrut', 'taq-e-bostan', 'amed-city-walls', 'mudhafaria-minaret', 'ishak-pasha-palace'];
        $withPhoto = $heritage->filter(fn ($l) => filled($l->image));
        $isDoor = fn ($l) => collect($doorSlugs)->contains(fn ($s) => $l->answersTo($s));
        $doors = $withPhoto->filter($isDoor);
        // any of the seven unpublished: the oldest of the others stand in
        $doors = $doors->concat($withPhoto->reject($isDoor)->sortBy('year_from')->take(7 - $doors->count()))->sortBy('year_from')->values();
        $open = max(0, (int) $doors->search(fn ($l) => $l->slug === 'erbil-citadel'));
        // the page's second language: Kurdish, or Arabic on /ar (see rtl_slot)
        $hl2 = site_lang() === 'ar' ? 'ar' : 'ku';
        $oldestBuilt = $heritage->whereNotNull('year_from')->where('year_from', '>=', -12000)->min('year_from');
        $hYears = $oldestBuilt !== null ? number_format(floor(((int) date('Y') - $oldestBuilt) / 1000) * 1000).'+' : null;
        $hFigures = array_filter([
            'landmarks_stat_landmarks' => (string) $heritage->count(),
            'landmarks_stat_unesco' => (string) $heritage->where('unesco', true)->count(),
            'landmarks_stat_years' => $hYears,
            'landmarks_stat_parts' => (string) $heritage->pluck('region')->unique()->count(),
        ]);
        $hUrl = fn (string $lang) => site_url(Landmark::PATH, $lang);
    @endphp
    @if ($doors->count() >= 3)
        <section class="heritage" id="heritage" aria-labelledby="heritageTitle">
            <div class="heritage__inner">
                <header class="heritage__head reveal">
                    <div>
                        <p class="section-label section-label--light" {!! bitext('landmarks_label') !!}>{{ bival('landmarks_label') }}</p>
                        <h2 class="heritage__title" id="heritageTitle" {!! bitext('landmarks_title') !!}>{{ bival('landmarks_title') }}</h2>
                    </div>
                    <div class="heritage__lede">
                        <p class="heritage__desc" {!! bitext('heritage_home_desc') !!}>{{ bival('heritage_home_desc') }}</p>
                        <a class="heritage__cta" href="{{ $hUrl(site_lang()) }}" data-href-en="{{ $hUrl('en') }}" data-href-ku="{{ $hUrl(site_lang() === 'en' ? 'ku' : site_lang()) }}">
                            <span {!! bitext('heritage_home_cta') !!}>{{ bival('heritage_home_cta') }}</span>
                            <span class="heritage__cta-arrow" aria-hidden="true">→</span>
                        </a>
                    </div>
                </header>

                <dl class="heritage__figures reveal">
                    @foreach ($hFigures as $key => $n)
                        <div class="heritage__figure">
                            <dt {!! bitext($key) !!}>{{ bival($key) }}</dt>
                            <dd data-en="{{ $n }}" data-ku="{{ Landmark::digits($n, $hl2) }}">{{ Landmark::digits($n) }}</dd>
                        </div>
                    @endforeach
                </dl>

                <ol class="heritage__doors reveal">
                    @foreach ($doors as $i => $l)
                        @php $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT); @endphp
                        <li class="hg-door{{ $i === $open ? ' is-open' : '' }}">
                            <a class="hg-door__link" href="{{ $l->url() }}" data-href-en="{{ $l->url('en') }}" data-href-ku="{{ $l->url(site_lang() === 'en' ? 'ku' : site_lang()) }}">
                                <img class="hg-door__img" src="{{ $l->imageUrl('md') }}" alt="" loading="lazy" decoding="async">
                                <span class="hg-door__spine" aria-hidden="true">
                                    <span dir="auto" data-en="{{ $l->tr('name', 'en') }}" data-ku="{{ $l->tr('name', $hl2) }}">{{ $l->tr('name') }}</span>
                                </span>
                                <span class="hg-door__card">
                                    <span class="hg-door__n" data-en="{{ $n }}" data-ku="{{ Landmark::digits($n, $hl2) }}">{{ Landmark::digits($n) }}</span>
                                    <span class="hg-door__name" dir="auto" data-en="{{ $l->tr('name', 'en') }}" data-ku="{{ $l->tr('name', $hl2) }}">{{ $l->tr('name') }}</span>
                                    <span class="hg-door__place" dir="auto" data-en="{{ $l->tr('place', 'en') }}" data-ku="{{ $l->tr('place', $hl2) }}">{{ $l->tr('place') }}</span>
                                    <span class="hg-door__more"><span {!! bitext('landmarks_read') !!}>{{ bival('landmarks_read') }}</span> <span class="heritage__cta-arrow" aria-hidden="true">→</span></span>
                                </span>
                                <span class="hg-door__year" dir="auto" data-en="{{ Landmark::yearLabel($l->year_from, 'en') }}" data-ku="{{ Landmark::yearLabel($l->year_from, $hl2) }}">{{ Landmark::yearLabel($l->year_from) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>
    @endif


@include('home.contact')

    </main>

@include('home.footer')

@include('home.overlay')

    {{-- The #kurdOutline SVG filter that used to live here (dilate/erode to
         dissolve the province seams into one united border) is gone: its work
         area scaled with the geometry, not the screen, so it froze pinch-zoom on
         iPad and iPhone. The same outline is now composited on a viewport-sized
         canvas — see KurdistanOutline in script.js. --}}

    @include('partials.whatsapp-fab', ['text' => ['en' => \App\Support\SiteText::en('wa_text'), 'ku' => \App\Support\SiteText::second('wa_text')], 'hideOver' => '#map, #contact'])

    {{-- Leaflet, self-hosted (see the note in the head) and fetched on
         demand by script.js (leafletReady) as a map comes near. --}}
    @php $v = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)); @endphp
    <script>window.__LEAFLET__ = {!! json_encode([
        'css' => $v('vendor/leaflet.css'), 'gestureCss' => $v('vendor/leaflet-gesture-handling.min.css'),
        'js' => $v('vendor/leaflet.js'), 'gesture' => $v('vendor/leaflet-gesture-handling.min.js'),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};</script>
    {{-- Plain JSON, Kurdish left as Kurdish: Js::from() wrapped it in a string
         and escaped every letter as \uXXXX, which made this block 60% larger.
         The HEX flags keep it inert inside <script> (no "</script>", no quotes). --}}
    <script>window.__SITE__ = {!! json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!};</script>
    <script src="{{ asset('script.js') }}?v={{ filemtime(public_path('script.js')) }}" defer></script>
    <script src="{{ asset('brand.js') }}?v={{ filemtime(public_path('brand.js')) }}" defer></script>
    <script src="{{ asset('site-index.js') }}?v={{ filemtime(public_path('site-index.js')) }}" defer></script>
    <script src="{{ asset('cad.js') }}?v={{ filemtime(public_path('cad.js')) }}" defer></script>
    <script src="{{ asset('map-growth.js') }}?v={{ filemtime(public_path('map-growth.js')) }}" defer></script>
    @include('partials.sketch-assets')
    <script src="{{ asset('engage.js') }}?v={{ filemtime(public_path('engage.js')) }}" defer></script>
    @if ($quotesHaveVoices)
        <script src="{{ asset('pencil.js') }}?v={{ filemtime(public_path('pencil.js')) }}" defer></script>
        <script src="{{ asset('voices.js') }}?v={{ filemtime(public_path('voices.js')) }}" defer></script>
    @endif
    @include('partials.saved-script')
</body>
</html>
