{{-- App\Filament\Pages\Dashboard: the greeting, and what can be started from here. --}}
<header class="fi-header am-head">
    <h1 class="fi-header-heading" dir="auto">{{ $hello }}</h1>
    <p class="fi-header-subheading">{{ $date }}</p>
    <nav class="am-quick" aria-label="Start something new">
        @foreach (\App\Filament\AdminMenu::create() as $new)
            <a {{ \Filament\Support\generate_href_html($new['url']) }}>{{ \Filament\Support\generate_icon_html($new['icon']) }}New {{ lcfirst($new['label']) }}</a>
        @endforeach
    </nav>
</header>
