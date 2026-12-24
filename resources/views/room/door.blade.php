{{-- The door of a client's room: the PIN. $who: whose link it is (the room's
     client, or someone let in); $to: the section they were opening. --}}
@php
    $lang = site_lang();
    $name = bi_record($lang, $room->project->name, $room->project->name_ku, $room->project->name_ar);
    // a link passed on by mistake shows no more than the public site does
    $photo = $room->project->is_published ? ($room->project->orderedVariantUrls('lg')[0] ?? null) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ site_rtl($lang) ? 'rtl' : 'ltr' }}">
<head>
    @include('room.head', ['roomTitle' => bival('room_label').' — '.bival('brand_name')])
</head>
<body class="pp pp--lite rm">
    @include('room.icons')
    <main class="rm-door">
        @if ($photo)
            <img class="rm-door__photo" src="{{ $photo }}" alt="" style="object-position: {{ $room->project->coverPosition() }}">
        @else
            <div class="rm-door__photo rm-door__photo--none"><img src="{{ asset('images/brand/mark.svg') }}" alt=""></div>
        @endif
        <div class="rm-door__in">
            <a class="rm-logo" href="{{ site_url('/') }}">
                @include('partials.brand-logo', ['class' => 'rm-logo__ink', 'tone' => 'ink'])
                @include('partials.brand-logo', ['class' => 'rm-logo__light', 'tone' => 'plaster'])
            </a>
            <div class="rm-door__card">
                <h1 class="rm-h1"><bdi>{{ $name }}</bdi></h1>
                @if (! $open)
                    <p>{{ bival('room_closed') }}</p>
                    @if ($wa = whatsapp_url())
                        <a class="rm-btn rm-btn--line" href="{{ $wa }}" target="_blank" rel="noopener noreferrer">@include('partials.icon-whatsapp'){{ bival('room_wa') }}</a>
                    @endif
                @else
                    <p>{{ bival('room_pin_text') }}</p>
                    {{-- No pattern="[0-9]*": a Kurdish keyboard types ٠–٩, which the
                         browser would refuse and the server accepts. --}}
                    <form class="rm-pin" method="post" action="{{ $who->url($lang, '/pin') }}">
                        @csrf
                        <input type="hidden" name="to" value="{{ $to }}">
                        <label class="rm-pin__label" for="rm-pin">{{ bival('room_pin_title') }}</label>
                        <input class="rm-pin__input" id="rm-pin" name="pin" type="text" inputmode="numeric" maxlength="4"
                               autocomplete="one-time-code" required autofocus dir="ltr" @if ($error) aria-invalid="true" aria-describedby="rm-pin-error" @endif>
                        @if ($error)<p class="rm-error" id="rm-pin-error" role="alert">{{ bival($error) }}</p>@endif
                        <button class="rm-btn" type="submit">{{ bival('room_pin_open') }}</button>
                    </form>
                @endif
            </div>
            @include('room.tools')
        </div>
    </main>
    <script src="{{ asset('brand.js') }}?v={{ filemtime(public_path('brand.js')) }}" defer></script>
</body>
</html>
