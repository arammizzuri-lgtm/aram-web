{{-- The 2026 bar on a page other than the homepage (home/brand-nav, its links
     leading to the pages), with the Index it opens. The page loads brand.css
     and brand.js, and reads the visitor's Light/Dark choice in its head
     (partials/brand-theme). $bnHere: the bar's link to mark; $bnStart: where
     the gold button leads. Replaces partials/page-top as pages move to the
     2026 brand, one by one. $bnSolid: the bar Plaster from the top, on a page
     with no dark picture under it. --}}
<link rel="stylesheet" href="{{ asset('site-index.css') }}?v={{ filemtime(public_path('site-index.css')) }}">
{{-- Kurdish and Arabic a step larger on a laptop (rtl-type.css) --}}
@if (site_rtl())<link rel="stylesheet" href="{{ asset('rtl-type.css') }}?v={{ filemtime(public_path('rtl-type.css')) }}">@endif
@include('home.brand-nav', ['bnPages' => true])
@include('partials.site-index', ['sheets' => \App\Support\SiteMenu::items(), 'markHere' => $markHere ?? true, 'langUrls' => $langUrls ?? null])
<script src="{{ asset('site-index.js') }}?v={{ filemtime(public_path('site-index.js')) }}" defer></script>
<script src="{{ asset('cad.js') }}?v={{ filemtime(public_path('cad.js')) }}" defer></script>
<script src="{{ asset('brand.js') }}?v={{ filemtime(public_path('brand.js')) }}" defer></script>
