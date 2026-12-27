{{-- On a phone or tablet, at the thumb: the four places used most, and "+" between them. --}}
<nav class="am-bar erp-bar" aria-label="Main places">
    @foreach (\App\Erp\Menu::phoneBar() as $i => $place)
        @if ($i === 2)
            @include('erp.shell.new')
        @endif
        <a {{ \Filament\Support\generate_href_html($place['url']) }} @class(['is-on' => $place['on']]) @if ($place['on']) aria-current="page" @endif>
            {{ \Filament\Support\generate_icon_html($place['icon']) }}
            <span>{{ $place['label'] }}</span>
        </a>
    @endforeach
</nav>
