{{-- What a client opens with their link: the door, their page. Only words come in here, never a model. --}}
@use('App\Support\PaperWords')
@use('App\Support\Typed')
@php
    $file = fn (string $name) => asset($name).'?v='.filemtime(public_path($name));
    $word = fn (string $word, array $with = []) => strtr(PaperWords::get($word, $language), $with);
    $other = $language === 'ckb' ? 'en' : 'ckb';
@endphp
<!doctype html>
<html lang="{{ $language }}" dir="{{ $language === 'ckb' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $from['name'] }}</title>
    {{-- before anything shows: light or dark, as they chose here or on the website --}}
    <script>try { if (localStorage.am_theme === 'dark') document.documentElement.dataset.theme = 'dark'; } catch {}</script>
    <link rel="stylesheet" href="/fonts/brand-fonts.css">
    <link rel="stylesheet" href="{{ $file('client.css') }}">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="{{ $file('client.js') }}" defer></script>
</head>
<body>
@yield('first')
<header class="top">
    <p class="top__name">
        <svg viewBox="0 0 278 270" aria-hidden="true"><path fill="currentColor" d="M109 69h169v34.8H109zM55 117.4h168v34.8H55zM0 165.8h169v34.8H0z"/><path fill="#E8B834" d="M239 0h39l-46 55h-40zM47 215h40l-47 55H0z"/></svg>
        <bdi>{{ $from['name'] }}</bdi>
    </p>
    <a class="top__language" href="{{ route('client.page', [$token, 'l' => $other], false) }}" lang="{{ $other }}" hreflang="{{ $other }}">{{ $other === 'ckb' ? 'کوردی' : 'English' }}</a>
    <button class="top__theme" type="button" data-theme-toggle aria-pressed="false" aria-label="{{ $word('theme') }}" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/></svg>
    </button>
</header>
@yield('body')
<footer class="foot">
    <bdi>{{ $from['name'] }}</bdi>
    @if (filled($from['phone']))
        <a href="tel:+{{ Typed::international($from['phone']) }}"><bdi dir="ltr">{{ $from['phone'] }}</bdi></a>
        <a href="https://wa.me/{{ Typed::international($from['phone']) }}">{{ $word('whatsapp') }}</a>
    @endif
</footer>
</body>
</html>
