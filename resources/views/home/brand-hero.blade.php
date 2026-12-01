{{-- The hero (brand guideline 2026, pick 01A): three renders, six seconds
     each, under a Night veil that deepens toward the words; the headline in
     Display, the lead in Montserrat Light, the gold "Start a project" and an
     outline "See projects"; the project on screen named under the buttons.
     The slides are the projects marked Large in the admin, then the next in
     order — each with a page, so the name can lead to it. brand.js turns
     them; it holds still for visitors who ask for less motion. --}}
@php
    $heroPool = $projects->filter(fn ($p) => ! $p->map_only && $p->coverImage() && $p->hasPage());
    [$heroLarge, $heroRest] = $heroPool->partition(fn ($p) => $p->size === 'large');
    $heroSlides = $heroLarge->concat($heroRest)->take(3)->values();
    $heroSecond = site_lang() === 'ar' ? 'ar' : 'ku';
@endphp
<section class="bh" id="home" aria-label="{{ bival('hero_headline') }}">
    <div class="bh__slides" aria-hidden="true">
        @foreach ($heroSlides as $i => $p)
            <img class="bh__slide{{ $i === 0 ? ' is-on' : '' }}" src="{{ $p->variantUrl($p->coverImage(), 'lg') }}" alt=""
                 style="object-position: {{ $p->coverPosition() }}" @if ($i > 0) loading="lazy" @else fetchpriority="high" @endif decoding="async">
        @endforeach
    </div>

    <div class="bh__copy">
        <p class="b-label bh__label" {!! bitext('hero_eyebrow') !!}>{{ bival('hero_eyebrow') }}</p>
        <h1 class="bh__title" {!! bitext('hero_headline') !!}>{{ bival('hero_headline') }}</h1>
        <p class="bh__lead" {!! bitext('hero_sub') !!}>{{ bival('hero_sub') }}</p>
        <div class="bh__actions">
            <a href="#contact" class="b-btn b-btn--gold" {!! bitext('nav_start') !!}>{{ bival('nav_start') }}</a>
            <a href="#projects" class="b-btn b-btn--light" {!! bitext('hero_cta') !!}>{{ bival('hero_cta') }}</a>
        </div>

        @if ($heroSlides->isNotEmpty())
            <div class="bh__foot">
                @if ($heroSlides->count() > 1)
                    <div class="bh__dots">
                        @foreach ($heroSlides as $i => $p)
                            <button type="button" class="bh__dot{{ $i === 0 ? ' is-on' : '' }}" data-slide="{{ $i }}"
                                    aria-label="{{ str_replace('{n}', (string) ($i + 1), bival('hero_slide')) }}" @if ($i === 0) aria-current="true" @endif></button>
                        @endforeach
                    </div>
                @endif
                <div class="bh__names">
                    @foreach ($heroSlides as $i => $p)
                        <a class="bh__name{{ $i === 0 ? ' is-on' : '' }}" href="{{ $p->pageUrl(site_lang()) }}" @if ($i > 0) tabindex="-1" @endif>
                            <b dir="auto">{{ bi($p->name, $p->name_ku, $p->name_ar) }}</b>
                            <span>{{ site_lang() === 'en' ? $p->metaLabel() : $p->metaLabelIn($heroSecond) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
