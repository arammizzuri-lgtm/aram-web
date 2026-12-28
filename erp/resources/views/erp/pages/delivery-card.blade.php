{{-- One delivery in a column of Deliveries. The whole card opens it; its button moves it on. --}}
<li class="erp-load" wire:key="delivery-{{ $card['id'] }}">
    <a class="erp-load__name" {{ \Filament\Support\generate_href_html($card['url']) }} dir="auto">{{ $card['name'] }}</a>
    <small @class(['erp-load__days', 'is-open' => $card['late']])>{{ $card['days'] ?? $card['when'] }}</small>
    @if ($card['gone'] !== null)<span @class(['erp-cut', 'erp-way', 'is-late' => $card['late']]) aria-hidden="true" style="--cost: {{ $card['gone'] }}%"><i></i><i></i></span>@endif
    <span class="erp-load__text">
        @if ($card['clients'])<span dir="auto">{{ $card['clients'] }}</span>@endif
        <small>{{ $card['goods'] }}</small>
        @if ($card['customs'])<small>Customs checking</small>@endif
        @if ($card['missing'])<small class="is-open">{{ $card['missing'] }}</small>@endif
    </span>
    @if ($card['next'])
        <span class="erp-load__do">
            @if ($card['update'])<button type="button" class="am-btn am-btn--small" x-on:click="{{ $card['update'] }}" aria-label="Update {{ $card['name'] }} from the cargo app">Update</button>@endif
            <button type="button" class="am-btn am-btn--small" x-on:click="{{ $card['press'] }}">{{ $card['next'] }}</button>
        </span>
    @endif
</li>
