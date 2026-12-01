{{-- The bar across the top of the standalone pages (a project, every project,
     careers, the estimator, the saved list, the heritage pages…): the
     studio's name home, the visitor's saved projects once there are any
     (saved.js), Contact, the three languages and the Index button, which
     opens the whole site as a sheet index (partials/site-index) — the same
     as the homepage's. The bar steps out of the way while the visitor reads
     down the page and comes back when they scroll up (site-index.js).
     $otherUrl: this page in the other language (older pages still pass it;
     the languages come from site_lang_urls now). $langUrls: where the
     language links lead instead of this page in each language ([code =>
     url]) — a page not found sends them home, not to the same missing page
     again. $markHere: false where the index should not say which page this
     is (a page not found). $withMenu: false on a page that is not for
     browsing (a client's room), which keeps a single way back instead:
     $backHref / $backLabel (default: home). $withSaved: false there too. --}}
{{-- Every page now carries the 2026 Light/Dark switch: a browsing page gets the
     brand bar itself (partials/brand-top); a client's room keeps this single
     way back, with the switch beside the languages. --}}
@include('partials.brand-theme')
@if ($withMenu ?? true)
    @include('partials.brand-top', ['bnSolid' => true, 'langUrls' => $langUrls ?? null, 'markHere' => $markHere ?? true])
@else
<link rel="stylesheet" href="{{ asset('site-index.css') }}?v={{ filemtime(public_path('site-index.css')) }}">
@if (site_rtl())<link rel="stylesheet" href="{{ asset('rtl-type.css') }}?v={{ filemtime(public_path('rtl-type.css')) }}">@endif
<header class="pp-top" data-tuck>
    <a class="pp-brand" href="{{ site_url('/') }}">
        @include('partials.brand-logo', ['class' => 'pp-brand__lockup pp-brand__lockup--light', 'tone' => 'plaster'])
        @include('partials.brand-logo', ['class' => 'pp-brand__lockup pp-brand__lockup--ink', 'tone' => 'ink'])
    </a>
    <nav class="pp-top__nav" aria-label="{{ bival('nav_menu') }}">
        <a class="pp-top__link" href="{{ $backHref ?? site_url('/') }}">
            <span class="pp-arrow pp-arrow--back" aria-hidden="true">←</span>
            <span>{{ $backLabel ?? bival('careers_home') }}</span>
        </a>
        @include('partials.lang-switch', ['urls' => $langUrls ?? null, 'class' => 'lsw--bar'])
        <button class="bn__theme" type="button" data-theme-toggle aria-label="{{ bival('nav_theme') }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/></svg>
        </button>
    </nav>
</header>
<script src="{{ asset('site-index.js') }}?v={{ filemtime(public_path('site-index.js')) }}" defer></script>
<script src="{{ asset('brand.js') }}?v={{ filemtime(public_path('brand.js')) }}" defer></script>
@endif
