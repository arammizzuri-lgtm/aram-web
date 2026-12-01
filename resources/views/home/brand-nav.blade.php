{{-- The homepage's bar (brand guideline 2026, chapter 08, pick 01A): the
     lockup, five links to the page's own parts, the three languages, the
     Light/Dark switch and the one gold button. Clear over the hero's
     pictures, Plaster with a line once the page scrolls (brand.js). On a
     phone the five links fold into the Index (partials/site-index), which
     already lists every page. --}}
<nav class="bn" id="nav" aria-label="{{ bival('nav_menu') }}">
    <a href="#home" class="bn__logo" aria-label="{{ bival('brand_name') }}">
        @include('partials.brand-logo', ['class' => 'bn__lockup bn__lockup--light', 'tone' => 'plaster'])
        @include('partials.brand-logo', ['class' => 'bn__lockup bn__lockup--ink', 'tone' => 'ink'])
    </a>

    <div class="bn__links">
        <a href="#projects" {!! bitext('nav_projects') !!}>{{ bival('nav_projects') }}</a>
        <a href="#services" {!! bitext('nav_services') !!}>{{ bival('nav_services') }}</a>
        <a href="#about" {!! bitext('nav_about') !!}>{{ bival('nav_about') }}</a>
        <a href="#heritage" {!! bitext('nav_heritage') !!}>{{ bival('nav_heritage') }}</a>
        <a href="#contact" {!! bitext('nav_contact') !!}>{{ bival('nav_contact') }}</a>
    </div>

    <div class="bn__tools">
        {{-- the visitor's hearted projects (saved.js), once there are any --}}
        <a href="{{ site_url('/saved') }}" class="bn__saved" data-saved-link hidden aria-label="{{ bival('saved_nav') }}">
            @include('partials.icon-heart')
            <span class="bn__saved-n" data-saved-count></span>
        </a>
        @include('partials.lang-switch', ['class' => 'bn__lang'])
        <button class="bn__theme" type="button" data-theme-toggle aria-label="{{ bival('nav_theme') }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/></svg>
        </button>
        <a href="#contact" class="b-btn b-btn--gold bn__start" {!! bitext('nav_start') !!}>{{ bival('nav_start') }}</a>
        @include('partials.index-button', ['class' => 'bn__index'])
    </div>
</nav>
