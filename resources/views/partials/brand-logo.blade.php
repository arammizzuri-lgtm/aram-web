{{-- The studio's lockup (brand guideline 2026): the English one on /, the
     Kurdish one on /ku and /ar, with the mark on the right. $tone: plaster
     (light lettering, for the dark pages, default) or ink (for paper). --}}
@php $logoKu = site_lang() !== 'en'; @endphp
<img class="{{ $class ?? 'brand-logo' }}" src="{{ asset('images/brand/lockup-'.($logoKu ? 'ku' : 'en').'-'.($tone ?? 'plaster').'.webp') }}"
     width="2000" height="{{ $logoKu ? 410 : 332 }}" alt="{{ bival('brand_name') }} — {{ bival('brand_sub') }}">
