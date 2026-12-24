{{-- A drawing opened on the whole screen, with the comments pinned to it
     (room-pins.js); read-only in the studio's preview. --}}
<dialog class="rm-pins" id="rmPins" aria-label="{{ bival('room_nav_drawings') }}" @unless ($v->comments()) data-readonly @endunless
        data-pdfjs="{{ asset('vendor/presentations/pdf.min.js') }}" data-worker="{{ asset('vendor/presentations/pdf.worker.min.js') }}"
        data-error="{{ bival('room_pins_error') }}" data-open-label="{{ bival('room_open') }}">
    <header class="rm-pins__bar">
        <h2 class="rm-pins__title" dir="auto"></h2>
        <span class="rm-pins__pages" dir="ltr" hidden>
            <button class="rm-pins__btn" type="button" data-go="-1" aria-label="{{ bival('pp_prev') }}">‹</button>
            <span class="rm-pins__page"></span>
            <button class="rm-pins__btn" type="button" data-go="1" aria-label="{{ bival('pp_next') }}">›</button>
        </span>
        <span class="rm-pins__zoom" dir="ltr">
            <button class="rm-pins__btn" type="button" data-zoom="-1" aria-label="−">−</button>
            <button class="rm-pins__btn" type="button" data-zoom="1" aria-label="+">+</button>
        </span>
        <button class="rm-pins__btn" type="button" data-close aria-label="{{ bival('nav_close') }}">✕</button>
    </header>
    <div class="rm-pins__view">
        <div class="rm-pins__sheet"></div>
        <p class="rm-pins__loading">{{ bival('room_pins_loading') }}</p>
    </div>
    <aside class="rm-pins__side">
        <p class="rm-pins__hint">
            @if ($v->comments())
                {{ bival('room_pins_hint') }}
            @else
                <span dir="ltr">Studio preview: tap a number to read its comments. Answer them in the admin, on this room’s page.</span>
            @endif
        </p>
        <div class="rm-thread rm-pins__thread"></div>
        @if ($v->comments())
            <form class="rm-reply rm-pins__form" hidden>
                @csrf
                <textarea name="body" rows="2" maxlength="2000" required dir="auto" placeholder="{{ bival('room_pins_ph') }}" aria-label="{{ bival('room_pins_ph') }}"></textarea>
                <button class="rm-btn rm-btn--small" type="submit">{{ bival('room_comment_send') }}</button>
            </form>
            <p class="rm-pins__error rm-error" role="alert" hidden></p>
        @endif
    </aside>
</dialog>
<script src="{{ asset('room-pins.js') }}?v={{ filemtime(public_path('room-pins.js')) }}" defer></script>
