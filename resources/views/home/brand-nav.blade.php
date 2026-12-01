{{-- The 2026 bar (brand guideline 2026, chapter 08, pick 01A): the lockup,
     five links, the three languages, the Light/Dark switch and the one gold
     button. Clear over the hero's pictures, Plaster with a line once the
     page scrolls (brand.js). The Index button stays at every width; below 1200px the five links fold into the
     Index (partials/site-index), which already lists every page.
     On the homepage the links lead to its own parts; on any other page
     (partials/brand-top: $bnPages) to the pages themselves, the one the
     visitor is in marked ($bnHere: projects, services, about, heritage,
     contact), and the gold button to $bnStart (default: the contact page). --}}
@php
    $bnPages = $bnPages ?? false;
    $bnLinks = [
        'projects' => [$bnPages ? site_url('/projects') : '#projects', 'nav_projects'],
        'services' => [$bnPages ? site_url('/services') : '#services', 'nav_services'],
        'about' => [$bnPages ? site_url(\App\Support\Architect::PATH) : '#about', 'nav_about'],
        'heritage' => [$bnPages ? site_url(\App\Models\Landmark::PATH) : '#heritage', 'nav_heritage'],
        'contact' => [$bnPages ? site_url('/contact') : '#contact', 'nav_contact'],
    ];
@endphp
<nav class="bn" id="nav"@if ($bnSolid ?? false) data-solid @endif aria-label="{{ bival('nav_menu') }}">
    <a href="{{ $bnPages ? site_url('/') : '#home' }}" class="bn__logo" aria-label="{{ bival('brand_name') }}">
        @include('partials.brand-logo', ['class' => 'bn__lockup bn__lockup--light', 'tone' => 'plaster'])
        @include('partials.brand-logo', ['class' => 'bn__lockup bn__lockup--ink', 'tone' => 'ink'])
    </a>

    <div class="bn__links">
        @foreach ($bnLinks as $key => [$href, $text])
            <a href="{{ $href }}" {!! bitext($text) !!}@if (($bnHere ?? null) === $key) aria-current="page"@endif>{{ bival($text) }}</a>
        @endforeach
    </div>

    <div class="bn__tools">
        {{-- the visitor's hearted projects (saved.js), once there are any --}}
        <a href="{{ site_url('/saved') }}" class="bn__saved" data-saved-link hidden aria-label="{{ bival('saved_nav') }}">
            @include('partials.icon-heart')
            <span class="bn__saved-n" data-saved-count></span>
        </a>
        @include('partials.lang-switch', ['class' => 'bn__lang', 'urls' => $langUrls ?? null])
        <button class="bn__theme" type="button" data-theme-toggle aria-label="{{ bival('nav_theme') }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/></svg>
        </button>
        <a href="{{ $bnPages ? ($bnStart ?? site_url('/contact')) : '#contact' }}" class="b-btn b-btn--gold bn__start" {!! bitext('nav_start') !!}>{{ bival('nav_start') }}</a>
        @include('partials.index-button', ['class' => 'bn__index'])
    </div>
</nav>
