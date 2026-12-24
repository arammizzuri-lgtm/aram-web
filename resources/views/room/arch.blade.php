{{-- Their architect, one tap away. --}}
@php $phone = phone_digits(setting('contact_phone')); @endphp
<div class="rm-arch">
    <div class="rm-arch__who">
        @if ($face = \App\Support\Architect::portrait())<img src="{{ $face }}" width="56" height="56" alt="">@endif
        <div><b>{{ bival('room_architect') }}</b><small>{{ bival('room_architect_role') }}</small></div>
    </div>
    @if ($wa || $phone)
        <div class="rm-arch__go">
            @if ($wa)<a class="rm-btn rm-btn--line rm-btn--small" href="{{ $wa }}" target="_blank" rel="noopener noreferrer">@include('partials.icon-whatsapp'){{ bival('room_whatsapp') }}</a>@endif
            @if ($phone)<a class="rm-btn rm-btn--line rm-btn--small" href="tel:+{{ $phone }}"><x-rm-i n="phone"/>{{ bival('room_call') }}</a>@endif
        </div>
    @endif
</div>
