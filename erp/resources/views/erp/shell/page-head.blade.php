{{-- The head of a page, as in the website's admin: the way back, its name, what can be done, and the place's other pages as tabs. --}}
<header class="fi-header am-head">
    @if ($back)
        <a class="am-back" {{ \Filament\Support\generate_href_html($back['url']) }}>
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg>{{ $back['label'] }}
        </a>
    @endif
    <div class="am-head__row">
        <div class="am-head__text">
            <h1 class="fi-header-heading" dir="auto">{{ $title }}</h1>
            @if ($facts)
                <button type="button" class="erp-facts" title="{{ $facts['title'] }}" x-on:click="{{ \App\Erp\Quick::opens($facts['opens'], $facts['with']) }}">
                    @foreach ($facts['says'] as $fact)<span dir="auto">{{ $fact }}</span>@endforeach
                    <u>Change</u>
                </button>
            @endif
        </div>
        @if ($actions)
            <div class="fi-header-actions-ctn"><x-filament::actions :actions="$actions" /></div>
        @endif
    </div>
    @if ($tabs)
        <nav class="am-tabs" aria-label="{{ $place }}" x-data x-init="$el.querySelector('.is-on')?.scrollIntoView({ block: 'nearest', inline: 'center' })">
            @foreach ($tabs as $tab)
                {{-- a page of the old ERP has the old look, so it is loaded whole --}}
                <a {{ \Filament\Support\generate_href_html($tab['url'], shouldOpenInSpaMode: $tab['new']) }} @class(['is-on' => $tab['on']]) @if ($tab['on']) aria-current="page" @endif>{{ $tab['label'] }}</a>
            @endforeach
        </nav>
    @endif
    @if (filled($subheading))
        <p class="fi-header-subheading">{{ $subheading }}</p>
    @endif
</header>
