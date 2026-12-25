{{-- On a phone or tablet: the four places used most at the thumb, and the whole menu. --}}
<nav class="am-bar" aria-label="Main places">
    @foreach (\App\Filament\AdminMenu::phoneBar() as $place)
        <a {{ \Filament\Support\generate_href_html($place['url']) }} @class(['is-on' => $place['on']]) @if ($place['on']) aria-current="page" @endif>
            {{ \Filament\Support\generate_icon_html($place['icon']) }}
            <span>{{ $place['label'] }}</span>
            <b>{{ $place['badge'] ?: '' }}</b>
        </a>
    @endforeach
    <button type="button" x-data x-on:click="$store.sidebar.open()">
        {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedBars3) }}
        <span>Menu</span>
    </button>
</nav>
