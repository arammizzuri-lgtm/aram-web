{{-- One option of a finish: its picture, what it adds to the price, its
     supplier. $o: the option; $radio: a choice to make, not one made. --}}
@php
    $img = $o->imageExists() ? $v->path('/choices/options/'.$o->id) : null;
    $tag = $radio ? 'label' : 'div';
@endphp
<{{ $tag }} class="rm-opt">
    @if ($img)
        <img class="rm-opt__img" src="{{ $img }}" alt="" loading="lazy" decoding="async">
        <a class="rm-opt__zoom" href="{{ $img }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $o->name }}"><x-rm-i n="expand"/></a>
    @endif
    <span class="rm-opt__name">
        @if ($radio)<input type="radio" name="option" value="{{ $o->id }}" required>@endif
        <bdi>{{ $o->name }}</bdi>
    </span>
    @if ($v->prices())
        <span class="rm-opt__cost">@if ($o->extra_cost > 0)<bdi dir="ltr">+{{ $room->money($o->extra_cost, $lang) }}</bdi>@else{{ bival('room_choice_included') }}@endif</span>
    @endif
    @if (filled($o->details))<span class="rm-meta" dir="auto">{{ $o->details }}</span>@endif
    @if ($o->partner)
        <span class="rm-meta">{{ bival('room_choice_supplier') }}: <bdi>{{ $o->partner->name }}</bdi>
            @if ($tel = $o->partner->telUrl())<a class="rm-link" href="{{ $tel }}" dir="ltr">{{ $o->partner->phone }}</a>@endif
        </span>
    @endif
</{{ $tag }}>
