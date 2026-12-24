{{-- Photos from the site, opened in the viewer (project.js).
     $shots: [[small, medium, large], …]; $home: the latest few, on the home page. --}}
@php $home ??= false; $n = count($shots); @endphp
<div @class(['rm-shots', 'rm-shots--lead' => $n > 4, 'rm-shots--'.$n => $n < 4, 'rm-shots--home' => $home])
     data-images='@json(collect($shots)->map(fn ($s) => $s[2])->values())'>
    @foreach ($shots as $i => [$sm, $md])
        <button type="button" data-open="{{ $i }}" aria-label="{{ bival('room_photo') }} {{ $i + 1 }} / {{ $n }}">
            <img src="{{ $md }}" srcset="{{ $sm }} 400w, {{ $md }} 1200w" sizes="{{ $n < 3 || ($i === 0 && $n > 4) ? '(max-width: 559px) 100vw, 540px' : '(max-width: 559px) 33vw, 270px' }}" alt="" loading="lazy" decoding="async">
        </button>
    @endforeach
</div>
@pushOnce('end')
    <dialog class="pp-lightbox" id="ppLightbox" data-images='["{{ $shots[0][2] }}"]' aria-label="{{ $name }}">
        <img class="pp-lightbox__img" alt="">
        <span class="pp-lightbox__count" aria-live="polite"></span>
        <button class="pp-lightbox__btn pp-lightbox__close" type="button" aria-label="{{ bival('nav_close') }}">✕</button>
        <button class="pp-lightbox__btn pp-lightbox__prev" type="button" aria-label="{{ bival('pp_prev') }}">←</button>
        <button class="pp-lightbox__btn pp-lightbox__next" type="button" aria-label="{{ bival('pp_next') }}">→</button>
    </dialog>
    <script src="{{ asset('project.js') }}?v={{ filemtime(public_path('project.js')) }}" defer></script>
@endPushOnce
