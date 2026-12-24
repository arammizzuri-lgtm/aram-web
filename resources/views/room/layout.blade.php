{{-- A page of a client's private room: the menu beside it (at the foot of a
     phone), who their architect is, and the page itself.
     $v: who is looking (App\Support\RoomVisitor); $at: home, or the section;
     $menu, $label, $name, $lang, $wa: from RoomController::page. --}}
@php
    // on a phone: home, the three opened most, and the rest under "More"
    $dock = collect(['progress', 'drawings', 'materials', ...array_keys($menu)])->unique()->filter(fn ($s) => isset($menu[$s]))->take(3)->values();
    $rest = collect($menu)->except($dock)->sum();
    $others = $room->members->where('is_active', true)->reject(fn ($m) => $m->is($v->member))
        ->map(fn ($m) => $m->name.' ('.$m->roleName().')')->when($v->member, fn ($c) => $c->prepend($room->client_name));
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ site_rtl($lang) ? 'rtl' : 'ltr' }}">
<head>
    @include('room.head', ['roomTitle' => ($at === 'home' ? $name : $label($at)).' — '.bival('brand_name')])
</head>
<body class="pp pp--lite rm">
    @include('room.icons')

    @if ($v->studio)
        <p class="rm-preview" dir="ltr"><b>Studio preview:</b> what {{ $v->name() }} sees after the PIN. Answering and commenting are left to them.</p>
    @endif

    <header class="rm-top">
        @include('room.logo')
        @if ($wa)
            <a class="rm-round" href="{{ $wa }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_wa') }}">@include('partials.icon-whatsapp')</a>
        @endif
    </header>

    <div class="rm-app">
        <aside class="rm-side">
            @include('room.logo')
            <nav aria-label="{{ $name }}">@include('room.nav')</nav>
            @include('room.arch')
            @include('room.tools')
        </aside>

        <main class="rm-main">
            @yield('body')
            <footer class="rm-wrap">
                <p class="rm-foot">
                    {{ bival('room_foot') }}
                    @if ($others->isNotEmpty()){{ strtr(bival('room_people'), ['{names}' => $others->join(site_rtl($lang) ? '، ' : ', ')]) }}.@endif
                    <a class="rm-link" href="{{ site_url('/') }}">{{ bival('room_site') }}</a>
                </p>
            </footer>
        </main>
    </div>

    <nav class="rm-dock" aria-label="{{ $name }}">
        @foreach (['home', ...$dock] as $s)
            <a href="{{ $v->path($s === 'home' ? '' : '/'.$s) }}" @if ($s === $at) aria-current="page" @endif>
                <x-rm-i :n="$s"/>@if ($menu[$s] ?? 0)<span class="rm-n">{{ $menu[$s] }}</span>@endif{{ $label($s) }}
            </a>
        @endforeach
        <button type="button" data-more aria-haspopup="dialog" @if ($at !== 'home' && ! $dock->contains($at)) aria-current="true" @endif>
            <x-rm-i n="more"/>@if ($rest)<span class="rm-n">{{ $rest }}</span>@endif{{ bival('room_nav_more') }}
        </button>
    </nav>
    <dialog class="rm-more" id="rmMore" aria-label="{{ bival('room_nav_more') }}">
        <div class="rm-more__top">
            <b class="rm-h3">{{ $name }}</b>
            <button class="rm-round" type="button" data-close aria-label="{{ bival('nav_close') }}"><x-rm-i n="close"/></button>
        </div>
        @include('room.nav')
        @include('room.tools')
    </dialog>

    {{-- "Are you sure", for every form that says what it means (data-sure) --}}
    @if ($v->decides() || $v->posts())
        <dialog class="rm-ask" id="rmAsk">
            <p class="rm-ask__text"></p>
            <div class="rm-decide">
                <button class="rm-btn" type="button" data-yes></button>
                <button class="rm-btn rm-btn--line" type="button" data-close>{{ bival('room_not_yet') }}</button>
            </div>
        </dialog>
    @endif

    @if ($flash = session('room_flash'))
        <p class="rm-flash" role="status"><x-rm-i n="check"/>{{ bival($flash) }}</p>
    @endif

    @stack('end')
    <script src="{{ asset('brand.js') }}?v={{ filemtime(public_path('brand.js')) }}" defer></script>
    <script src="{{ asset('room.js') }}?v={{ filemtime(public_path('room.js')) }}" defer></script>
</body>
</html>
